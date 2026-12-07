<?php
/*
 * =============================================
 * ARQUIVO: livro.php
 * FUNÇÃO: Página de um livro na loja (capa, sinopse, preço e compra)
 * =============================================
 *
 * ?id=X abre o livro. O cliente escolhe a quantidade e adiciona ao carrinho.
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'loja'); // somente cliente

$id = intval($_GET['id'] ?? 0);

// -----------------------------------------------
// ADICIONAR AO CARRINHO (por POST)
// -----------------------------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!csrf_valido()) {
        redirecionar(url_atual(), 'Sessão expirada. Recarregue a página e tente de novo.', 'error');
    }
    if (($_POST['acao'] ?? '') === 'adicionar' && pode('comprar')) {
        [$ok, $msg] = carrinho_adicionar($conn, $id, intval($_POST['quantidade'] ?? 1));
        redirecionar(url_atual(), $msg, $ok ? 'success' : 'error');
    }
    redirecionar(url_atual());
}

// -----------------------------------------------
// BUSCA O LIVRO
// -----------------------------------------------
$stmt = $conn->prepare("SELECT l.*, a.nome AS autor_nome, a.pais AS autor_pais, a.imagem AS autor_imagem
                        FROM livros l
                        JOIN autores a ON a.id = l.autor_id
                        WHERE l.id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$livro = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$livro) {
    redirecionar('loja.php', 'Livro não encontrado.', 'error');
}

// Outros livros do mesmo autor
$stmt = $conn->prepare("SELECT l.*, a.nome AS autor_nome
                        FROM livros l
                        JOIN autores a ON a.id = l.autor_id
                        WHERE l.autor_id = ? AND l.id <> ?
                        ORDER BY l.titulo LIMIT 4");
$stmt->bind_param("ii", $livro['autor_id'], $id);
$stmt->execute();
$outros = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$estoque    = (int)$livro['estoque'];
$no_carrinho = (int)(carrinho()[$id] ?? 0);
$maximo     = max(1, min($estoque - $no_carrinho, 10)); // quantas ainda cabem no carrinho

$titulo_pagina = $livro['titulo'];
$pagina_ativa  = 'loja';
include('cabecalho_loja.php');
?>

<a href="loja.php" class="back-link"><?php echo icone('voltar'); ?> Voltar aos livros</a>

<?php mostrar_mensagem(); ?>

<section class="book-detail">

    <div class="detail-cover <?php echo $estoque === 0 ? 'is-out' : ''; ?>">
        <?php echo capa_html($livro); ?>
        <?php if ($estoque === 0): ?>
            <span class="cover-tag out">Esgotado</span>
        <?php elseif ($estoque <= 3): ?>
            <span class="cover-tag low">Últimas unidades</span>
        <?php endif; ?>
    </div>

    <div class="detail-info">
        <?php if (!empty($livro['genero'])): ?>
            <a href="loja.php?genero=<?php echo urlencode($livro['genero']); ?>" class="book-genre"><?php echo h($livro['genero']); ?></a>
        <?php endif; ?>

        <h1 class="detail-title"><?php echo h($livro['titulo']); ?></h1>
        <p class="detail-author">
            de <a href="loja.php?busca=<?php echo urlencode($livro['autor_nome']); ?>"><?php echo h($livro['autor_nome']); ?></a>
            <?php if (!empty($livro['autor_pais'])): ?><span class="text-muted">(<?php echo h($livro['autor_pais']); ?>)</span><?php endif; ?>
        </p>

        <p class="detail-price"><?php echo h(dinheiro($livro['preco'])); ?></p>

        <p class="detail-stock">
            <?php if ($estoque === 0): ?>
                <span class="stock-tag out">Esgotado</span>
            <?php elseif ($estoque <= 3): ?>
                <span class="stock-tag low">Restam apenas <?php echo $estoque; ?> unidade(s)</span>
            <?php else: ?>
                <span class="stock-tag ok">Em estoque</span>
            <?php endif; ?>
        </p>

        <?php if ($estoque > 0): ?>
            <form method="post" action="" class="buy-form">
                <?php echo csrf_campo(); ?>
                <input type="hidden" name="acao" value="adicionar">

                <?php if ($no_carrinho >= $estoque): ?>
                    <p class="text-muted">Você já tem no carrinho todas as unidades disponíveis.</p>
                    <a href="carrinho.php" class="btn-primary"><?php echo icone('carrinho'); ?> Ir para o carrinho</a>
                <?php else: ?>
                    <div class="buy-row">
                        <div class="form-group">
                            <label for="quantidade">Quantidade</label>
                            <select id="quantidade" name="quantidade">
                                <?php for ($q = 1; $q <= $maximo; $q++): ?>
                                    <option value="<?php echo $q; ?>"><?php echo $q; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn-primary btn-lg"><?php echo icone('carrinho'); ?> Adicionar ao carrinho</button>
                    </div>
                    <?php if ($no_carrinho > 0): ?>
                        <small>Você já tem <?php echo $no_carrinho; ?> no carrinho.</small>
                    <?php endif; ?>
                <?php endif; ?>
            </form>
        <?php endif; ?>

        <dl class="detail-facts">
            <?php if (!empty($livro['editora'])): ?>
                <div><dt>Editora</dt><dd><?php echo h($livro['editora']); ?></dd></div>
            <?php endif; ?>
            <div><dt>Autor</dt><dd><?php echo h($livro['autor_nome']); ?></dd></div>
            <?php if (!empty($livro['genero'])): ?>
                <div><dt>Gênero</dt><dd><?php echo h($livro['genero']); ?></dd></div>
            <?php endif; ?>
        </dl>

        <?php if (!empty($livro['link_pdf'])): ?>
            <a href="<?php echo h($livro['link_pdf']); ?>" target="_blank" rel="noopener noreferrer" class="btn-previa">
                <?php echo icone('externo'); ?> Ler prévia do livro
            </a>
        <?php endif; ?>

        <?php if (!empty($livro['sinopse'])): ?>
            <h2 class="detail-sub">Sinopse</h2>
            <p class="detail-synopsis"><?php echo nl2br(h($livro['sinopse'])); ?></p>
        <?php endif; ?>
    </div>
</section>

<?php if ($outros): ?>
    <section class="shelf">
        <div class="shelf-head">
            <h2>Mais de <?php echo h($livro['autor_nome']); ?></h2>
        </div>
        <div class="book-grid">
            <?php foreach ($outros as $o): ?>
                <article class="book-card <?php echo (int)$o['estoque'] === 0 ? 'is-out' : ''; ?>">
                    <a href="livro.php?id=<?php echo (int)$o['id']; ?>" class="book-cover"
                        aria-label="Ver detalhes de <?php echo h($o['titulo']); ?>">
                        <?php echo capa_html($o); ?>
                        <?php if ((int)$o['estoque'] === 0): ?><span class="cover-tag out">Esgotado</span><?php endif; ?>
                    </a>
                    <div class="book-body">
                        <h3 class="book-title"><a href="livro.php?id=<?php echo (int)$o['id']; ?>"><?php echo h($o['titulo']); ?></a></h3>
                        <div class="book-buy">
                            <span class="book-price"><?php echo h(dinheiro($o['preco'])); ?></span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php include('rodape_loja.php'); ?>
