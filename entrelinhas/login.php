<?php
/*
 * =============================================
 * ARQUIVO: login.php
 * FUNÇÃO: Autenticar o usuário (admin ou cliente) pelo CPF
 * =============================================
 *
 * O CPF é o login. Pode ser digitado com ou sem pontos e traço:
 * guardamos só os números e comparamos com o formato salvo no banco
 * (000.000.000-00).
 *
 * Fluxo:
 * 1. Já logado -> vai para a página inicial do seu perfil
 * 2. Enviou o formulário (POST) -> valida CPF e senha
 * 3. Login ok -> salva a sessão e vai para a página inicial do perfil
 *      admin   -> index.php (painel)
 *      cliente -> loja.php  (vitrine)
 * 4. Login falhou -> mostra mensagem de erro
 */

session_start();

// Mesmo que o banco esteja fora do ar, a tela de login deve aparecer
// (com o formulário) e avisar o problema, em vez de ficar em branco.
define('PERMITE_SEM_BANCO', true);
include('conexao.php');
include('funcoes.php');

if (isset($_SESSION['usuario_id'])) {
    header('Location: ' . pagina_inicial());
    exit();
}

$mensagem     = '';
$cpf_digitado = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $cpf_digitado = trim($_POST['cpf'] ?? '');
    $digitos      = cpf_digitos($cpf_digitado);
    $senha        = $_POST['senha'] ?? '';

    if ($conn === null) {
        $mensagem = "Não foi possível conectar ao banco de dados. Confira o conexao.php (porta, usuário e senha) e se o MySQL está ligado.";
    } elseif ($digitos === '' || $senha === '') {
        $mensagem = "Preencha o CPF e a senha.";
    } elseif (strlen($digitos) !== 11) {
        $mensagem = "Informe o CPF com 11 números.";
    } else {
        $cpf = cpf_formatar($digitos); // 52998224725 -> 529.982.247-25

        // Prepared statement: o '?' é preenchido com segurança (evita SQL Injection)
        $stmt = $conn->prepare("SELECT id, cpf, nome, senha, perfil FROM usuarios WHERE cpf = ?");
        $stmt->bind_param("s", $cpf);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // Mesma mensagem para "CPF não cadastrado" e "senha errada":
        // assim ninguém descobre quais CPFs têm conta.
        if ($user && password_verify($senha, $user['senha'])) {
            session_regenerate_id(true); // novo ID de sessão após o login
            $_SESSION['usuario_id'] = $user['id'];
            $_SESSION['cpf']        = $user['cpf'];
            $_SESSION['nome']       = $user['nome'];
            $_SESSION['perfil']     = $user['perfil']; // admin ou cliente
            header('Location: ' . pagina_inicial());
            exit();
        }

        $mensagem = "CPF ou senha incorretos.";
    }
}

$titulo_pagina = 'Entrar';
include('head.php');
?>

<body>
    <div class="login-page">
        <div class="login-card">

            <div class="login-header">
                <h1>Acesse sua conta</h1>
                <p>Entre com o seu CPF e a sua senha</p>
            </div>

            <?php if ($conn === null && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
                <div class="message error" role="alert">
                    <?php echo icone('x'); ?><span>Banco de dados indisponível: <?php echo h($erro_conexao); ?></span>
                </div>
            <?php endif; ?>

            <?php mostrar_mensagem($mensagem !== '' ? $mensagem : null, $mensagem !== '' ? 'error' : null); ?>

            <?php if (isset($_GET['logout']) && $_GET['logout'] === 'success'): ?>
                <div class="message success" role="status">
                    <?php echo icone('check'); ?><span>Você saiu da sua conta.</span>
                </div>
            <?php endif; ?>

            <form method="post" action="">
                <div class="form-group">
                    <label for="cpf">CPF</label>
                    <input type="text" id="cpf" name="cpf" data-cpf
                        inputmode="numeric" maxlength="14"
                        value="<?php echo h($cpf_digitado); ?>"
                        required autofocus autocomplete="username"
                        placeholder="000.000.000-00">
                </div>

                <div class="form-group">
                    <label for="senha">Senha</label>
                    <input type="password" id="senha" name="senha"
                        required autocomplete="current-password"
                        placeholder="Sua senha">
                </div>

                <button type="submit" class="btn-primary"><?php echo icone('sair'); ?> Entrar</button>
            </form>

            <p class="login-alt">Ainda não tem conta? <a href="registro.php">Cadastre-se</a></p>

            <!-- Dica só para desenvolvimento: remova antes de publicar o site -->
            <div class="login-hint">
                <strong>CPFs de teste (senha 123):</strong><br>
                <code>529.982.247-25</code> administrador<br>
                <code>111.444.777-35</code> cliente &nbsp; <code>390.533.447-05</code> cliente
            </div>

        </div>
    </div>

    <?php echo script_mascara_cpf(); ?>
</body>

</html>
