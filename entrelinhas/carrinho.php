<?php
/*
 * =============================================
 * ARQUIVO: carrinho.php
 * FUNÇÃO: Carrinho de compras e finalização da compra (área do CLIENTE)
 * =============================================
 *
 * O carrinho fica na SESSÃO (livro_id => quantidade). Nada vai para o banco
 * até o cliente clicar em "Finalizar compra". Aí, numa única TRANSAÇÃO:
 *   1. trava as linhas dos livros (SELECT ... FOR UPDATE)
 *   2. confere o estoque de cada um
 *   3. grava o pedido (tabela pedidos) e seus itens (itens_pedido),
 *      com o preço de AGORA (o preço vem do banco, nunca do navegador)
 *   4. desconta o estoque
 * Se qualquer passo falhar, nada é gravado (ROLLBACK).
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'comprar'); // somente cliente

// -----------------------------------------------
// FUNÇÕES DESTA PÁGINA
// -----------------------------------------------

// Livros que estão no carrinho, com os dados atuais do banco.
// Livros que deixaram de existir saem do carrinho.
function carrinho_itens(mysqli $conn): array
{
    $carrinho = carrinho();
    if (!$carrinho) return [];

    $ids = array_map('intval', array_keys($carrinho)); // só inteiros: seguro no IN()
    $res = $conn->query("SELECT l.*, a.nome AS autor_nome
                         FROM livros l
                         JOIN autores a ON a.id = l.autor_id
                         WHERE l.id IN (" . implode(',', $ids) . ")
                         ORDER BY l.titulo");
    $itens = [];
    while ($row = $res->fetch_assoc()) {
        $row['qtd'] = (int)$carrinho[$row['id']];
        $itens[$row['id']] = $row;
    }
    foreach ($ids as $id) {
        if (!isset($itens[$id])) unset($_SESSION['carrinho'][$id]);
    }
    return $itens;
}

// Grava a compra. Retorna o número do pedido ou lança uma exceção com a mensagem do problema.
function finalizar_compra(mysqli $conn, int $usuario_id, array $carrinho): int
{
    if (!$carrinho) {
        throw new RuntimeException('Seu carrinho está vazio.');
    }
    $ids = array_map('intval', array_keys($carrinho));
    sort($ids); // sempre na mesma ordem: evita travamento entre compras simultâneas

    $conn->begin_transaction();
    try {
        // 1. Trava e lê os livros (o preço e o estoque valem a partir daqui)
        $in   = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT id, titulo, preco, estoque FROM livros WHERE id IN ($in) ORDER BY id FOR UPDATE");
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt->execute();
        $livros = [];
        foreach ($stmt->get_result() as $l) {
            $livros[(int)$l['id']] = $l;
        }
        $stmt->close();

        // 2. Confere o estoque e soma o total em centavos
        $total_c = 0;
        foreach ($ids as $id) {
            $qtd = (int)$carrinho[$id];
            if (!isset($livros[$id])) {
                throw new RuntimeException('Um dos livros do carrinho não está mais à venda. Revise o carrinho.');
            }
            if ((int)$livros[$id]['estoque'] < $qtd) {
                throw new RuntimeException('Estoque insuficiente de "' . $livros[$id]['titulo'] . '": restam ' . (int)$livros[$id]['estoque'] . '. Ajuste a quantidade.');
            }
            $total_c += centavos($livros[$id]['preco']) * $qtd;
        }
        $total = de_centavos($total_c);

        // 3. Grava o pedido e os itens
        $stmt = $conn->prepare("INSERT INTO pedidos (usuario_id, total) VALUES (?, ?)");
        $stmt->bind_param("is", $usuario_id, $total);
        $stmt->execute();
        $pedido_id = (int)$conn->insert_id;
        $stmt->close();

        $item  = $conn->prepare("INSERT INTO itens_pedido (pedido_id, livro_id, quantidade, preco_unitario) VALUES (?, ?, ?, ?)");
        $baixa = $conn->prepare("UPDATE livros SET estoque = estoque - ? WHERE id = ? AND estoque >= ?");
        foreach ($ids as $id) {
            $qtd   = (int)$carrinho[$id];
            $preco = $livros[$id]['preco'];

            $item->bind_param("iiis", $pedido_id, $id, $qtd, $preco);
            $item->execute();

            // 4. Desconta o estoque (a condição "estoque >= ?" é a última barreira)
            $baixa->bind_param("iii", $qtd, $id, $qtd);
            $baixa->execute();
            if ($baixa->affected_rows !== 1) {
                throw new RuntimeException('Não foi possível reservar "' . $livros[$id]['titulo'] . '". Tente novamente.');
            }
        }
        $item->close();
        $baixa->close();

        $conn->commit();
        return $pedido_id;

    } catch (Throwable $e) {
        $conn->rollback(); // desfaz tudo o que foi gravado até aqui
        throw $e;
    }
}

// -----------------------------------------------
// AÇÕES (por POST): remover, atualizar quantidades, finalizar
// -----------------------------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    if (!csrf_valido()) {
        redirecionar('carrinho.php', 'Sessão expirada. Recarregue a página e tente de novo.', 'error');
    }

    // Remover um item
    if (isset($_POST['remover'])) {
        unset($_SESSION['carrinho'][intval($_POST['remover'])]);
        redirecionar('carrinho.php', 'Item removido do carrinho.');
    }

    // Atualizar quantidades (vale também antes de finalizar)
    $itens = carrinho_itens($conn);
    $aviso = null;
    if (isset($_POST['qtd']) && is_array($_POST['qtd'])) {
        foreach ($itens as $id => $it) {
            if (!isset($_POST['qtd'][$id])) continue;
            $nova = intval($_POST['qtd'][$id]);
            if ($nova <= 0) {
                unset($_SESSION['carrinho'][$id]);
            } elseif ($nova > (int)$it['estoque']) {
                $_SESSION['carrinho'][$id] = max(0, (int)$it['estoque']);
                $aviso = 'Ajustamos "' . $it['titulo'] . '" para as ' . (int)$it['estoque'] . ' unidade(s) em estoque.';
                if ((int)$it['estoque'] === 0) unset($_SESSION['carrinho'][$id]);
            } else {
                $_SESSION['carrinho'][$id] = $nova;
            }
        }
    }

    if (($_POST['acao'] ?? '') === 'finalizar') {
        if ($aviso !== null) { // mudou algo: deixa o cliente revisar antes de comprar
            redirecionar('carrinho.php', $aviso . ' Confira o carrinho e finalize de novo.', 'error');
        }
        try {
            $pedido_id = finalizar_compra($conn, (int)$_SESSION['usuario_id'], carrinho());
            unset($_SESSION['carrinho']);
            redirecionar('meus_pedidos.php', "Compra #$pedido_id realizada com sucesso! Obrigado por comprar na Entrelinhas.");
        } catch (mysqli_sql_exception $e) { // erro do banco: não mostramos detalhes ao cliente
            redirecionar('carrinho.php', 'Não foi possível concluir a compra. Tente novamente.', 'error');
        } catch (RuntimeException $e) {   // problemas que nós mesmos descrevemos (estoque etc.)
            redirecionar('carrinho.php', $e->getMessage(), 'error');
        }
    }

    redirecionar('carrinho.php', $aviso ?? 'Carrinho atualizado.', $aviso ? 'error' : 'success');
}

// -----------------------------------------------
// MONTAGEM DA TELA
// -----------------------------------------------
$itens   = carrinho_itens($conn);
$total_c = 0;
$unid    = 0;
foreach ($itens as $it) {
    $total_c += centavos($it['preco']) * $it['qtd'];
    $unid    += $it['qtd'];
}

$titulo_pagina = 'Carrinho';
$pagina_ativa  = 'carrinho';
include('cabecalho_loja.php');
?>

<div class="shelf-head">
    <h2><?php echo icone('carrinho'); ?> Seu carrinho</h2>
    <a href="loja.php" class="btn-back"><?php echo icone('voltar'); ?> Continuar comprando</a>
</div>

<?php mostrar_mensagem(); ?>

<?php if (!$itens): ?>

    <div class="empty-shelf">
        <?php echo icone('carrinho'); ?>
        <p>Seu carrinho está vazio.</p>
        <a href="loja.php" class="btn-primary"><?php echo icone('livro'); ?> Ver os livros</a>
    </div>

<?php else: ?>

    <form method="post" action="" class="cart-form">
        <?php echo csrf_campo(); ?>
        <!-- Botão padrão (Enter nos campos de quantidade só atualiza; não finaliza a compra) -->
        <button type="submit" name="acao" value="atualizar" class="visually-hidden" tabindex="-1">Atualizar</button>

        <div class="cart-items">
            <?php foreach ($itens as $id => $it): ?>
                <?php $est = (int)$it['estoque']; ?>
                <article class="cart-item">
                    <a href="livro.php?id=<?php echo (int)$id; ?>" class="cart-cover">
                        <?php echo capa_html($it); ?>
                    </a>

                    <div class="cart-info">
                        <a href="livro.php?id=<?php echo (int)$id; ?>" class="cart-title"><?php echo h($it['titulo']); ?></a>
                        <span class="book-author"><?php echo h($it['autor_nome']); ?></span>
                        <span class="text-muted"><?php echo h(dinheiro($it['preco'])); ?> cada</span>
                        <?php if ($it['qtd'] > $est): ?>
                            <span class="stock-tag low">Estoque atual: <?php echo $est; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="cart-qty">
                        <label for="qtd<?php echo (int)$id; ?>">Qtd.</label>
                        <input type="number" id="qtd<?php echo (int)$id; ?>" name="qtd[<?php echo (int)$id; ?>]"
                            value="<?php echo (int)$it['qtd']; ?>" min="0" max="<?php echo $est; ?>" class="qty-input">
                    </div>

                    <div class="cart-subtotal">
                        <?php echo h(dinheiro(centavos($it['preco']) * $it['qtd'] / 100)); ?>
                    </div>

                    <button type="submit" name="remover" value="<?php echo (int)$id; ?>" class="btn-delete cart-remove"
                        formnovalidate title="Remover <?php echo h($it['titulo']); ?>" aria-label="Remover <?php echo h($it['titulo']); ?>">
                        <?php echo icone('excluir'); ?> Remover
                    </button>
                </article>
            <?php endforeach; ?>
        </div>

        <aside class="cart-summary" aria-label="Resumo da compra">
            <h3>Resumo</h3>
            <div class="summary-line"><span>Livros</span><span><?php echo $unid; ?></span></div>
            <div class="summary-line total">
                <span>Total</span>
                <span><?php echo h(dinheiro($total_c / 100)); ?></span>
            </div>

            <button type="submit" name="acao" value="finalizar" class="btn-primary btn-lg">
                <?php echo icone('check'); ?> Finalizar compra
            </button>
            <button type="submit" name="acao" value="atualizar" class="btn-back">Atualizar carrinho</button>

            <small>Projeto escolar: nenhum pagamento é cobrado e nada é enviado.</small>
        </aside>
    </form>

<?php endif; ?>

<?php include('rodape_loja.php'); ?>
