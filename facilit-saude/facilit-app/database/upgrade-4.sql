-- Campanhas promocionais (carrossel). O dia de criação conta para o limite, mesmo que a campanha seja removida.
CREATE TABLE IF NOT EXISTS campaigns (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  origem VARCHAR(10) NOT NULL DEFAULT 'clinica',
  dia DATE NOT NULL,
  titulo VARCHAR(120) NOT NULL,
  imagem VARCHAR(190) NULL,
  descricao TEXT NULL,
  condicoes TEXT NULL,
  inicio DATETIME NOT NULL,
  fim DATETIME NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pendente',
  motivo VARCHAR(255) NULL,
  ordem INT NOT NULL DEFAULT 0,
  destaque TINYINT NOT NULL DEFAULT 0,
  patrocinada_ate DATE NULL,
  versao INT NOT NULL DEFAULT 1,
  publicada_em DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_camp_vitrine ON campaigns (status, inicio, fim);
CREATE INDEX idx_camp_dia ON campaigns (clinic_id, dia);

CREATE TABLE IF NOT EXISTS campaign_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  offer_id INT UNSIGNED NOT NULL,
  preco_regular DECIMAL(10,2) NOT NULL,
  preco_promo DECIMAL(10,2) NOT NULL,
  quantidade INT NULL,
  reservados INT NOT NULL DEFAULT 0,
  ativo TINYINT NOT NULL DEFAULT 1,
  UNIQUE (campaign_id, offer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS campaign_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  versao INT NOT NULL,
  user_id INT UNSIGNED NULL,
  acao VARCHAR(40) NOT NULL,
  dados MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_camphist ON campaign_history (campaign_id, id);

CREATE TABLE IF NOT EXISTS campaign_stats (
  campaign_id INT UNSIGNED NOT NULL,
  dia DATE NOT NULL,
  views INT NOT NULL DEFAULT 0,
  cliques INT NOT NULL DEFAULT 0,
  PRIMARY KEY (campaign_id, dia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Um voucher por procedimento ou pacote comprado, criado só depois do pagamento confirmado
CREATE TABLE IF NOT EXISTS vouchers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(10) NOT NULL UNIQUE,
  order_id INT UNSIGNED NOT NULL,
  order_item_id INT UNSIGNED NOT NULL,
  unidade INT NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  clinic_id INT UNSIGNED NOT NULL,
  titulo VARCHAR(190) NOT NULL,
  sessoes INT NOT NULL DEFAULT 1,
  usadas INT NOT NULL DEFAULT 0,
  valor DECIMAL(10,2) NOT NULL,
  valido_ate DATETIME NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'ativo',
  assinatura CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  usado_em DATETIME NULL,
  cancelado_em DATETIME NULL,
  UNIQUE (order_item_id, unidade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_vouchers_pedido ON vouchers (order_id);
CREATE INDEX idx_vouchers_clinica ON vouchers (clinic_id, status);

CREATE TABLE IF NOT EXISTS voucher_uses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  voucher_id INT UNSIGNED NOT NULL,
  sessao INT NOT NULL,
  clinic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  via VARCHAR(10) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE (voucher_id, sessao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Imagens enviadas pelas clínicas, à espera da conferência do administrador
CREATE TABLE IF NOT EXISTS moderation (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(12) NOT NULL,
  alvo_id INT UNSIGNED NULL,
  arquivo VARCHAR(190) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pendente',
  motivo VARCHAR(255) NULL,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  decidido_em DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_moderation ON moderation (status, id);

-- Dúvidas, reclamações e segurança do paciente, atendidas pela equipe Facilit
CREATE TABLE IF NOT EXISTS support_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  clinic_id INT UNSIGNED NULL,
  pedido VARCHAR(20) NULL,
  tipo VARCHAR(12) NOT NULL,
  nome VARCHAR(150) NOT NULL,
  contato VARCHAR(190) NOT NULL,
  texto TEXT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'aberto',
  resposta TEXT NULL,
  created_at DATETIME NOT NULL,
  resolvido_em DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_support ON support_requests (status, id);

-- Clube de Benefícios e Premiações
CREATE TABLE IF NOT EXISTS club_campaigns (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  imagem VARCHAR(190) NULL,
  descricao TEXT NULL,
  brindes TEXT NOT NULL,
  quantidade INT NOT NULL,
  inicio DATE NOT NULL,
  fim DATE NOT NULL,
  apuracao DATE NOT NULL,
  regulamento TEXT NOT NULL,
  modalidade VARCHAR(12) NOT NULL DEFAULT 'beneficio',
  min_atendimentos INT NOT NULL DEFAULT 1,
  min_valor DECIMAL(10,2) NOT NULL DEFAULT 0,
  clinic_id INT UNSIGNED NULL,
  autorizacao VARCHAR(120) NULL,
  validacao_juridica_em DATETIME NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'rascunho',
  divulgar TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS club_participants (
  club_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  divulga_nome TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (club_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS club_awards (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  club_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  brinde VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL,
  entregue_em DATETIME NULL,
  UNIQUE (club_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
