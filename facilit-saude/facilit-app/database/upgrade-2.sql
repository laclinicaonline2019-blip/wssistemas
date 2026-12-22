-- Versão 2: clientes do WhatsApp, orçamentos, comissões a receber e premiação mensal.

CREATE TABLE IF NOT EXISTS contacts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(10) NOT NULL UNIQUE,
  nome VARCHAR(150) NOT NULL,
  telefone VARCHAR(20) NOT NULL,
  telefone_chave VARCHAR(12) NOT NULL UNIQUE,
  bairro VARCHAR(100) NULL,
  cidade VARCHAR(100) NULL,
  origem VARCHAR(20) NOT NULL DEFAULT 'manual',
  user_id INT UNSIGNED NULL,
  indicado_por INT UNSIGNED NULL,
  consentimento_em DATETIME NULL,
  observacao TEXT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_contacts_indicado ON contacts (indicado_por);
CREATE INDEX idx_contacts_user ON contacts (user_id);

CREATE TABLE IF NOT EXISTS referrals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(20) NOT NULL UNIQUE,
  grupo VARCHAR(40) NOT NULL,
  token_clinica VARCHAR(40) NOT NULL UNIQUE,
  contact_id INT UNSIGNED NOT NULL,
  clinic_id INT UNSIGNED NULL,
  category_id INT UNSIGNED NULL,
  servico VARCHAR(190) NOT NULL,
  detalhes TEXT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'novo',
  valor DECIMAL(10,2) NULL,
  valido_ate DATE NULL,
  resposta TEXT NULL,
  respondido_via VARCHAR(20) NULL,
  forma VARCHAR(10) NULL,
  order_id INT UNSIGNED NULL,
  valor_pago DECIMAL(10,2) NULL,
  commission_pct DECIMAL(5,2) NULL,
  commission_value DECIMAL(10,2) NULL,
  closing_id INT UNSIGNED NULL,
  motivo VARCHAR(255) NULL,
  sent_at DATETIME NULL,
  answered_at DATETIME NULL,
  accepted_at DATETIME NULL,
  done_at DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_ref_grupo ON referrals (grupo);
CREATE INDEX idx_ref_clinic ON referrals (clinic_id, status, done_at);
CREATE INDEX idx_ref_contact ON referrals (contact_id);
CREATE INDEX idx_ref_done ON referrals (status, done_at);
CREATE INDEX idx_ref_order ON referrals (order_id);
CREATE INDEX idx_ref_closing ON referrals (closing_id);

CREATE TABLE IF NOT EXISTS wa_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  wa_id VARCHAR(190) NULL UNIQUE,
  direcao VARCHAR(3) NOT NULL,
  contact_id INT UNSIGNED NULL,
  clinic_id INT UNSIGNED NULL,
  referral_id INT UNSIGNED NULL,
  texto TEXT NOT NULL,
  status VARCHAR(20) NULL,
  lida_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_wa_contact ON wa_messages (contact_id, id);
CREATE INDEX idx_wa_clinic ON wa_messages (clinic_id, id);

CREATE TABLE IF NOT EXISTS closings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  ciclo VARCHAR(12) NOT NULL,
  de DATE NOT NULL,
  ate DATE NOT NULL,
  qtd INT NOT NULL DEFAULT 0,
  total_vendas DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_comissao DECIMAL(10,2) NOT NULL DEFAULT 0,
  recebido DECIMAL(10,2) NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'aberto',
  vencimento DATE NOT NULL,
  quitado_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_closing_clinic ON closings (clinic_id, status, vencimento);

CREATE TABLE IF NOT EXISTS closing_payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  closing_id INT UNSIGNED NOT NULL,
  valor DECIMAL(10,2) NOT NULL,
  forma VARCHAR(20) NOT NULL,
  pago_em DATE NOT NULL,
  observacao VARCHAR(255) NULL,
  user_id INT UNSIGNED NULL,
  desfeita_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_cpay_closing ON closing_payments (closing_id);

CREATE TABLE IF NOT EXISTS payment_claims (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  contact_id INT UNSIGNED NOT NULL,
  referral_id INT UNSIGNED NOT NULL UNIQUE,
  valor DECIMAL(10,2) NOT NULL,
  via VARCHAR(20) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pendente',
  conferido_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_claim_status ON payment_claims (status);

CREATE TABLE IF NOT EXISTS raffle_coupons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  mes CHAR(7) NOT NULL,
  numero INT NOT NULL,
  contact_id INT UNSIGNED NOT NULL,
  referral_id INT UNSIGNED NOT NULL,
  origem VARCHAR(12) NOT NULL,
  cancelado_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE UNIQUE INDEX uq_raffle_num ON raffle_coupons (mes, numero);
CREATE INDEX idx_raffle_ref ON raffle_coupons (referral_id, origem);
CREATE INDEX idx_raffle_contact ON raffle_coupons (contact_id, mes);

CREATE TABLE IF NOT EXISTS prizes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  mes CHAR(7) NOT NULL,
  posicao INT NOT NULL,
  contact_id INT UNSIGNED NOT NULL,
  cupom INT NOT NULL,
  premio VARCHAR(190) NOT NULL,
  loteria VARCHAR(10) NOT NULL,
  participantes INT NOT NULL,
  autorizacao VARCHAR(60) NULL,
  entregue_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE UNIQUE INDEX uq_prize_mes ON prizes (mes, posicao);
