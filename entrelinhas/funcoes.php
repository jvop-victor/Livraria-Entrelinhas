<?php
/*
 * =============================================
 * ARQUIVO: funcoes.php
 * FUNÇÃO: Funções usadas por várias páginas
 * =============================================
 *
 * Fica num lugar só para não repetir código: se precisar corrigir algo,
 * corrige uma vez e vale para o sistema inteiro.
 *
 * Inclua DEPOIS de valida_sessao.php (precisa da sessão ativa).
 */

// -----------------------------------------------
// LISTAS FIXAS
// -----------------------------------------------
const GENEROS = [
    'Romance', 'Fantasia', 'Ficção científica', 'Terror', 'Biografia',
    'Policial', 'Aventura', 'História', 'Infantojuvenil',
];

// Tamanho mínimo da senha ao criar uma conta
const SENHA_MINIMA = 6;

// true  = confere os dígitos verificadores do CPF (uso real)
// false = só exige 11 dígitos (útil para testar com 111.111.111-11)
const VALIDAR_CPF_REAL = true;

// -----------------------------------------------
// PERFIS E PERMISSÕES
// -----------------------------------------------
// Cada usuário tem um perfil (coluna usuarios.perfil). Cada permissão lista
// os perfis que podem usá-la. Para mudar quem pode o quê, edite esta tabela.
const PERFIS = [
    'admin'   => 'Administrador',
    'cliente' => 'Cliente',
];

const PERMISSOES = [
    'loja'           => ['cliente'], // ver a loja, o carrinho e os próprios pedidos
    'comprar'        => ['cliente'], // adicionar ao carrinho e finalizar a compra
    'livros_ver'     => ['admin'],   // lista de livros do estoque
    'livros_gravar'  => ['admin'],   // cadastrar, editar e excluir livros
    'autores_gravar' => ['admin'],   // cadastrar, editar e excluir autores
    'compras_ver'    => ['admin'],   // lista de compras de todos os clientes
];


// -----------------------------------------------
// FUNÇÕES DE PERMISSÃO
// -----------------------------------------------
function perfil_atual(): string
{
    return $_SESSION['perfil'] ?? 'cliente';
}

function perfil_pode(string $perfil, string $permissao): bool
{
    return in_array($perfil, PERMISSOES[$permissao] ?? [], true);
}

function pode(string $permissao): bool
{
    return perfil_pode(perfil_atual(), $permissao);
}

// Para onde cada perfil vai depois do login: o admin ao painel, o cliente à loja.
function pagina_inicial(): string
{
    return perfil_atual() === 'admin' ? 'index.php' : 'loja.php';
}

// Chamar no topo de TODA página protegida, logo depois dos includes.
//  1. Relê o usuário no banco a cada página: se ele foi apagado ou mudou de
//     perfil, a mudança vale na hora (não espera um novo login).
//  2. Se a página exige uma permissão e o perfil não a tem, volta ao início.
// A checagem é feita no servidor: esconder um botão não basta, porque alguém
// poderia enviar a requisição manualmente.
function exigir_permissao(mysqli $conn, ?string $permissao = null): void
{
    $id   = (int)($_SESSION['usuario_id'] ?? 0);
    $stmt = $conn->prepare("SELECT cpf, nome, perfil FROM usuarios WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$u) { // usuário não existe mais: encerra a sessão
        $_SESSION = array();
        session_destroy();
        header('Location: login.php');
        exit();
    }

    $_SESSION['cpf']     = $u['cpf'];
    $_SESSION['nome']    = $u['nome'];
    $_SESSION['perfil']  = $u['perfil'];

    if ($permissao !== null && !pode($permissao)) {
        redirecionar(pagina_inicial(), 'Seu perfil não tem acesso a essa página.', 'error');
    }
}


// -----------------------------------------------
// ESCAPE DE HTML (proteção contra XSS)
// -----------------------------------------------
function h($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}


// -----------------------------------------------
// CSRF: garante que o POST veio do nosso formulário
// -----------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_valido(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}


