<?php
/*
 * =============================================
 * ARQUIVO: meus_pedidos.php
 * FUNÇÃO: Histórico de compras do cliente logado
 * =============================================
 *
 * Mostra só os pedidos do próprio usuário (a consulta filtra pelo id que está
 * na sessão, nunca por um valor enviado pelo navegador). Os preços exibidos
 * são os da época da compra (itens_pedido.preco_unitario).
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'loja'); // somente cliente

$usuario_id = (int)$_SESSION['usuario_id'];

$stmt = $conn->prepare("SELECT id, data_pedido, total
                        FROM pedidos
                        WHERE usuario_id = ?
                        ORDER BY data_pedido DESC, id DESC");
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$pedidos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$itens_por_pedido = [];
if ($pedidos) {
    $ids = implode(',', array_map(fn($p) => (int)$p['id'], $pedidos)); // só inteiros: seguro
    $res = $conn->query("SELECT i.pedido_id, i.quantidade, i.preco_unitario,
                                l.id AS livro_id, l.titulo, l.imagem_capa, a.nome AS autor_nome
                         FROM itens_pedido i
                         JOIN livros l  ON l.id = i.livro_id
                         JOIN autores a ON a.id = l.autor_id
                         WHERE i.pedido_id IN ($ids)
                         ORDER BY i.id");
    while ($it = $res->fetch_assoc()) {
        $it['id'] = $it['livro_id']; // capa_html() espera o campo "id"
        $itens_por_pedido[$it['pedido_id']][] = $it;
    }
}

$titulo_pagina = 'Meus pedidos';
$pagina_ativa  = 'pedidos';
include('cabecalho_loja.php');
?>

<div class="shelf-head">
    <h2><?php echo icone('recibo'); ?> Meus pedidos</h2>
    <a href="loja.php" class="btn-back"><?php echo icone('voltar'); ?> Voltar aos livros</a>
</div>

<?php mostrar_mensagem(); ?>

<?php if (!$pedidos): ?>

    <div class="empty-shelf">
        <?php echo icone('recibo'); ?>
        <p>Você ainda não fez nenhuma compra.</p>
        <a href="loja.php" class="btn-primary"><?php echo icone('livro'); ?> Ver os livros</a>
    </div>

<?php else: ?>

    <div class="orders">
        <?php foreach ($pedidos as $p): ?>
            <article class="order-card">
                <header class="order-head">
                    <div>
                        <h3>Pedido #<?php echo (int)$p['id']; ?></h3>
                        <span class="text-muted"><?php echo h(data_hora_br($p['data_pedido'])); ?></span>
                    </div>
                    <div class="order-total">
                        <span class="text-muted">Total</span>
                        <strong><?php echo h(dinheiro($p['total'])); ?></strong>
                    </div>
                </header>

                <ul class="order-items">
                    <?php foreach ($itens_por_pedido[$p['id']] ?? [] as $it): ?>
                        <li>
                            <a href="livro.php?id=<?php echo (int)$it['livro_id']; ?>" class="order-cover">
                                <?php echo capa_html($it); ?>
                            </a>
                            <div class="order-item-info">
                                <a href="livro.php?id=<?php echo (int)$it['livro_id']; ?>"><?php echo h($it['titulo']); ?></a>
                                <span class="book-author"><?php echo h($it['autor_nome']); ?></span>
                                <span class="text-muted">
                                    <?php echo (int)$it['quantidade']; ?> x <?php echo h(dinheiro($it['preco_unitario'])); ?>
                                </span>
                            </div>
                            <div class="order-item-subtotal">
                                <?php echo h(dinheiro(centavos($it['preco_unitario']) * (int)$it['quantidade'] / 100)); ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
    </div>

<?php endif; ?>

<?php include('rodape_loja.php'); ?>
