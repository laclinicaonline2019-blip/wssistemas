-- Conciliação: última comparação de cada pedido com a cobrança no Asaas
CREATE TABLE IF NOT EXISTS reconciliations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(100) NOT NULL UNIQUE,
  order_id INT UNSIGNED NULL,
  payment_id VARCHAR(120) NULL,
  data DATE NOT NULL,
  situacao VARCHAR(12) NOT NULL,
  detalhe VARCHAR(255) NOT NULL,
  acao VARCHAR(12) NULL,
  status_asaas VARCHAR(40) NULL,
  forma VARCHAR(20) NULL,
  valor DECIMAL(10,2) NOT NULL DEFAULT 0,
  repasse DECIMAL(10,2) NOT NULL DEFAULT 0,
  tarifa DECIMAL(10,2) NOT NULL DEFAULT 0,
  liquido DECIMAL(10,2) NOT NULL DEFAULT 0,
  visto_em DATETIME NULL,
  conferido_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_recon_data ON reconciliations (data, situacao);
