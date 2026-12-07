-- =====================================================================
-- ENTRELINHAS LIVRARIA — BANCO DE DADOS COMPLETO (sistema_livros)
-- =====================================================================
-- Este arquivo sozinho cria TUDO, na ordem certa:
--   1. Banco de dados (utf8mb4)
--   2. Tabelas: usuarios, autores, livros, pedidos, itens_pedido
--   3. Índices
--   4. Dados de exemplo: 3 usuários, 6 autores, 8 livros e 3 compras
--
-- ATENÇÃO: começa com DROP DATABASE. Apaga e recria o banco inteiro,
-- então todos os dados anteriores serão perdidos.
--
-- Como rodar (XAMPP na porta 3307, sem senha):
--   C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 -P 3307 --default-character-set=utf8mb4 < banco\sistema_livros_completo.sql
--
-- Conferir depois:
--   C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 -P 3307 -e "SHOW TABLES FROM sistema_livros;"
-- =====================================================================


-- =====================================================================
-- 1. BANCO DE DADOS
-- =====================================================================
DROP DATABASE IF EXISTS sistema_livros;

CREATE DATABASE sistema_livros
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_unicode_ci;

USE sistema_livros;


-- =====================================================================
-- 2. TABELAS
-- =====================================================================

-- 2.1 Usuários do site
--     O CPF é o login: cada CPF tem uma só conta. O site confere os dígitos
--     verificadores antes de cadastrar e guarda sempre no formato 000.000.000-00.
--     perfil define o que a pessoa pode fazer:
--       admin   = cadastra autores e livros e vê a lista de compras
--       cliente = vê a loja, monta o carrinho e compra livros
--     A senha é sempre um hash bcrypt (password_hash), nunca texto puro.
CREATE TABLE usuarios (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    cpf       CHAR(14)     NOT NULL UNIQUE,   -- identifica a pessoa e é o login (formato 000.000.000-00)
    nome      VARCHAR(100) NOT NULL,
    senha     VARCHAR(255) NOT NULL,
    perfil    ENUM('admin', 'cliente') NOT NULL DEFAULT 'cliente',
    criado_em DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 2.2 Autores (imagem guarda só o caminho, ex.: uploads/autores/ab12cd34.jpg)
CREATE TABLE autores (
    id     INT AUTO_INCREMENT PRIMARY KEY,
    nome   VARCHAR(100) NOT NULL,
    genero VARCHAR(50),
    pais   VARCHAR(50),
    imagem VARCHAR(255)
);

-- 2.3 Livros à venda
--     link_pdf   = link da prévia/amostra do livro
--     preco      = preço atual de venda (em reais)
--     estoque    = unidades disponíveis (a compra desconta daqui)
--     imagem_capa guarda só o caminho, ex.: uploads/capas/ab12cd34.jpg
CREATE TABLE livros (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    autor_id    INT          NOT NULL,
    titulo      VARCHAR(100) NOT NULL,
    editora     VARCHAR(100),
    genero      VARCHAR(50),
    link_pdf    VARCHAR(255),
    sinopse     TEXT,
    imagem_capa VARCHAR(255),
    preco       DECIMAL(10,2) NOT NULL DEFAULT 0.00 CHECK (preco >= 0),
    estoque     INT           NOT NULL DEFAULT 0    CHECK (estoque >= 0),
    FOREIGN KEY (autor_id) REFERENCES autores(id) ON DELETE RESTRICT
);

-- 2.4 Pedidos (uma linha por compra finalizada)
CREATE TABLE pedidos (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id  INT           NOT NULL,
    data_pedido DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total       DECIMAL(10,2) NOT NULL CHECK (total >= 0),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT
);

-- 2.5 Itens de cada pedido (os livros comprados)
--     preco_unitario guarda o preço NO MOMENTO da compra: se o livro mudar
--     de preço depois, o pedido antigo continua com o valor que foi pago.
CREATE TABLE itens_pedido (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id      INT           NOT NULL,
    livro_id       INT           NOT NULL,
    quantidade     INT           NOT NULL CHECK (quantidade > 0),
    preco_unitario DECIMAL(10,2) NOT NULL CHECK (preco_unitario >= 0),
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
    FOREIGN KEY (livro_id)  REFERENCES livros(id)  ON DELETE RESTRICT
);


-- =====================================================================
-- 3. ÍNDICES
-- =====================================================================
-- (as chaves estrangeiras já criam índices em autor_id, usuario_id,
--  pedido_id e livro_id)
CREATE INDEX idx_livros_genero  ON livros(genero);
CREATE INDEX idx_livros_titulo  ON livros(titulo);
CREATE INDEX idx_pedidos_data   ON pedidos(data_pedido);


-- =====================================================================
-- 4. DADOS DE EXEMPLO
-- =====================================================================

-- 4.1 Usuários. Login = CPF (CPFs de teste válidos, gerados só para demonstração).
--     Senha de todos: 123 — troque antes de publicar o site.
INSERT INTO usuarios (cpf, nome, senha, perfil) VALUES
('529.982.247-25', 'Administrador',  '$2y$12$Gjx1Uz0tz/J5L2AbkjA4q.3vmuhq5u34.1BL5305TU5/OlxsPmia6',
 'admin'),
('111.444.777-35', 'Cliente Teste',  '$2y$12$E6l3vHsqnzHEjCd8cD.EkuAOJNX2I4nZ62VT6IMsRYwHJdV9n50pm',
 'cliente'),
('390.533.447-05', 'Maria Souza',    '$2y$12$v638v.BdY2NbaOUeRNjPse8vicpnwojcEz5B5jI0Gv6yPEwPFH8a2',
 'cliente');

-- 4.2 Autores
INSERT INTO autores (nome, genero, pais) VALUES
('Machado de Assis',  'Romance',           'Brasil'),
('J.R.R. Tolkien',    'Fantasia',          'Reino Unido'),
('George Orwell',     'Ficção científica', 'Reino Unido'),
('Isaac Asimov',      'Ficção científica', 'Estados Unidos'),
('Stephen King',      'Terror',            'Estados Unidos'),
('Walter Isaacson',   'Biografia',         'Estados Unidos');

-- 4.3 Livros (preços e estoques fictícios, só para demonstração)
INSERT INTO livros (autor_id, titulo, editora, genero, link_pdf, sinopse, preco, estoque) VALUES
(1, 'Dom Casmurro', 'Companhia das Letras', 'Romance',
 'https://books.google.com.br/books?q=Dom+Casmurro',
 'Bento Santiago, já maduro, revive a juventude e o amor por Capitu enquanto tenta decidir se foi traído. Um clássico sobre ciúme, memória e dúvida.',
 39.90, 25),
(1, 'Memórias Póstumas de Brás Cubas', 'Principis', 'Romance',
 'https://books.google.com.br/books?q=Memorias+Postumas+de+Bras+Cubas',
 'O defunto-autor Brás Cubas conta a própria vida com ironia e humor ácido, de além-túmulo, e desmonta as vaidades da sociedade do século XIX.',
 29.90, 18),
(2, 'O Hobbit', 'HarperCollins', 'Fantasia',
 'https://books.google.com.br/books?q=O+Hobbit+Tolkien',
 'O pacato Bilbo Bolseiro é convocado pelo mago Gandalf e por treze anões para uma jornada até a Montanha Solitária, onde um dragão guarda um tesouro.',
 54.90, 12),
(2, 'O Senhor dos Anéis: A Sociedade do Anel', 'HarperCollins', 'Fantasia',
 NULL,
 'Frodo herda um anel perigoso e parte com um grupo de companheiros numa missão para destruí-lo antes que o Senhor do Escuro o reconquiste.',
 79.90, 8),
(3, '1984', 'Companhia das Letras', 'Ficção científica',
 'https://books.google.com.br/books?q=1984+George+Orwell',
 'Num Estado totalitário vigiado pelo Grande Irmão, Winston Smith começa a questionar o regime e arrisca tudo por liberdade e verdade.',
 44.90, 15),
(4, 'Fundação', 'Aleph', 'Ficção científica',
 NULL,
 'Um matemático prevê a queda do Império Galáctico e cria a Fundação para encurtar de trinta mil para mil anos a era de barbárie que virá.',
 59.90, 6),
(5, 'O Iluminado', 'Suma', 'Terror',
 NULL,
 'Jack Torrance aceita cuidar de um hotel isolado durante o inverno, e a presença sinistra do lugar passa a ameaçar a sua família.',
 59.90, 3),
(6, 'Steve Jobs', 'Companhia das Letras', 'Biografia',
 NULL,
 'A biografia do cofundador da Apple, baseada em entrevistas com ele, familiares, amigos e rivais, mostra a criatividade e o temperamento do inventor.',
 69.90, 0);

-- 4.4 Três compras de exemplo (para a lista de compras do admin não ficar vazia)
INSERT INTO pedidos (usuario_id, data_pedido, total) VALUES
(2, '2026-11-20 14:32:10', 134.70),
(3, '2026-11-24 09:15:42',  44.90),
(2, '2026-11-27 19:48:05',  89.80);

INSERT INTO itens_pedido (pedido_id, livro_id, quantidade, preco_unitario) VALUES
(1, 1, 2, 39.90),
(1, 3, 1, 54.90),
(2, 5, 1, 44.90),
(3, 6, 1, 59.90),
(3, 2, 1, 29.90);

-- As compras de exemplo já saíram do estoque:
UPDATE livros SET estoque = estoque - 2 WHERE id = 1;
UPDATE livros SET estoque = estoque - 1 WHERE id IN (2, 3, 5, 6);
