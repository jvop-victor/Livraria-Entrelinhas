<?php
/*
 * =============================================
 * ARQUIVO: compras.php
 * FUNÇÃO: Lista de compras de todos os clientes — somente administrador
 * =============================================
 *
 * Mostra cada pedido com o cliente, os livros comprados e o total.
 * Filtros (opcionais, combináveis): busca (cliente, CPF, livro ou nº do pedido)
 * e período (data inicial e final). Os totais do topo acompanham o filtro.
 *
 * Só leitura: aqui nada é alterado.
 */
include('valida_sessao.php');
include('conexao.php');
include('funcoes.php');
exigir_permissao($conn, 'compras_ver'); // somente administrador

// Aceita só datas no formato AAAA-MM-DD que existam de verdade
function data_iso(string $texto): ?string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m)) return null;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $texto : null;
}

// -----------------------------------------------
// MONTAGEM DOS FILTROS DINÂMICOS
// -----------------------------------------------
$where  = "1=1";
$params = [];
$types  = "";

$f_busca = trim($_GET['busca'] ?? '');
$f_de    = data_iso($_GET['de']  ?? '');
$f_ate   = data_iso($_GET['ate'] ?? '');

if ($f_busca !== '' && preg_match('/^#?\d{1,3}$/', $f_busca)) {
    // Número curto ("12" ou "#12"): é o número do pedido. Se também procurássemos
    // no CPF, buscar "3" traria todo cliente cujo CPF tem um 3.
    $where   .= " AND p.id = ?";
    $params[] = intval(ltrim($f_busca, '#'));
    $types   .= "i";

} elseif ($f_busca !== '') {
    // Procura no nome e no CPF do cliente, no número do pedido e no título dos livros comprados
    $like    = "%" . $f_busca . "%";
    $digitos = preg_replace('/\D/', '', $f_busca); // permite buscar o CPF só com números

    $cond   = "u.nome LIKE ? OR u.cpf LIKE ?";
    $params = [$like, $like];
    $types  = "ss";
    if (strlen($digitos) >= 4) {
        $cond    .= " OR REPLACE(REPLACE(u.cpf, '.', ''), '-', '') LIKE ?";
        $params[] = "%" . $digitos . "%";
        $types   .= "s";
    }
    $cond .= " OR p.id = ?
               OR EXISTS (SELECT 1 FROM itens_pedido i
                          JOIN livros l ON l.id = i.livro_id
                          WHERE i.pedido_id = p.id AND l.titulo LIKE ?)";
    $params[] = intval(ltrim($f_busca, '#')); // permite buscar por "#12" ou "12"
    $params[] = $like;
    $types   .= "is";

    $where .= " AND ($cond)";
}
if ($f_de !== null) {
    $where   .= " AND p.data_pedido >= ?";
    $params[] = $f_de . " 00:00:00";
    $types   .= "s";
}
if ($f_ate !== null) {
    $where   .= " AND p.data_pedido <= ?";
    $params[] = $f_ate . " 23:59:59";
    $types   .= "s";
}

$tem_filtro = ($f_busca !== '' || $f_de !== null || $f_ate !== null);

// -----------------------------------------------
// CONSULTA: pedidos e, depois, os itens deles
// -----------------------------------------------
$sql = "SELECT p.id, p.data_pedido, p.total, u.nome AS cliente_nome, u.cpf AS cliente_cpf
        FROM pedidos p
        JOIN usuarios u ON u.id = p.usuario_id
        WHERE $where
        ORDER BY p.data_pedido DESC, p.id DESC";
$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$pedidos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$itens_por_pedido = [];
$unidades         = 0;
$faturamento_c    = 0; // em centavos
foreach ($pedidos as $p) {
    $faturamento_c += centavos($p['total']);
}

