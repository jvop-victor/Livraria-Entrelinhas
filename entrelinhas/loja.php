<?php
/*
 * =============================================
 * ARQUIVO: loja.php
 * FUNÇÃO: Vitrine da livraria (área do CLIENTE)
 * =============================================
 *
 * O cliente vê os livros cadastrados em "prateleiras" de cards, filtra por
 * gênero, busca por título/autor/editora, ordena por preço e adiciona ao
 * carrinho. A finalização da compra é em carrinho.php.
 *
 *   ?busca=...   texto procurado em título, autor e editora
 *   ?genero=...  um gênero
 *   ?ordem=...   recentes | titulo | menor | maior
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'loja'); // somente cliente

// -----------------------------------------------
// ADICIONAR AO CARRINHO (por POST)
// -----------------------------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!csrf_valido()) {
        redirecionar(url_atual(), 'Sessão expirada. Recarregue a página e tente de novo.', 'error');
    }
    if (($_POST['acao'] ?? '') === 'adicionar' && pode('comprar')) {
        [$ok, $msg] = carrinho_adicionar($conn, intval($_POST['livro_id'] ?? 0), 1);
        redirecionar(url_atual(), $msg, $ok ? 'success' : 'error');
    }
    redirecionar(url_atual());
}

// -----------------------------------------------
// FILTROS E ORDEM
// -----------------------------------------------
$ordens = [
    'recentes' => ['Mais recentes',  'l.id DESC'],
    'titulo'   => ['Título (A a Z)', 'l.titulo ASC'],
    'menor'    => ['Menor preço',    'l.preco ASC, l.titulo ASC'],
    'maior'    => ['Maior preço',    'l.preco DESC, l.titulo ASC'],
];

$f_busca  = trim($_GET['busca'] ?? '');
$f_genero = trim($_GET['genero'] ?? '');
$f_ordem  = array_key_exists($_GET['ordem'] ?? '', $ordens) ? $_GET['ordem'] : 'recentes';

$where  = "1=1";
$params = [];
$types  = "";

if ($f_busca !== '') {
    $where   .= " AND (l.titulo LIKE ? OR a.nome LIKE ? OR l.editora LIKE ?)";
    $like     = "%" . $f_busca . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= "sss";
}
if ($f_genero !== '') {
    $where   .= " AND l.genero = ?";
    $params[] = $f_genero;
    $types   .= "s";
}
$tem_filtro = ($f_busca !== '' || $f_genero !== '');

// Monta o endereço da loja trocando só alguns filtros (usado nos chips)
function url_loja(array $troca = []): string
{
    global $f_busca, $f_genero, $f_ordem;
    $q = array_merge(['busca' => $f_busca, 'genero' => $f_genero, 'ordem' => $f_ordem], $troca);
    $q = array_filter($q, fn($v) => $v !== '' && $v !== null);
    if (($q['ordem'] ?? '') === 'recentes') unset($q['ordem']); // é o padrão
    return 'loja.php' . ($q ? '?' . http_build_query($q) : '');
}

// -----------------------------------------------
// CONSULTAS
// -----------------------------------------------
$sql = "SELECT l.*, a.nome AS autor_nome
        FROM livros l
        JOIN autores a ON a.id = l.autor_id
        WHERE $where
        ORDER BY " . $ordens[$f_ordem][1];
$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$livros = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$generos = $conn->query("SELECT genero, COUNT(*) AS n FROM livros
                         WHERE genero IS NOT NULL AND genero <> ''
                         GROUP BY genero ORDER BY genero")->fetch_all(MYSQLI_ASSOC);
$totais  = $conn->query("SELECT COUNT(*) AS livros, COUNT(DISTINCT autor_id) AS autores FROM livros")->fetch_assoc();

$titulo_pagina = 'Livros';
$pagina_ativa  = 'loja';
include('cabecalho_loja.php');
?>

<?php if (!$tem_filtro): ?>
    <!-- Faixa de boas-vindas (some quando o cliente filtra ou busca) -->
    <section class="store-hero">
        <div class="store-hero-text">
            <p class="eyebrow">Entrelinhas Livraria</p>
            <h1>Sua próxima leitura está aqui</h1>
            <p>
                Olá, <?php echo h(strtok($_SESSION['nome'], ' ')); ?>!
                Escolha entre <strong><?php echo (int)$totais['livros']; ?></strong> título(s)
                de <strong><?php echo (int)$totais['autores']; ?></strong> autor(es).
            </p>
            <a href="#prateleira" class="btn-primary"><?php echo icone('livro'); ?> Ver os livros</a>
        </div>
    </section>
<?php endif; ?>

<?php mostrar_mensagem(); ?>

<section id="prateleira" class="shelf">

    <div class="shelf-head">
        <h2>
            <?php if ($f_busca !== ''): ?>
                Resultados para &ldquo;<?php echo h($f_busca); ?>&rdquo;
            <?php elseif ($f_genero !== ''): ?>
                <?php echo h($f_genero); ?>
            <?php else: ?>
                Nossos livros
            <?php endif; ?>
        </h2>

        <!-- Ordenar: reenvia os filtros atuais em campos ocultos -->
        <form method="get" action="loja.php" class="sort-form">
            <?php if ($f_busca !== ''): ?><input type="hidden" name="busca" value="<?php echo h($f_busca); ?>"><?php endif; ?>
            <?php if ($f_genero !== ''): ?><input type="hidden" name="genero" value="<?php echo h($f_genero); ?>"><?php endif; ?>
            <label for="ordem">Ordenar por</label>
            <select id="ordem" name="ordem" onchange="this.form.submit()">
                <?php foreach ($ordens as $chave => [$rotulo]): ?>
                    <option value="<?php echo $chave; ?>" <?php echo $f_ordem === $chave ? 'selected' : ''; ?>>
                        <?php echo h($rotulo); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn-back">Ordenar</button></noscript>
        </form>
    </div>

    <!-- Gêneros: cada um é um link que filtra a vitrine -->
    <nav class="chips" aria-label="Gêneros">
        <a href="<?php echo h(url_loja(['genero' => ''])); ?>" class="chip <?php echo $f_genero === '' ? 'active' : ''; ?>">Todos</a>
        <?php foreach ($generos as $g): ?>
            <a href="<?php echo h(url_loja(['genero' => $g['genero']])); ?>"
                class="chip <?php echo $f_genero === $g['genero'] ? 'active' : ''; ?>">
                <?php echo h($g['genero']); ?> <span class="chip-n"><?php echo (int)$g['n']; ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <p class="result-count">
        <?php echo count($livros); ?> livro(s)
        <?php if ($tem_filtro): ?> &mdash; <a href="loja.php">limpar filtros</a><?php endif; ?>
    </p>

    <?php if ($livros): ?>
        <div class="book-grid">
            <?php foreach ($livros as $l): ?>
                <?php $est = (int)$l['estoque']; ?>
                <article class="book-card <?php echo $est === 0 ? 'is-out' : ''; ?>">

                    <a href="livro.php?id=<?php echo (int)$l['id']; ?>" class="book-cover"
                        aria-label="Ver detalhes de <?php echo h($l['titulo']); ?>">
                        <?php echo capa_html($l); ?>
                        <?php if ($est === 0): ?>
                            <span class="cover-tag out">Esgotado</span>
                        <?php elseif ($est <= 3): ?>
                            <span class="cover-tag low">Últimas unidades</span>
                        <?php endif; ?>
                    </a>

                    <div class="book-body">
                        <?php if (!empty($l['genero'])): ?>
                            <span class="book-genre"><?php echo h($l['genero']); ?></span>
                        <?php endif; ?>
                        <h3 class="book-title">
                            <a href="livro.php?id=<?php echo (int)$l['id']; ?>"><?php echo h($l['titulo']); ?></a>
                        </h3>
                        <p class="book-author"><?php echo h($l['autor_nome']); ?></p>

                        <div class="book-buy">
                            <span class="book-price"><?php echo h(dinheiro($l['preco'])); ?></span>
                            <?php if ($est > 0): ?>
                                <form method="post" action="" class="inline-form">
                                    <?php echo csrf_campo(); ?>
                                    <input type="hidden" name="acao" value="adicionar">
                                    <input type="hidden" name="livro_id" value="<?php echo (int)$l['id']; ?>">
                                    <button type="submit" class="btn-add" title="Adicionar <?php echo h($l['titulo']); ?> ao carrinho">
                                        <?php echo icone('carrinho'); ?> Adicionar
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="stock-tag out">Indisponível</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-shelf">
            <?php echo icone('livro'); ?>
            <p>Nenhum livro encontrado<?php echo $tem_filtro ? ' com esses filtros' : ' por aqui ainda'; ?>.</p>
            <?php if ($tem_filtro): ?><a href="loja.php" class="btn-back">Ver todos os livros</a><?php endif; ?>
        </div>
    <?php endif; ?>

</section>

<?php include('rodape_loja.php'); ?>
