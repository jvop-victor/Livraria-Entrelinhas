<?php
/*
 * =============================================
 * ARQUIVO: listagem_livros.php
 * FUNÇÃO: Biblioteca de livros do ADMIN — listar, filtrar, editar e excluir
 * =============================================
 *
 * Filtros (todos opcionais, combináveis):
 *   - Busca geral (título, autor ou editora)
 *   - Autor, gênero e situação do estoque
 *
 * O cliente não usa esta página: ele vê os livros na loja (loja.php).
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'livros_ver'); // somente administrador

$mensagem = null;
$class    = null;

// -----------------------------------------------
// DELETE (por POST)
// -----------------------------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    if (!csrf_valido()) {
        $mensagem = "Sessão expirada. Recarregue a página e tente de novo.";
        $class    = "error";

    } elseif (($_POST['acao'] ?? '') === 'excluir' && !pode('livros_gravar')) {
        $mensagem = "Seu perfil não pode excluir livros.";
        $class    = "error";

    } elseif (($_POST['acao'] ?? '') === 'excluir') {
        $id = intval($_POST['id'] ?? 0);
        try {
            $chk = $conn->prepare("SELECT COUNT(*) AS total FROM itens_pedido WHERE livro_id = ?");
            $chk->bind_param("i", $id);
            $chk->execute();
            $vendas = $chk->get_result()->fetch_assoc()['total'];
            $chk->close();

            if ($vendas > 0) {
                $mensagem = "Não é possível excluir: o livro já aparece em $vendas item(ns) de compras. Para tirá-lo da loja, zere o estoque.";
                $class    = "error";
            } else {
                $stmt = $conn->prepare("SELECT imagem_capa FROM livros WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $arq = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $stmt = $conn->prepare("DELETE FROM livros WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();

                if ($arq) remover_imagem($arq['imagem_capa']);
                redirecionar(url_atual(), 'Livro excluído!');
            }
        } catch (mysqli_sql_exception $e) {
            $mensagem = "Erro ao excluir: " . $e->getMessage();
            $class    = "error";
        }
    }
}

// -----------------------------------------------
// MONTAGEM DOS FILTROS DINÂMICOS
// -----------------------------------------------
// Começa com "1=1" (sempre verdadeiro) para poder concatenar ANDs
// sem verificar qual é o primeiro filtro.
$where  = "1=1";
$params = [];
$types  = "";

$f_busca   = trim($_GET['busca'] ?? '');
$f_autor   = intval($_GET['autor'] ?? 0);
$f_genero  = trim($_GET['genero'] ?? '');
$f_estoque = $_GET['estoque'] ?? '';

if ($f_busca !== '') {
    $where   .= " AND (l.titulo LIKE ? OR a.nome LIKE ? OR l.editora LIKE ?)";
    $like     = "%" . $f_busca . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= "sss";
}
if ($f_autor) {
    $where   .= " AND l.autor_id = ?";
    $params[] = $f_autor;
    $types   .= "i";
}
if ($f_genero !== '') {
    $where   .= " AND l.genero = ?";
    $params[] = $f_genero;
    $types   .= "s";
}
if ($f_estoque === 'baixo') {
    $where .= " AND l.estoque <= 3"; // esgotados e com poucas unidades
} elseif ($f_estoque === 'esgotado') {
    $where .= " AND l.estoque = 0";
} else {
    $f_estoque = '';
}

$tem_filtro = ($f_busca !== '' || $f_autor || $f_genero !== '' || $f_estoque !== '');

// Listas dos selects de filtro
$autores = $conn->query("SELECT id, nome FROM autores ORDER BY nome")->fetch_all(MYSQLI_ASSOC);
$generos = $conn->query("SELECT DISTINCT genero FROM livros WHERE genero IS NOT NULL AND genero <> '' ORDER BY genero")->fetch_all(MYSQLI_ASSOC);

// -----------------------------------------------
// CONSULTA PRINCIPAL COM FILTROS
// -----------------------------------------------
// JOIN une livros com autores para mostrar o nome do autor
$sql = "SELECT l.*, a.nome AS autor_nome
        FROM livros l
        JOIN autores a ON a.id = l.autor_id
        WHERE $where
        ORDER BY a.nome, l.titulo";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params); // ... = desempacota o array
}
$stmt->execute();
$livros = $stmt->get_result();
$stmt->close();

$titulo_pagina = 'Biblioteca de livros';
include('cabecalho_admin.php');
?>

        <div class="page-header-bar">
            <h2><?php echo icone('biblioteca'); ?> Biblioteca de Livros</h2>
            <div class="header-actions">
                <a href="cadastro_livro.php" class="btn-primary"><?php echo icone('mais'); ?> Novo livro</a>
                <a href="index.php" class="btn-back"><?php echo icone('voltar'); ?> Menu</a>
            </div>
        </div>

        <!-- Filtros combináveis (method="get": ficam na URL e podem ser compartilhados) -->
        <form method="get" class="filters">
            <div class="filter-group">
                <div class="filter-item">
                    <label for="busca">Busca geral</label>
                    <input type="text" id="busca" name="busca" value="<?php echo h($f_busca); ?>"
                        placeholder="Título, autor ou editora...">
                </div>
                <div class="filter-item">
                    <label for="autor">Autor</label>
                    <select id="autor" name="autor">
                        <option value="">Todos os autores</option>
                        <?php foreach ($autores as $a): ?>
                            <option value="<?php echo (int)$a['id']; ?>" <?php echo $f_autor === (int)$a['id'] ? 'selected' : ''; ?>>
                                <?php echo h($a['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-item">
                    <label for="genero">Gênero</label>
                    <select id="genero" name="genero">
                        <option value="">Todos os gêneros</option>
                        <?php foreach ($generos as $g): ?>
                            <option value="<?php echo h($g['genero']); ?>" <?php echo $f_genero === $g['genero'] ? 'selected' : ''; ?>>
                                <?php echo h($g['genero']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-item">
                    <label for="estoque">Estoque</label>
                    <select id="estoque" name="estoque">
                        <option value="">Todos</option>
                        <option value="baixo" <?php echo $f_estoque === 'baixo' ? 'selected' : ''; ?>>Baixo (3 ou menos)</option>
                        <option value="esgotado" <?php echo $f_estoque === 'esgotado' ? 'selected' : ''; ?>>Esgotado</option>
                    </select>
                </div>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn-primary"><?php echo icone('buscar'); ?> Filtrar</button>
                <?php if ($tem_filtro): ?>
                    <a href="listagem_livros.php" class="btn-back">Limpar</a>
                <?php endif; ?>
            </div>
        </form>

        <?php mostrar_mensagem($mensagem, $class); ?>

        <p class="result-count"><?php echo $livros->num_rows; ?> livro(s) <?php echo $tem_filtro ? 'com esses filtros' : 'no total'; ?></p>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th class="col-capa">Capa</th>
                        <th>Título</th>
                        <th>Autor</th>
                        <th>Editora</th>
                        <th>Gênero</th>
                        <th>Preço</th>
                        <th>Estoque</th>
                        <th class="col-previa">Prévia</th>
                        <th class="col-acoes">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($livros->num_rows > 0): ?>
                        <?php while ($row = $livros->fetch_assoc()): ?>
                            <?php $est = (int)$row['estoque']; ?>
                            <tr>
                                <td class="col-capa">
                                    <?php if (!empty($row['imagem_capa'])): ?>
                                        <img src="<?php echo h($row['imagem_capa']); ?>" alt="Capa" class="table-thumbnail" loading="lazy">
                                    <?php else: ?>
                                        <div class="no-image">Sem capa</div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h($row['titulo']); ?></td>
                                <td><?php echo h($row['autor_nome']); ?></td>
                                <td><?php echo h($row['editora']) ?: '-'; ?></td>
                                <td><?php echo h($row['genero']) ?: '-'; ?></td>
                                <td><?php echo h(dinheiro($row['preco'])); ?></td>
                                <td>
                                    <?php if ($est === 0): ?>
                                        <span class="stock-tag out">Esgotado</span>
                                    <?php elseif ($est <= 3): ?>
                                        <span class="stock-tag low"><?php echo $est; ?> un.</span>
                                    <?php else: ?>
                                        <span class="stock-tag ok"><?php echo $est; ?> un.</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-previa">
                                    <?php if (!empty($row['link_pdf'])): ?>
                                        <!-- rel="noopener noreferrer": a nova aba não acessa esta janela -->
                                        <a href="<?php echo h($row['link_pdf']); ?>" target="_blank" rel="noopener noreferrer" class="btn-previa">
                                            <?php echo icone('livro'); ?> Ler prévia
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-acoes">
                                    <div class="action-buttons">
                                        <a href="cadastro_livro.php?edit_id=<?php echo (int)$row['id']; ?>" class="btn-edit">
                                            <?php echo icone('editar'); ?> Editar
                                        </a>
                                        <?php echo botao_post(
                                            'excluir',
                                            ['id' => $row['id']],
                                            icone('excluir') . ' Excluir',
                                            'btn-delete',
                                            'Excluir ' . $row['titulo'] . '?'
                                        ); ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="empty-cell">
                                <?php echo $tem_filtro ? 'Nenhum livro encontrado com esses filtros.' : 'Nenhum livro cadastrado ainda.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

<?php include('rodape_admin.php'); ?>
