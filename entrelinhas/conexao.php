<?php
/*
 * =============================================
 * ARQUIVO: conexao.php
 * FUNÇÃO: Conectar o PHP ao banco de dados MySQL
 * =============================================
 *
 * Incluído em todas as páginas que acessam o banco.
 * Cria a variável $conn usada nas consultas SQL.
 */

// --- Configurações do banco de dados ---
// XAMPP deste projeto: porta 3307, usuário root, sem senha.
// Use 127.0.0.1 (e não "localhost") para o PHP respeitar a porta.
$servername = "127.0.0.1";
$username   = "root";
$password   = "Senai@118";
$dbname     = "sistema_livros";
$port       = 3306;

// --- Modo de erros do mysqli ---
// Qualquer erro de SQL vira uma exceção (mysqli_sql_exception) que
// capturamos com try/catch.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn         = null;
$erro_conexao = null;

try {
    $conn = new mysqli($servername, $username, $password, $dbname, $port);
    $conn->set_charset("utf8mb4"); // acentos e caracteres especiais
} catch (mysqli_sql_exception $e) {
    $conn         = null;
    $erro_conexao = $e->getMessage();
}

// Sem banco não há o que fazer na maioria das páginas, então paramos aqui.
// A tela de login define PERMITE_SEM_BANCO para ainda mostrar o formulário
// junto com o aviso de erro.
if ($conn === null && !defined('PERMITE_SEM_BANCO')) {
    // Em produção, nunca exiba detalhes técnicos para o usuário!
    die("Falha na conexão com o banco: " . htmlspecialchars($erro_conexao));
}

// --- Pastas de imagens enviadas (capas e fotos de autores) ---
foreach (['uploads/capas', 'uploads/autores'] as $pasta) {
    if (!file_exists(__DIR__ . '/' . $pasta)) {
        mkdir(__DIR__ . '/' . $pasta, 0775, true);
    }
}