// -----------------------------------------------
// ÍCONES (SVG embutido, no mesmo traço dos HTMLs originais)
// -----------------------------------------------
function icone(string $nome): string
{
    static $icones = [
        'livro'     => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'autor'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'biblioteca'=> '<path d="m16 6 4 14"/><path d="M12 6v14"/><path d="M8 8v12"/><path d="M4 4v16"/>',
        'voltar'    => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'salvar'    => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>',
        'editar'    => '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/>',
        'excluir'   => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
        'buscar'    => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'mais'      => '<line x1="12" x2="12" y1="5" y2="19"/><line x1="5" x2="19" y1="12" y2="12"/>',
        'sair'      => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'carrinho'  => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
        'recibo'    => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
        'usuario'   => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'check'     => '<path d="M20 6 9 17l-5-5"/>',
        'x'         => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'externo'   => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($icones[$nome] ?? '') . '</svg>';
}


// -----------------------------------------------
// MENSAGENS
// -----------------------------------------------
// Depois de salvar com sucesso, a página redireciona (para que F5 não repita
// a operação) e a mensagem viaja pela sessão ("flash").
function redirecionar(string $url, ?string $mensagem = null, string $tipo = 'success'): void
{
    if ($mensagem !== null) {
        $_SESSION['flash'] = ['msg' => $mensagem, 'tipo' => $tipo];
    }
    header('Location: ' . $url);
    exit();
}

// Mostra a mensagem recebida; se não houver, mostra a que veio do redirecionamento.
function mostrar_mensagem(?string $mensagem = null, ?string $tipo = null): void
{
    if ($mensagem === null && !empty($_SESSION['flash'])) {
        $mensagem = $_SESSION['flash']['msg'];
        $tipo     = $_SESSION['flash']['tipo'];
    }
    unset($_SESSION['flash']);

    if ($mensagem === null) return;

    $ok = ($tipo === 'success');
    echo '<div class="message ' . ($ok ? 'success' : 'error') . '" role="' . ($ok ? 'status' : 'alert') . '">'
        . icone($ok ? 'check' : 'x') . '<span>' . h($mensagem) . '</span></div>';
}

// Endereço da página atual com os filtros (para voltar a ela depois de uma ação)
function url_atual(): string
{
    return basename($_SERVER['PHP_SELF'])
        . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
}


// -----------------------------------------------
// BOTÃO QUE ENVIA POST (excluir, remover do carrinho etc.)
// -----------------------------------------------
// Ações que alteram dados NUNCA devem ser links GET: um link pode ser
// pré-carregado pelo navegador ou disparado por outro site. Por isso cada
// botão é um mini-formulário POST com o token CSRF.
// $rotulo é HTML nosso (ícone + texto), por isso não passa pelo h().
function botao_post(string $acao, array $campos, string $rotulo, string $classe, ?string $confirma = null, string $titulo = ''): string
{
    $onsubmit = $confirma
        ? ' onsubmit="return confirm(' . h(json_encode($confirma, JSON_UNESCAPED_UNICODE)) . ')"'
        : '';

    $html  = '<form method="post" action="" class="inline-form"' . $onsubmit . '>';
    $html .= csrf_campo();
    $html .= '<input type="hidden" name="acao" value="' . h($acao) . '">';
    foreach ($campos as $nome => $valor) {
        $html .= '<input type="hidden" name="' . h($nome) . '" value="' . h($valor) . '">';
    }
    $html .= '<button type="submit" class="' . h($classe) . '"'
        . ($titulo ? ' title="' . h($titulo) . '" aria-label="' . h($titulo) . '"' : '')
        . '>' . $rotulo . '</button></form>';
    return $html;
}


// -----------------------------------------------
// IMAGENS (capas e fotos de autores)
// -----------------------------------------------
// Valida, redimensiona e salva em uploads/<subpasta>/ (capas ou autores).
// Retorna [caminho, erro]: se deu certo, erro é null; se falhou, caminho é null.
function salvar_imagem(array $arquivo, string $subpasta, int $lado_max = 600): array
{
    if (!in_array($subpasta, ['capas', 'autores'], true)) {
        return [null, 'Pasta de destino inválida.'];
    }
    if ($arquivo['error'] !== UPLOAD_ERR_OK) {
        return [null, 'Não foi possível enviar a imagem (erro ' . $arquivo['error'] . ').'];
    }
    if ($arquivo['size'] > 5000000) {
        return [null, 'Imagem muito grande. Máximo: 5 MB.'];
    }

    // O tipo é descoberto pelo CONTEÚDO do arquivo, não pelo nome
    // (o nome pode ser forjado: "virus.php.png").
    $info = @getimagesize($arquivo['tmp_name']);
    if (!$info) {
        return [null, 'O arquivo enviado não é uma imagem válida.'];
    }
    $tipos = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
    if (!isset($tipos[$info[2]])) {
        return [null, 'Apenas JPG e PNG são aceitos.'];
    }
    $ext     = $tipos[$info[2]];
    $nome    = bin2hex(random_bytes(8)) . '.' . $ext;
    $destino = __DIR__ . '/uploads/' . $subpasta . '/' . $nome;
    $url     = 'uploads/' . $subpasta . '/' . $nome;

    // Sem a extensão GD do PHP não dá para redimensionar: guarda o original.
    $funcao_gd = ($ext === 'png') ? 'imagecreatefrompng' : 'imagecreatefromjpeg';
    if (!function_exists($funcao_gd)) {
        return move_uploaded_file($arquivo['tmp_name'], $destino)
            ? [$url, null]
            : [null, 'Não foi possível gravar a imagem no servidor.'];
    }

    $origem = $ext === 'png' ? @imagecreatefrompng($arquivo['tmp_name']) : @imagecreatefromjpeg($arquivo['tmp_name']);
    if (!$origem) {
        return [null, 'Não foi possível ler a imagem. Tente outro arquivo.'];
    }

    [$w0, $h0] = $info;
    $escala = min(1, $lado_max / max($w0, $h0)); // só reduz, nunca amplia
    $nw     = max(1, (int)round($w0 * $escala));
    $nh     = max(1, (int)round($h0 * $escala));

    $nova = imagecreatetruecolor($nw, $nh);
    if ($ext === 'png') { // mantém a transparência do PNG
        imagealphablending($nova, false);
        imagesavealpha($nova, true);
    }
    imagecopyresampled($nova, $origem, 0, 0, 0, 0, $nw, $nh, $w0, $h0);

    $ok = ($ext === 'png') ? imagepng($nova, $destino) : imagejpeg($nova, $destino, 88);

    imagedestroy($origem);
    imagedestroy($nova);

    return $ok ? [$url, null] : [null, 'Não foi possível gravar a imagem no servidor.'];
}

// Apaga o arquivo físico. Só aceita caminhos no formato que nós mesmos geramos.
function remover_imagem(?string $caminho): void
{
    if (!$caminho || !preg_match('#^uploads/(capas|autores)/[a-f0-9]+\.(jpg|png)$#', $caminho)) return;
    $arquivo = __DIR__ . '/' . $caminho;
    if (is_file($arquivo)) {
        @unlink($arquivo);
    }
}

// Capa do livro para a vitrine: a foto enviada ou, se não houver, uma
// "capa" desenhada com o título (a cor da lombada varia de livro para livro).
function capa_html(array $livro): string
{
    if (!empty($livro['imagem_capa'])) {
        return '<img src="' . h($livro['imagem_capa']) . '" alt="Capa de ' . h($livro['titulo']) . '" loading="lazy">';
    }
    $cores = ['#4f7a5a', '#b9822c', '#8a2f2a', '#1f6f7a', '#6d4a7a', '#7a5a3a'];
    $cor   = $cores[((int)$livro['id']) % count($cores)];
    return '<div class="cover-placeholder" style="--spine:' . $cor . '"><span>' . h($livro['titulo']) . '</span></div>';
}


// -----------------------------------------------
// CPF (o CPF é o login do site)
// -----------------------------------------------
// Mesmas funções do Arboriza SP.
function cpf_digitos(string $cpf): string
{
    return preg_replace('/\D/', '', $cpf);
}

// 52998224725 -> 529.982.247-25 (formato guardado no banco: CHAR(14))
function cpf_formatar(string $digitos): string
{
    return substr($digitos, 0, 3) . '.' . substr($digitos, 3, 3) . '.'
        . substr($digitos, 6, 3) . '-' . substr($digitos, 9, 2);
}

function cpf_valido(string $cpf): bool
{
    $d = cpf_digitos($cpf);
    if (strlen($d) !== 11) return false;
    if (!VALIDAR_CPF_REAL) return true;
    if (preg_match('/^(\d)\1{10}$/', $d)) return false; // 111.111.111-11 etc.

    // Dois dígitos verificadores: pesos 10..2 para o 1º e 11..2 para o 2º
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) {
            $soma += (int)$d[$i] * (($t + 1) - $i);
        }
        $digito = ((10 * $soma) % 11) % 10;
        if ((int)$d[$t] !== $digito) return false;
    }
    return true;
}

