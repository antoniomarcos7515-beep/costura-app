-- Importe no phpMyAdmin (aba SQL) dentro do banco que você criou na hospedagem
CREATE TABLE IF NOT EXISTS config (
  chave VARCHAR(40) PRIMARY KEY,
  valor MEDIUMTEXT NOT NULL            -- JSON com nome, pix, cidade, logo, tema...
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS produtos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  preco DECIMAL(10,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pedidos (
  n INT PRIMARY KEY,                   -- número do pedido (#0001)
  cliente VARCHAR(150) NOT NULL,
  wa VARCHAR(30) NULL,
  desc_tipo CHAR(2) NOT NULL DEFAULT 'R$',
  desc_valor DECIMAL(10,2) NOT NULL DEFAULT 0,
  entrada DECIMAL(10,2) NOT NULL DEFAULT 0,
  pct INT NOT NULL DEFAULT 50,
  ent_paga TINYINT(1) NOT NULL DEFAULT 0,
  paid TINYINT(1) NOT NULL DEFAULT 0,
  prazo DATE NULL,
  obs TEXT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Novo',
  data DATE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pedido_itens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pedido_n INT NOT NULL,
  descricao VARCHAR(150) NOT NULL,
  qtd INT NOT NULL DEFAULT 1,
  preco DECIMAL(10,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (pedido_n) REFERENCES pedidos(n) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