if ($pedidos) {
    $ids = implode(',', array_map(fn($p) => (int)$p['id'], $pedidos)); // só inteiros: seguro
    $res = $conn->query("SELECT i.pedido_id, i.quantidade, i.preco_unitario, l.titulo
                         FROM itens_pedido i
                         JOIN livros l ON l.id = i.livro_id
                         WHERE i.pedido_id IN ($ids)
                         ORDER BY i.id");
    while ($it = $res->fetch_assoc()) {
        $itens_por_pedido[$it['pedido_id']][] = $it;
        $unidades += (int)$it['quantidade'];
    }
}

$qtd_compras = count($pedidos);
$ticket      = $qtd_compras ? intdiv($faturamento_c, $qtd_compras) : 0;

$titulo_pagina = 'Lista de compras';
include('cabecalho_admin.php');
?>

        <div class="page-header-bar">
            <h2><?php echo icone('recibo'); ?> Lista de Compras</h2>
            <div class="header-actions">
                <a href="index.php" class="btn-back"><?php echo icone('voltar'); ?> Menu</a>
            </div>
        </div>

        <!-- Totais do que está na tela (acompanham o filtro) -->
        <div class="stats">
            <div class="stat">
                <span class="stat-number"><?php echo $qtd_compras; ?></span>
                <span class="stat-label">compra(s)</span>
            </div>
            <div class="stat">
                <span class="stat-number"><?php echo $unidades; ?></span>
                <span class="stat-label">livro(s) vendido(s)</span>
            </div>
            <div class="stat">
                <span class="stat-number"><?php echo h(dinheiro($faturamento_c / 100)); ?></span>
                <span class="stat-label">em vendas</span>
            </div>
            <div class="stat">
                <span class="stat-number"><?php echo h(dinheiro($ticket / 100)); ?></span>
                <span class="stat-label">valor médio por compra</span>
            </div>
        </div>

        <form method="get" class="filters">
            <div class="filter-group">
                <div class="filter-item">
                    <label for="busca">Busca geral</label>
                    <input type="text" id="busca" name="busca" value="<?php echo h($f_busca); ?>"
                        placeholder="Cliente, CPF, livro ou nº do pedido...">
                </div>
                <div class="filter-item">
                    <label for="de">De</label>
                    <input type="date" id="de" name="de" value="<?php echo h($f_de ?? ''); ?>">
                </div>
                <div class="filter-item">
                    <label for="ate">Até</label>
                    <input type="date" id="ate" name="ate" value="<?php echo h($f_ate ?? ''); ?>">
                </div>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn-primary"><?php echo icone('buscar'); ?> Filtrar</button>
                <?php if ($tem_filtro): ?>
                    <a href="compras.php" class="btn-back">Limpar</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Pedido</th>
                        <th>Data</th>
                        <th>Cliente</th>
                        <th>Livros comprados</th>
                        <th class="col-total">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($pedidos): ?>
                        <?php foreach ($pedidos as $p): ?>
                            <tr>
                                <td><strong>#<?php echo (int)$p['id']; ?></strong></td>
                                <td><?php echo h(data_hora_br($p['data_pedido'])); ?></td>
                                <td>
                                    <?php echo h($p['cliente_nome']); ?>
                                    <small>CPF <?php echo h($p['cliente_cpf']); ?></small>
                                </td>
                                <td>
                                    <ul class="item-list">
                                        <?php foreach ($itens_por_pedido[$p['id']] ?? [] as $it): ?>
                                            <li>
                                                <?php echo (int)$it['quantidade']; ?>x <?php echo h($it['titulo']); ?>
                                                <span class="text-muted">(<?php echo h(dinheiro($it['preco_unitario'])); ?> cada)</span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </td>
                                <td class="col-total"><strong><?php echo h(dinheiro($p['total'])); ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="empty-cell">
                                <?php echo $tem_filtro ? 'Nenhuma compra encontrada com esses filtros.' : 'Nenhuma compra realizada ainda.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

<?php include('rodape_admin.php'); ?>
