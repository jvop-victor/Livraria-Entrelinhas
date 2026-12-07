<?php
/*
 * =============================================
 * ARQUIVO: cadastro_livro.php
 * FUNÇÃO: Cadastro de livros (preço, estoque e capa) — somente administrador
 * =============================================
 *
 * Tabela: livros
 *   (id, autor_id, titulo, editora, genero, link_pdf, sinopse, imagem_capa, preco, estoque)
 *
 *   C -> POST sem id         -> INSERT
 *   R -> SELECT ao carregar  -> tabela no final da página
 *   U -> POST com id         -> UPDATE (abre com ?edit_id=X)
 *   D -> POST acao=excluir   -> DELETE (bloqueado se o livro já foi vendido)
 *
 * ?autor_id=X abre o formulário com o autor escolhido e mostra só os livros dele.
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'livros_gravar'); // somente administrador

$mensagem = null;
$class    = null;

$filtro_autor = isset($_GET['autor_id']) ? intval($_GET['autor_id']) : 0;
$url_lista    = 'cadastro_livro.php' . ($filtro_autor ? '?autor_id=' . $filtro_autor : '');

$livro = [
    'id' => '', 'autor_id' => $filtro_autor ?: '', 'titulo' => '', 'editora' => '',
    'genero' => '', 'link_pdf' => '', 'sinopse' => '', 'imagem_capa' => '',
    'preco' => '', 'estoque' => '0'
];

// -----------------------------------------------
// READ — carrega o livro para edição
// -----------------------------------------------
if (isset($_GET['edit_id'])) {
    $stmt = $conn->prepare("SELECT * FROM livros WHERE id = ?");
    $eid  = intval($_GET['edit_id']);
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $achado = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($achado) $livro = $achado;
}

// -----------------------------------------------
// CREATE / UPDATE / DELETE
// -----------------------------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    if (!csrf_valido()) {
        $mensagem = "Sessão expirada. Recarregue a página e tente de novo.";
        $class    = "error";

    } elseif (($_POST['acao'] ?? '') === 'excluir') {
        // ---- DELETE ----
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

                if ($arq) remover_imagem($arq['imagem_capa']); // apaga o arquivo da capa
                redirecionar($url_lista, 'Livro excluído!');
            }
        } catch (mysqli_sql_exception $e) {
            $mensagem = "Erro ao excluir: " . $e->getMessage();
            $class    = "error";
        }

    } else {
        // ---- CREATE / UPDATE ----
        $id       = intval($_POST['id'] ?? 0);
        $autor_id = intval($_POST['autor'] ?? 0);
        $titulo   = trim($_POST['titulo'] ?? '');
        $editora  = trim($_POST['editora'] ?? '');
        $genero   = trim($_POST['genero'] ?? '');
        $previa   = trim($_POST['previa'] ?? '');
        $sinopse  = trim($_POST['sinopse'] ?? '');
        $preco    = preco_valido($_POST['preco'] ?? '');
        $estoque  = filter_var($_POST['estoque'] ?? '', FILTER_VALIDATE_INT);

        // Mantém o que a pessoa digitou caso dê erro (a capa atual continua a mesma)
        $livro = array_merge($livro, [
            'id' => $id ?: '', 'autor_id' => $autor_id ?: '', 'titulo' => $titulo, 'editora' => $editora,
            'genero' => $genero, 'link_pdf' => $previa, 'sinopse' => $sinopse,
            'preco' => $_POST['preco'] ?? '', 'estoque' => $_POST['estoque'] ?? '0'
        ]);

        if ($autor_id <= 0) {
            $mensagem = "Selecione o autor do livro.";
            $class    = "error";
        } elseif ($titulo === '' || mb_strlen($titulo) > 100 || mb_strlen($editora) > 100) {
            $mensagem = "Informe o título (até 100 caracteres). A editora também aceita até 100.";
            $class    = "error";
        } elseif ($genero === '' || mb_strlen($genero) > 50) {
            $mensagem = "Selecione o gênero do livro.";
            $class    = "error";
        } elseif ($preco === null) {
            $mensagem = "Preço inválido. Use um valor como 39,90.";
            $class    = "error";
        } elseif ($estoque === false || $estoque < 0 || $estoque > 100000) {
            $mensagem = "O estoque deve ser um número inteiro de 0 a 100000.";
            $class    = "error";
        } elseif ($previa !== '' && (!filter_var($previa, FILTER_VALIDATE_URL)
                    || !preg_match('#^https?://#i', $previa) || strlen($previa) > 255)) {
            $mensagem = "O link da prévia deve começar com http:// ou https://";
            $class    = "error";
        } else {
            // Capa (opcional)
            $imagem = null;
            if (isset($_FILES['capa']) && $_FILES['capa']['error'] !== UPLOAD_ERR_NO_FILE) {
                [$imagem, $erro_img] = salvar_imagem($_FILES['capa'], 'capas', 600);
                if ($erro_img) {
                    $mensagem = $erro_img;
                    $class    = "error";
                }
            }

            if ($class !== "error") {
                $previa_db = ($previa === '') ? null : $previa;
                try {
                    if ($id) {
                        // Guarda a capa antiga para apagar se uma nova foi enviada
                        $q = $conn->prepare("SELECT imagem_capa FROM livros WHERE id = ?");
                        $q->bind_param("i", $id);
                        $q->execute();
                        $antiga = $q->get_result()->fetch_assoc()['imagem_capa'] ?? null;
                        $q->close();

                        // UPDATE — só troca a capa se uma nova foi enviada
                        $sql    = "UPDATE livros SET autor_id=?, titulo=?, editora=?, genero=?, link_pdf=?, sinopse=?, preco=?, estoque=?";
                        $tipos  = "issssssi";
                        $params = [$autor_id, $titulo, $editora, $genero, $previa_db, $sinopse, $preco, $estoque];
                        if ($imagem) {
                            $sql .= ", imagem_capa=?";
                            $tipos .= "s";
                            $params[] = $imagem;
                        }
                        $sql   .= " WHERE id=?";
                        $tipos .= "i";
                        $params[] = $id;

                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param($tipos, ...$params);
                        $stmt->execute();
                        $stmt->close();
                        if ($imagem) remover_imagem($antiga);
                        $ok = "Livro atualizado com sucesso!";
                    } else {
                        $stmt = $conn->prepare("INSERT INTO livros
                            (autor_id, titulo, editora, genero, link_pdf, sinopse, imagem_capa, preco, estoque)
                            VALUES (?,?,?,?,?,?,?,?,?)");
                        $stmt->bind_param("isssssssi", $autor_id, $titulo, $editora, $genero, $previa_db, $sinopse, $imagem, $preco, $estoque);
                        $stmt->execute();
                        $stmt->close();
                        $ok = "Livro cadastrado com sucesso!";
                    }
                    redirecionar($url_lista, $ok);
                } catch (mysqli_sql_exception $e) {
                    if ($imagem) remover_imagem($imagem); // não deixa capa órfã
                    $mensagem = ($e->getCode() == 1452)
                        ? "O autor escolhido não existe mais. Recarregue a página."
                        : "Erro: " . $e->getMessage();
                    $class = "error";
                }
            }
        }
    }
}

// -----------------------------------------------
// READ — autores (para o select) e listagem
// -----------------------------------------------
$autores = $conn->query("SELECT id, nome FROM autores ORDER BY nome")->fetch_all(MYSQLI_ASSOC);

$nome_filtro = '';
foreach ($autores as $a) {
    if ((int)$a['id'] === $filtro_autor) $nome_filtro = $a['nome'];
}

// Com ?autor_id mostra os livros dele; sem filtro, os 10 últimos cadastrados
$sql = "SELECT l.*, a.nome AS autor_nome
        FROM livros l
        JOIN autores a ON a.id = l.autor_id"
    . ($filtro_autor ? " WHERE l.autor_id = ?" : "")
    . " ORDER BY l.id DESC"
    . ($filtro_autor ? "" : " LIMIT 10");
$stmt = $conn->prepare($sql);
if ($filtro_autor) $stmt->bind_param("i", $filtro_autor);
$stmt->execute();
$livros = $stmt->get_result();
$stmt->close();

// O gênero atual do livro sempre aparece na lista, mesmo que não esteja em GENEROS
$opcoes_genero = GENEROS;
if ($livro['genero'] !== '' && !in_array($livro['genero'], $opcoes_genero, true)) {
    $opcoes_genero[] = $livro['genero'];
}

$editando      = !empty($livro['id']);
$titulo_pagina = $editando ? 'Editar livro' : 'Cadastrar livros';
include('cabecalho_admin.php');
?>

        <div class="page-header-bar">
            <h2><?php echo icone('livro'); ?> <?php echo $editando ? 'Editar Livro' : 'Cadastrar Livros'; ?></h2>
            <div class="header-actions">
                <a href="cadastro_autor.php" class="btn-back"><?php echo icone('voltar'); ?> Autores</a>
                <a href="index.php" class="btn-back">Menu</a>
            </div>
        </div>

        <?php mostrar_mensagem($mensagem, $class); ?>

        <?php if (!$autores): ?>
            <div class="message error" role="alert">
                <?php echo icone('x'); ?>
                <span>Cadastre ao menos um autor antes de cadastrar livros. <a href="cadastro_autor.php">Ir para Autores</a></span>
            </div>
        <?php endif; ?>

        <form method="post" action="" enctype="multipart/form-data">
            <?php echo csrf_campo(); ?>
            <input type="hidden" name="id" value="<?php echo h($livro['id']); ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="autor">Autor</label>
                    <select id="autor" name="autor" required>
                        <option value="">Selecione o autor</option>
                        <?php foreach ($autores as $a): ?>
                            <option value="<?php echo (int)$a['id']; ?>"
                                <?php echo ((int)$livro['autor_id'] === (int)$a['id']) ? 'selected' : ''; ?>>
                                <?php echo h($a['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="titulo">Título</label>
                    <input type="text" id="titulo" name="titulo" maxlength="100"
                        value="<?php echo h($livro['titulo']); ?>"
                        placeholder="Ex.: Dom Casmurro" required>
                </div>
                <div class="form-group">
                    <label for="editora">Editora</label>
                    <input type="text" id="editora" name="editora" maxlength="100"
                        value="<?php echo h($livro['editora']); ?>"
                        placeholder="Ex.: Companhia das Letras">
                </div>
                <div class="form-group">
                    <label for="genero">Gênero</label>
                    <select id="genero" name="genero" required>
                        <option value="">Selecione o gênero</option>
                        <?php foreach ($opcoes_genero as $g): ?>
                            <option value="<?php echo h($g); ?>" <?php echo $livro['genero'] === $g ? 'selected' : ''; ?>>
                                <?php echo h($g); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="preco">Preço (R$)</label>
                    <input type="number" id="preco" name="preco" min="0" max="99999.99" step="0.01"
                        value="<?php echo h($livro['preco']); ?>"
                        placeholder="Ex.: 39.90" required>
                </div>
                <div class="form-group">
                    <label for="estoque">Estoque (unidades)</label>
                    <input type="number" id="estoque" name="estoque" min="0" max="100000" step="1"
                        value="<?php echo h($livro['estoque']); ?>" required>
                    <small>Com estoque 0 o livro aparece como esgotado na loja.</small>
                </div>
                <div class="form-group">
                    <label for="previa">Link da prévia</label>
                    <input type="url" id="previa" name="previa" maxlength="255"
                        value="<?php echo h($livro['link_pdf']); ?>"
                        placeholder="https://books.google.com.br/...">
                    <small>Link de amostra ou prévia do livro</small>
                </div>
                <div class="form-group">
                    <label for="capa">Capa do livro</label>
                    <input type="file" id="capa" name="capa" accept="image/png,image/jpeg">
                    <small>JPG ou PNG, até 5 MB<?php echo $editando ? '. Deixe vazio para manter a capa atual' : ''; ?></small>

                    <?php if (!empty($livro['imagem_capa'])): ?>
                        <div class="current-image">
                            <img src="<?php echo h($livro['imagem_capa']); ?>" alt="Capa atual de <?php echo h($livro['titulo']); ?>">
                            <small>Capa atual</small>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="form-group full">
                    <label for="sinopse">Sinopse</label>
                    <textarea id="sinopse" name="sinopse" placeholder="Escreva a sinopse do livro..."><?php echo h($livro['sinopse']); ?></textarea>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-primary" <?php echo !$autores ? 'disabled' : ''; ?>>
                        <?php echo icone('salvar'); ?> <?php echo $editando ? 'Atualizar livro' : 'Salvar livro'; ?>
                    </button>
                    <?php if ($editando): ?>
                        <a href="<?php echo h($url_lista); ?>" class="btn-back">Cancelar</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <h3><?php echo $filtro_autor ? 'Livros de ' . h($nome_filtro ?: 'autor selecionado') : 'Últimos livros cadastrados'; ?></h3>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th class="col-capa">Capa</th>
                        <th>Título</th>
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
                            <tr>
                                <td class="col-capa">
                                    <?php if (!empty($row['imagem_capa'])): ?>
                                        <img src="<?php echo h($row['imagem_capa']); ?>" alt="Capa" class="table-thumbnail" loading="lazy">
                                    <?php else: ?>
                                        <div class="no-image">Sem capa</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo h($row['titulo']); ?>
                                    <small><?php echo h($row['autor_nome']); ?></small>
                                </td>
                                <td><?php echo h($row['editora']) ?: '-'; ?></td>
                                <td><?php echo h($row['genero']) ?: '-'; ?></td>
                                <td><?php echo h(dinheiro($row['preco'])); ?></td>
                                <td><?php echo (int)$row['estoque']; ?></td>
                                <td class="col-previa">
                                    <?php if (!empty($row['link_pdf'])): ?>
                                        <a href="<?php echo h($row['link_pdf']); ?>" target="_blank" rel="noopener noreferrer" class="btn-previa">
                                            <?php echo icone('livro'); ?> Ler prévia
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-acoes">
                                    <div class="action-buttons">
                                        <a href="?edit_id=<?php echo (int)$row['id']; ?><?php echo $filtro_autor ? '&autor_id=' . $filtro_autor : ''; ?>" class="btn-edit">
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
                            <td colspan="8" class="empty-cell">
                                <?php echo $filtro_autor ? 'Esse autor ainda não tem livros cadastrados.' : 'Nenhum livro cadastrado. Use o formulário acima para adicionar o primeiro.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

<?php include('rodape_admin.php'); ?>