// Máscara do CPF no navegador: vai formatando 000.000.000-00 enquanto digita.
// Vale para todo campo com o atributo data-cpf.
function script_mascara_cpf(): string
{
    return <<<'HTML'
<script>
    document.querySelectorAll('input[data-cpf]').forEach(function(campo) {
        campo.addEventListener('input', function(e) {
            var v = e.target.value.replace(/\D/g, '').slice(0, 11);
            v = v.replace(/(\d{3})(\d)/, '$1.$2')
                .replace(/(\d{3})(\d)/, '$1.$2')
                .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            e.target.value = v;
        });
    });
</script>
HTML;
}


// -----------------------------------------------
// DINHEIRO
// -----------------------------------------------
// 39.9 -> "R$ 39,90"
function dinheiro($valor): string
{
    return 'R$ ' . number_format((float)$valor, 2, ',', '.');
}

// Cálculos em centavos (inteiros) para nunca errar por arredondamento de decimais
function centavos($valor): int
{
    return (int)round(((float)$valor) * 100);
}

function de_centavos(int $centavos): string
{
    return number_format($centavos / 100, 2, '.', '');
}

// Aceita "39,90" ou "39.90". Retorna "39.90" ou null se for inválido.
function preco_valido(string $texto): ?string
{
    $t = str_replace(',', '.', trim($texto));
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $t)) return null;
    return number_format((float)$t, 2, '.', '');
}

