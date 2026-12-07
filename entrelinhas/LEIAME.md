# Entrelinhas Livraria - sistema em PHP

Loja de livros com duas áreas: **cliente** (vitrine, carrinho e pedidos) e **administrador** (autores, livros e lista de compras).

## Instalação (XAMPP, MySQL na porta 3307, sem senha)
1. Copie esta pasta para `C:\xampp\htdocs\entrelinhas`.
2. Crie o banco completo (apaga e recria o `sistema_livros`):

       cd C:\xampp\htdocs\entrelinhas
       C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 -P 3307 --default-character-set=utf8mb4 < banco\sistema_livros_completo.sql

3. Confira a conexão em `conexao.php` e abra `http://localhost/entrelinhas/teste_conexao.php`.
4. Entre em `http://localhost/entrelinhas/login.php`.

## Usuários de teste (senha 123 para todos)
O **CPF é o login**. Pode ser digitado com ou sem pontos e traço.

| CPF | Nome | Perfil | Vai para | Pode |
|---|---|---|---|---|
| 529.982.247-25 | Administrador | Administrador | index.php (painel) | Cadastrar autores e livros (preço, estoque, capa), ver a biblioteca e a lista de compras |
| 111.444.777-35 | Cliente Teste | Cliente | loja.php (vitrine) | Ver os livros, montar o carrinho, comprar e ver os próprios pedidos |
| 390.533.447-05 | Maria Souza   | Cliente | loja.php (vitrine) | O mesmo que o cliente |

Esses CPFs são válidos só pela conta dos dígitos verificadores (foram gerados para teste).
Para testar com CPFs falsos (ex.: 111.111.111-11), mude `VALIDAR_CPF_REAL` para `false` em `funcoes.php`.

Novos clientes se cadastram em `registro.php` (o CPF é conferido pelos dígitos verificadores e cada CPF tem uma só conta). Contas de administrador só são criadas direto no banco.
As permissões ficam na constante `PERMISSOES` de `funcoes.php`.

## Como a compra funciona
O carrinho fica na sessão. Em **Finalizar compra**, numa única transação: trava os livros, confere o estoque, grava o pedido (`pedidos`) e os itens (`itens_pedido`) com o preço do momento e desconta o estoque. Se algo falhar, nada é gravado.
Não há pagamento real.

## Arquivos
| Arquivo | Função |
|---|---|
| login.php / registro.php / logout.php / valida_sessao.php | Autenticação |
| funcoes.php | Perfis e permissões, CSRF, imagens, ícones, dinheiro e carrinho |
| head.php, cabecalho_admin.php, cabecalho_loja.php, rodape_*.php | Topo e rodapé de cada área (inclui o ícone da aba) |
| loja.php, livro.php, carrinho.php, meus_pedidos.php | Área do cliente |
| index.php, cadastro_autor.php, cadastro_livro.php, listagem_livros.php, compras.php | Área do administrador |
| styles.css | Estilos (o CSS original do site + a loja, no fim do arquivo) |
| img/ | Logos, fotos de fundo e ícone do site |
| uploads/ | Capas e fotos de autores enviadas pelo painel |
| banco/ | Script SQL do banco |

## Ícone da aba do navegador (favicon)
Gerado a partir do `icone.png` (cauda de baleia sobre o livro): `img/icone.png`, `img/icone-apple.png` e `favicon.ico`.
