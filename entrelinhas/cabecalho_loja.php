<?php
/*
 * =============================================
 * ARQUIVO: cabecalho_loja.php
 * FUNÇÃO: Topo da LOJA (área do cliente): logo, busca, menu e carrinho
 * =============================================
 * Antes de incluir, a página define:
 *   $titulo_pagina -> texto da aba do navegador
 *   $pagina_ativa  -> loja | pedidos | carrinho
 * Fecha com rodape_loja.php.
 */
include('head.php');
$pagina_ativa = $pagina_ativa ?? '';
$qtd_carrinho = carrinho_qtd();
?>

<body class="loja">

    <header class="store-header">
        <div class="store-header-inner">

            <a href="loja.php" class="store-brand">
                <img src="img/logo-claro.png" alt="Entrelinhas Livraria">
            </a>

            <form method="get" action="loja.php" class="store-search" role="search">
                <input type="text" name="busca" aria-label="Buscar livros"
                    value="<?php echo $pagina_ativa === 'loja' ? h($_GET['busca'] ?? '') : ''; ?>"
                    placeholder="Buscar por título, autor ou editora...">
                <button type="submit" class="btn-primary" aria-label="Buscar"><?php echo icone('buscar'); ?></button>
            </form>

            <nav class="store-nav" aria-label="Menu da loja">
                <a href="loja.php" <?php echo $pagina_ativa === 'loja' ? 'aria-current="page"' : ''; ?>>
                    <?php echo icone('livro'); ?> Livros
                </a>
                <a href="meus_pedidos.php" <?php echo $pagina_ativa === 'pedidos' ? 'aria-current="page"' : ''; ?>>
                    <?php echo icone('recibo'); ?> Meus pedidos
                </a>
                <a href="carrinho.php" class="cart-link" <?php echo $pagina_ativa === 'carrinho' ? 'aria-current="page"' : ''; ?>>
                    <?php echo icone('carrinho'); ?> Carrinho
                    <?php if ($qtd_carrinho > 0): ?>
                        <span class="cart-count" aria-label="<?php echo $qtd_carrinho; ?> itens"><?php echo $qtd_carrinho; ?></span>
                    <?php endif; ?>
                </a>
            </nav>

            <div class="store-user">
                <span class="user-chip">
                    <?php echo icone('usuario'); ?>
                    <?php echo h($_SESSION['nome'] ?? ''); ?>
                </span>
                <a href="logout.php" class="btn-back"><?php echo icone('sair'); ?> Sair</a>
            </div>

        </div>
    </header>

    <main class="store-main">
