<?php
/*
 * =============================================
 * ARQUIVO: cadastro_autor.php
 * FUNÇÃO: Cadastro de autores (com foto) — somente administrador
 * =============================================
 *
 * Tabela: autores (id, nome, genero, pais, imagem)
 *
 *   C -> POST sem id         -> INSERT
 *   R -> SELECT ao carregar  -> tabela no final da página
 *   U -> POST com id         -> UPDATE (abre com ?edit_id=X)
 *   D -> POST acao=excluir   -> DELETE (bloqueado se o autor tiver livros)
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'autores_gravar'); // somente administrador

$mensagem = null;
$class    = null;

$autor = ['id' => '', 'nome' => '', 'genero' => '', 'pais' => '', 'imagem' => ''];

// -----------------------------------------------
// READ — carrega o autor para edição
// -----------------------------------------------
if (isset($_GET['edit_id'])) {
    $stmt = $conn->prepare("SELECT * FROM autores WHERE id = ?");
    $eid  = intval($_GET['edit_id']);
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $achado = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($achado) $autor = $achado;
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
            $chk = $conn->prepare("SELECT COUNT(*) AS total FROM livros WHERE autor_id = ?");
            $chk->bind_param("i", $id);
            $chk->execute();
            $total = $chk->get_result()->fetch_assoc()['total'];
            $chk->close();

            if ($total > 0) {
                $mensagem = "Não é possível excluir: o autor tem $total livro(s) cadastrado(s).";
                $class    = "error";
            } else {
                $stmt = $conn->prepare("SELECT imagem FROM autores WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $arq = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $stmt = $conn->prepare("DELETE FROM autores WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();

                if ($arq) remover_imagem($arq['imagem']); // apaga o arquivo da foto
                redirecionar('cadastro_autor.php', 'Autor excluído!');
            }
        } catch (mysqli_sql_exception $e) {
            $mensagem = "Erro ao excluir: " . $e->getMessage();
            $class    = "error";
        }

    } else {
        // ---- CREATE / UPDATE ----
        $id     = intval($_POST['id'] ?? 0);
        $nome   = trim($_POST['nome'] ?? '');
        $genero = trim($_POST['genero'] ?? '');
        $pais   = trim($_POST['pais'] ?? '');

        // Mantém o que a pessoa digitou caso dê erro (a foto atual continua a mesma)
        $autor = array_merge($autor, [
            'id' => $id ?: '', 'nome' => $nome, 'genero' => $genero, 'pais' => $pais
        ]);

        if ($nome === '' || $genero === '' || $pais === '') {
            $mensagem = "Preencha nome, gênero literário e país.";
            $class    = "error";
        } elseif (mb_strlen($nome) > 100 || mb_strlen($genero) > 50 || mb_strlen($pais) > 50) {
            $mensagem = "Algum campo passou do tamanho máximo (nome 100, gênero 50, país 50).";
            $class    = "error";
        } else {
            // Foto (opcional)
            $imagem = null;
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
                [$imagem, $erro_img] = salvar_imagem($_FILES['foto'], 'autores', 400);
                if ($erro_img) {
                    $mensagem = $erro_img;
                    $class    = "error";
                }
            }

            if ($class !== "error") {
                try {
                    if ($id) {
                        // Guarda a foto antiga para apagar se uma nova foi enviada
                        $q = $conn->prepare("SELECT imagem FROM autores WHERE id = ?");
                        $q->bind_param("i", $id);
                        $q->execute();
                        $antiga = $q->get_result()->fetch_assoc()['imagem'] ?? null;
                        $q->close();

                        // UPDATE — só troca a foto se uma nova foi enviada
                        $sql    = "UPDATE autores SET nome=?, genero=?, pais=?";
                        $tipos  = "sss";
                        $params = [$nome, $genero, $pais];
                        if ($imagem) {
                            $sql .= ", imagem=?";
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
                        $ok = "Autor atualizado com sucesso!";
                    } else {
                        $stmt = $conn->prepare("INSERT INTO autores (nome, genero, pais, imagem) VALUES (?,?,?,?)");
                        $stmt->bind_param("ssss", $nome, $genero, $pais, $imagem);
                        $stmt->execute();
                        $stmt->close();
                        $ok = "Autor cadastrado com sucesso!";
                    }
                    redirecionar('cadastro_autor.php', $ok);
                } catch (mysqli_sql_exception $e) {
                    if ($imagem) remover_imagem($imagem); // não deixa foto órfã
                    $mensagem = "Erro: " . $e->getMessage();
                    $class    = "error";
                }
            }
        }
    }
}

// -----------------------------------------------
// READ — listagem
// -----------------------------------------------
$autores = $conn->query("SELECT a.*,
        (SELECT COUNT(*) FROM livros l WHERE l.autor_id = a.id) AS qtd_livros
    FROM autores a
    ORDER BY a.nome");

$editando      = !empty($autor['id']);
$titulo_pagina = $editando ? 'Editar autor' : 'Gerenciar autores';
include('cabecalho_admin.php');
?>

        <div class="page-header-bar">
            <h2><?php echo icone('autor'); ?> <?php echo $editando ? 'Editar Autor' : 'Gerenciar Autores'; ?></h2>
            <div class="header-actions">
                <a href="index.php" class="btn-back"><?php echo icone('voltar'); ?> Menu</a>
            </div>
        </div>

        <?php mostrar_mensagem($mensagem, $class); ?>

        <!-- enctype="multipart/form-data" é obrigatório para enviar arquivos -->
        <form method="post" action="" enctype="multipart/form-data">
            <?php echo csrf_campo(); ?>
            <input type="hidden" name="id" value="<?php echo h($autor['id']); ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="nome">Nome do autor</label>
                    <input type="text" id="nome" name="nome" maxlength="100"
                        value="<?php echo h($autor['nome']); ?>"
                        placeholder="Ex.: Machado de Assis" required>
                </div>
                <div class="form-group">
                    <label for="genero">Gênero literário</label>
                    <input type="text" id="genero" name="genero" maxlength="50"
                        value="<?php echo h($autor['genero']); ?>"
                        placeholder="Ex.: Romance" required>
                </div>
                <div class="form-group">
                    <label for="pais">País</label>
                    <input type="text" id="pais" name="pais" maxlength="50"
                        value="<?php echo h($autor['pais']); ?>"
                        placeholder="Ex.: Brasil" required>
                </div>
                <div class="form-group">
                    <label for="foto">Foto do autor</label>
                    <input type="file" id="foto" name="foto" accept="image/png,image/jpeg">
                    <small>JPG ou PNG, até 5 MB<?php echo $editando ? '. Deixe vazio para manter a foto atual' : ''; ?></small>

                    <?php if (!empty($autor['imagem'])): ?>
                        <div class="current-image">
                            <img src="<?php echo h($autor['imagem']); ?>" alt="Foto atual de <?php echo h($autor['nome']); ?>">
                            <small>Foto atual</small>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-primary">
                        <?php echo icone('salvar'); ?> <?php echo $editando ? 'Atualizar autor' : 'Salvar autor'; ?>
                    </button>
                    <?php if ($editando): ?>
                        <a href="cadastro_autor.php" class="btn-back">Cancelar</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <h3>Autores cadastrados</h3>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th class="col-foto">Foto</th>
                        <th>Nome</th>
                        <th>Gênero</th>
                        <th>País</th>
                        <th>Livros</th>
                        <th class="col-acoes">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($autores->num_rows > 0): ?>
                        <?php while ($row = $autores->fetch_assoc()): ?>
                            <tr>
                                <td class="col-foto">
                                    <?php if (!empty($row['imagem'])): ?>
                                        <img src="<?php echo h($row['imagem']); ?>" alt="<?php echo h($row['nome']); ?>"
                                            class="table-thumbnail" loading="lazy">
                                    <?php else: ?>
                                        <div class="no-image">Sem foto</div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h($row['nome']); ?></td>
                                <td><?php echo h($row['genero']) ?: '-'; ?></td>
                                <td><?php echo h($row['pais']) ?: '-'; ?></td>
                                <td><?php echo (int)$row['qtd_livros']; ?></td>
                                <td class="col-acoes">
                                    <div class="action-buttons">
                                        <a href="?edit_id=<?php echo (int)$row['id']; ?>" class="btn-edit">
                                            <?php echo icone('editar'); ?> Editar
                                        </a>
                                        <?php echo botao_post(
                                            'excluir',
                                            ['id' => $row['id']],
                                            icone('excluir') . ' Excluir',
                                            'btn-delete',
                                            'Excluir ' . $row['nome'] . '?'
                                        ); ?>
                                        <a href="cadastro_livro.php?autor_id=<?php echo (int)$row['id']; ?>" class="btn-music">
                                            <?php echo icone('livro'); ?> Livros
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="empty-cell">Nenhum autor cadastrado. Use o formulário acima para adicionar o primeiro.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

<?php include('rodape_admin.php'); ?>
