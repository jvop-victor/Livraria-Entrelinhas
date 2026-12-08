<?php
/*
 * =============================================
 * FUNÇÃO: <head> comum a todas as páginas (título, ícone do site e CSS)
 * =============================================
 */
$titulo_pagina = $titulo_pagina ?? 'Entrelinhas Livraria';
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1a100a">
    <title><?php echo h($titulo_pagina); ?> — Entrelinhas Livraria</title>
    <link rel="icon" type="image/png" href="img/icone.png">
    <link rel="shortcut icon" href="favicon.ico">
    <link rel="apple-touch-icon" href="img/icone-apple.png">
    <link rel="stylesheet" href="styles.css">
</head>
