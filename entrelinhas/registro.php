<?php
/*
 * =============================================
 * ARQUIVO: registro.php
 * FUNÇÃO: Cadastro de novos clientes (perfil "cliente"), identificados pelo CPF
 * =============================================
 *
 * Qualquer pessoa pode criar uma conta de CLIENTE. O CPF é conferido pelos
 * dígitos verificadores (cpf_valido) e é único: cada CPF tem uma só conta.
 * Contas de administrador só são criadas direto no banco (veja
 * banco/sistema_livros_completo.sql), para que ninguém se torne admin pelo site.
 */

session_start();

define('PERMITE_SEM_BANCO', true);
include('conexao.php');
include('funcoes.php');

if (isset($_SESSION['usuario_id'])) {
    header('Location: ' . pagina_inicial());
    exit();
}

$mensagem = '';
$nome = $cpf_digitado = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $nome         = trim($_POST['nome'] ?? '');
    $cpf_digitado = trim($_POST['cpf'] ?? '');
    $senha        = $_POST['senha'] ?? '';
    $confirmar    = $_POST['confirmar'] ?? '';

    if ($conn === null) {
        $mensagem = "Não foi possível conectar ao banco de dados.";
    } elseif (!csrf_valido()) {
        $mensagem = "A página expirou. Tente novamente.";
    } elseif ($nome === '' || mb_strlen($nome) > 100) {
        $mensagem = "Informe seu nome (até 100 caracteres).";
    } elseif (!cpf_valido($cpf_digitado)) {
        $mensagem = "CPF inválido. Confira os números digitados.";
    } elseif (strlen($senha) < SENHA_MINIMA) {
        $mensagem = "A senha deve ter pelo menos " . SENHA_MINIMA . " caracteres.";
    } elseif (strlen($senha) > 72) {
        $mensagem = "A senha pode ter no máximo 72 caracteres.";
    } elseif ($senha !== $confirmar) {
        $mensagem = "As senhas não conferem.";
    } else {
        $cpf = cpf_formatar(cpf_digitos($cpf_digitado)); // sempre salvo como 000.000.000-00
        try {
            $hash = password_hash($senha, PASSWORD_BCRYPT); // nunca guardamos a senha pura
            $stmt = $conn->prepare("INSERT INTO usuarios (cpf, nome, senha, perfil) VALUES (?, ?, ?, 'cliente')");
            $stmt->bind_param("sss", $cpf, $nome, $hash);
            $stmt->execute();
            $stmt->close();
            redirecionar('login.php', 'Conta criada! Entre com o seu CPF e a sua senha.');
        } catch (mysqli_sql_exception $e) {
            $mensagem = ($e->getCode() == 1062)
                ? "Já existe uma conta com o CPF $cpf. Tente entrar."
                : "Não foi possível criar a conta. Tente novamente.";
        }
    }
}

$titulo_pagina = 'Criar conta';
include('head.php');
?>

<body>
    <div class="login-page">
        <div class="login-card">

            <div class="login-header">
                <h1>Crie sua conta</h1>
                <p>Cadastre-se para comprar livros</p>
            </div>

            <?php mostrar_mensagem($mensagem !== '' ? $mensagem : null, $mensagem !== '' ? 'error' : null); ?>

            <form method="post" action="" autocomplete="off">
                <?php echo csrf_campo(); ?>

                <div class="form-group">
                    <label for="nome">Nome completo</label>
                    <input type="text" id="nome" name="nome" maxlength="100"
                        value="<?php echo h($nome); ?>" required autofocus
                        placeholder="Ex.: Maria Souza">
                </div>

                <div class="form-group">
                    <label for="cpf">CPF</label>
                    <input type="text" id="cpf" name="cpf" data-cpf
                        inputmode="numeric" maxlength="14"
                        value="<?php echo h($cpf_digitado); ?>" required
                        autocomplete="username" placeholder="000.000.000-00">
                    <small>Você vai usar o CPF para entrar. Ele não pode ser alterado depois.</small>
                </div>

                <div class="form-group">
                    <label for="senha">Senha</label>
                    <input type="password" id="senha" name="senha" maxlength="72" required
                        autocomplete="new-password"
                        placeholder="Mínimo de <?php echo SENHA_MINIMA; ?> caracteres">
                </div>

                <div class="form-group">
                    <label for="confirmar">Confirmar senha</label>
                    <input type="password" id="confirmar" name="confirmar" maxlength="72" required
                        autocomplete="new-password" placeholder="Repita a senha">
                </div>

                <button type="submit" class="btn-primary"><?php echo icone('usuario'); ?> Criar conta</button>
            </form>

            <p class="login-alt">Já tem conta? <a href="login.php">Entrar</a></p>

        </div>
    </div>

    <?php echo script_mascara_cpf(); ?>
</body>

</html>
