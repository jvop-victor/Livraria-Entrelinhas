<?php
/*
 * =============================================
 * ARQUIVO: cabecalho_admin.php
 * FUNÇÃO: Topo das telas do administrador (mesmo layout do site original)
 * =============================================
 * Antes de incluir, a página define $titulo_pagina. Fecha com rodape_admin.php.
 */
include('head.php');
?>

<body>
    <div class="container">

        <div class="topbar">
            <span class="user-chip">
                <?php echo icone('usuario'); ?>
                <?php echo h($_SESSION['nome'] ?? ''); ?>
                <span class="role-tag">Administrador</span>
            </span>
            <a href="logout.php" class="btn-back"><?php echo icone('sair'); ?> Sair</a>
        </div>
