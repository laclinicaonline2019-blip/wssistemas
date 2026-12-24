-- Facilit Saúde — atualização 5: catálogo mestre, filiais e equipe, comissão por regra,
-- Central de Orçamentos, importação de planilhas, banners e pesquisa. Só cria; não apaga nada.

CREATE TABLE IF NOT EXISTS procedures (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  nome VARCHAR(190) NOT NULL,
  slug VARCHAR(200) NOT NULL UNIQUE,
  chave VARCHAR(190) NOT NULL,
  sinonimos TEXT NULL,
  descricao TEXT NULL,
  preparo TEXT NULL,
  imagem VARCHAR(190) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'aprovado',
  motivo VARCHAR(255) NULL,
  sugerido_por_clinic_id INT UNSIGNED NULL,
  requer_avaliacao TINYINT NOT NULL DEFAULT 0,
  exige_habilitacao TINYINT NOT NULL DEFAULT 0,
  permite_campanha TINYINT NOT NULL DEFAULT 1,
  aviso VARCHAR(500) NULL,
  destaque TINYINT NOT NULL DEFAULT 0,
  ordem INT NOT NULL DEFAULT 50,
  ativo TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_proc_cat ON procedures (category_id, status, ativo);
CREATE INDEX idx_proc_chave ON procedures (chave);

-- Quem trabalha em cada unidade e o que pode fazer
CREATE TABLE IF NOT EXISTS clinic_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  papel VARCHAR(15) NOT NULL DEFAULT 'funcionario',
  permissoes VARCHAR(255) NULL,
  ativo TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE UNIQUE INDEX uq_clinic_user ON clinic_users (clinic_id, user_id);
CREATE INDEX idx_cu_user ON clinic_users (user_id, ativo);

-- Regras de comissão por clínica (unidade): procedimento, categoria ou campanha. Zero é um valor; sem linha = herda
CREATE TABLE IF NOT EXISTS commission_rules (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(15) NOT NULL,
  alvo_id INT UNSIGNED NOT NULL,
  pct DECIMAL(5,2) NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE UNIQUE INDEX uq_regra ON commission_rules (clinic_id, tipo, alvo_id);

CREATE TABLE IF NOT EXISTS banners (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(12) NOT NULL DEFAULT 'banner',
  titulo VARCHAR(150) NOT NULL,
  descricao VARCHAR(500) NULL,
  botao VARCHAR(80) NULL,
  link VARCHAR(255) NULL,
  imagem VARCHAR(190) NULL,
  telefone VARCHAR(20) NULL,
  mensagem VARCHAR(500) NULL,
  horario VARCHAR(150) NULL,
  cidade VARCHAR(100) NULL,
  bairro VARCHAR(100) NULL,
  inicio DATETIME NULL,
  fim DATETIME NULL,
  ordem INT NOT NULL DEFAULT 10,
  cliques INT NOT NULL DEFAULT 0,
  ativo TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Central de Orçamentos
CREATE TABLE IF NOT EXISTS quotes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(12) NOT NULL UNIQUE,
  token CHAR(40) NOT NULL UNIQUE,
  user_id INT UNSIGNED NULL,
  contact_id INT UNSIGNED NOT NULL,
  origem VARCHAR(12) NOT NULL DEFAULT 'whatsapp',
  status VARCHAR(25) NOT NULL DEFAULT 'novo',
  pedido TEXT NULL,
  uf CHAR(2) NULL,
  cidade VARCHAR(100) NULL,
  bairro VARCHAR(100) NULL,
  mensagem VARCHAR(1000) NULL,
  nota_interna TEXT NULL,
  atendente_id INT UNSIGNED NULL,
  valido_ate DATE NULL,
  compra VARCHAR(40) NULL,
  motivo VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  enviado_em DATETIME NULL,
  aprovado_em DATETIME NULL,
  pago_em DATETIME NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_quotes_status ON quotes (status, created_at);
CREATE INDEX idx_quotes_user ON quotes (user_id);
CREATE INDEX idx_quotes_compra ON quotes (compra);

CREATE TABLE IF NOT EXISTS quote_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  quote_id INT UNSIGNED NOT NULL,
  procedure_id INT UNSIGNED NULL,
  category_id INT UNSIGNED NULL,
  descricao VARCHAR(190) NOT NULL,
  quantidade INT NOT NULL DEFAULT 1,
  clinic_id INT UNSIGNED NULL,
  offer_id INT UNSIGNED NULL,
  referral_id INT UNSIGNED NULL,
  grupo CHAR(40) NULL,
  preco DECIMAL(10,2) NULL,
  preco_cheio DECIMAL(10,2) NULL,
  ordem INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_qi_quote ON quote_items (quote_id);

-- Pedido médico, foto ou PDF: gravado cifrado fora da pasta pública e apagado no fim do prazo
CREATE TABLE IF NOT EXISTS quote_files (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  quote_id INT UNSIGNED NOT NULL,
  nome VARCHAR(150) NOT NULL,
  arquivo VARCHAR(80) NOT NULL,
  mime VARCHAR(40) NOT NULL,
  tamanho INT NOT NULL,
  enviado_por INT UNSIGNED NULL,
  apagar_em DATE NOT NULL,
  apagado_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_qf_quote ON quote_files (quote_id);
CREATE INDEX idx_qf_apagar ON quote_files (apagado_em, apagar_em);

CREATE TABLE IF NOT EXISTS quote_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  quote_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  acao VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_qh_quote ON quote_history (quote_id);

CREATE TABLE IF NOT EXISTS import_batches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(12) NOT NULL DEFAULT 'ofertas',
  clinic_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  arquivo VARCHAR(150) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'previa',
  criados INT NOT NULL DEFAULT 0,
  atualizados INT NOT NULL DEFAULT 0,
  rejeitados INT NOT NULL DEFAULT 0,
  linhas MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  confirmado_em DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_import_clinic ON import_batches (clinic_id, id);

-- O que as pessoas procuram (sem identificar quem procurou)
CREATE TABLE IF NOT EXISTS search_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  dia DATE NOT NULL,
  termo VARCHAR(120) NULL,
  category_id INT UNSIGNED NULL,
  procedure_id INT UNSIGNED NULL,
  uf CHAR(2) NULL,
  cidade VARCHAR(100) NULL,
  bairro VARCHAR(100) NULL,
  resultados INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_search_dia ON search_log (dia);

-- Coordenadas já consultadas (CEP ou endereço), para não perguntar duas vezes
CREATE TABLE IF NOT EXISTS geo_cache (
  chave VARCHAR(190) NOT NULL PRIMARY KEY,
  lat DECIMAL(9,6) NULL,
  lng DECIMAL(9,6) NULL,
  uf CHAR(2) NULL,
  cidade VARCHAR(100) NULL,
  bairro VARCHAR(100) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Preços já praticados: provam que a promoção é de verdade
CREATE TABLE IF NOT EXISTS price_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  offer_id INT UNSIGNED NOT NULL,
  preco DECIMAL(10,2) NOT NULL,
  preco_cheio DECIMAL(10,2) NOT NULL,
  promo_preco DECIMAL(10,2) NULL,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_ph_offer ON price_history (offer_id, created_at);

CREATE TABLE IF NOT EXISTS contact_codes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  codigo_hash CHAR(64) NOT NULL,
  tentativas INT NOT NULL DEFAULT 0,
  expira_em DATETIME NOT NULL,
  usado_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_codes_user ON contact_codes (user_id);
