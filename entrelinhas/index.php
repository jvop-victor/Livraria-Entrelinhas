<?php
/*
 * =============================================
 * ARQUIVO: index.php
 * FUNÇÃO: Menu principal do ADMINISTRADOR
 * =============================================
 *
 * Primeira página do admin após o login. Mostra um resumo da loja e os
 * módulos de gestão. Clientes não usam esta página: são levados à loja.
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'compras_ver'); // somente administrador

// Resumo da loja
$resumo = $conn->query("SELECT
        (SELECT COUNT(*)                       FROM livros)                                  AS livros,
        (SELECT COALESCE(SUM(estoque), 0)      FROM livros)                                  AS unidades,
        (SELECT COUNT(*)                       FROM usuarios WHERE perfil = 'cliente')       AS clientes,
        (SELECT COUNT(*)                       FROM pedidos)                                 AS compras,
        (SELECT COALESCE(SUM(total), 0)        FROM pedidos)                                 AS faturamento,
        (SELECT COUNT(*)                       FROM livros WHERE estoque <= 3)               AS estoque_baixo
    ")->fetch_assoc();

$titulo_pagina = 'Menu principal';
include('cabecalho_admin.php');
?>

        <div class="page-header">
            <h1>Entrelinhas Livraria</h1>
            <p>Olá, <strong><?php echo h($_SESSION['nome']); ?></strong>! O que deseja fazer?</p>
        </div>

        <?php mostrar_mensagem(); ?>

        <div class="stats">
            <div class="stat">
                <span class="stat-number"><?php echo (int)$resumo['livros']; ?></span>
                <span class="stat-label">livros no catálogo</span>
            </div>
            <div class="stat">
                <span class="stat-number"><?php echo (int)$resumo['unidades']; ?></span>
                <span class="stat-label">unidades em estoque</span>
            </div>
            <div class="stat">
                <span class="stat-number"><?php echo (int)$resumo['compras']; ?></span>
                <span class="stat-label">compras realizadas</span>
            </div>
            <div class="stat">
                <span class="stat-number"><?php echo h(dinheiro($resumo['faturamento'])); ?></span>
                <span class="stat-label">em vendas</span>
            </div>
        </div>

        <?php if ((int)$resumo['estoque_baixo'] > 0): ?>
            <p class="stock-alert">
                <?php echo (int)$resumo['estoque_baixo']; ?> livro(s) esgotado(s) ou com estoque baixo.
                <a href="listagem_livros.php?estoque=baixo">Ver quais</a>
            </p>
        <?php endif; ?>

        <div class="menu-grid">

            <div class="menu-card">
                <a href="cadastro_autor.php">
                    <div class="menu-card-icon"><?php echo icone('autor'); ?></div>
                    <div class="menu-card-title">Gerenciar Autores</div>
                    <div class="menu-card-desc">Cadastre e edite autores</div>
                </a>
            </div>

            <div class="menu-card">
                <a href="cadastro_livro.php">
                    <div class="menu-card-icon"><?php echo icone('livro'); ?></div>
                    <div class="menu-card-title">Cadastrar Livros</div>
                    <div class="menu-card-desc">Adicione livros, preços e estoque</div>
                </a>
            </div>

            <div class="menu-card">
                <a href="listagem_livros.php">
                    <div class="menu-card-icon"><?php echo icone('biblioteca'); ?></div>
                    <div class="menu-card-title">Biblioteca de Livros</div>
                    <div class="menu-card-desc">Visualize e filtre todos os livros</div>
                </a>
            </div>

            <div class="menu-card">
                <a href="compras.php">
                    <div class="menu-card-icon"><?php echo icone('recibo'); ?></div>
                    <div class="menu-card-title">Lista de Compras</div>
                    <div class="menu-card-desc">Acompanhe as compras dos clientes</div>
                </a>
            </div>

        </div>

<?php include('rodape_admin.php'); ?>
