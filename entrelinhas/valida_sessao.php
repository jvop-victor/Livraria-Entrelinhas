<?php
/*
 * =============================================
 * FUNÇÃO: Proteger páginas de usuários não logados
 * =============================================
 */

session_start();

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit(); // obrigatório: sem ele o PHP continuaria executando a página
}
