<?php
/*
 * =============================================
 * FUNÇÃO: Encerrar a sessão do usuário
 * =============================================
 */

session_start();

$_SESSION = array();

if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 42000, '/');
}

session_destroy();

header('Location: login.php?logout=success');
exit();