function data_hora_br(?string $data): string
{
    return $data ? date('d/m/Y H:i', strtotime($data)) : '-';
}


// -----------------------------------------------
// CARRINHO (guardado na sessão: livro_id => quantidade)
// -----------------------------------------------
function carrinho(): array
{
    return (isset($_SESSION['carrinho']) && is_array($_SESSION['carrinho'])) ? $_SESSION['carrinho'] : [];
}

function carrinho_qtd(): int
{
    return (int)array_sum(carrinho());
}

// Adiciona respeitando o estoque. Retorna [deu_certo, mensagem].
function carrinho_adicionar(mysqli $conn, int $livro_id, int $quantidade): array
{
    $quantidade = max(1, $quantidade);

    $stmt = $conn->prepare("SELECT titulo, estoque FROM livros WHERE id = ?");
    $stmt->bind_param("i", $livro_id);
    $stmt->execute();
    $livro = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$livro) {
        return [false, 'Livro não encontrado.'];
    }
    $estoque = (int)$livro['estoque'];
    if ($estoque < 1) {
        return [false, '"' . $livro['titulo'] . '" está esgotado.'];
    }

    $carrinho = carrinho();
    $atual    = (int)($carrinho[$livro_id] ?? 0);
    $novo     = min($atual + $quantidade, $estoque);

    if ($novo === $atual) {
        return [false, 'Você já tem no carrinho todas as unidades disponíveis de "' . $livro['titulo'] . '".'];
    }

    $carrinho[$livro_id] = $novo;
    $_SESSION['carrinho'] = $carrinho;

    if ($atual + $quantidade > $estoque) {
        return [true, 'Adicionamos só as unidades em estoque (' . $estoque . ') de "' . $livro['titulo'] . '".'];
    }
    return [true, '"' . $livro['titulo'] . '" foi adicionado ao carrinho.'];
}
