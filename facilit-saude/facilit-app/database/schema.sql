-- Facilit Saúde — estrutura do banco (MySQL 5.7+/MariaDB 10.3+)
-- O instalador (public/install.php) executa este arquivo. Também roda em SQLite para testes.

CREATE TABLE settings (
  chave VARCHAR(80) NOT NULL PRIMARY KEY,
  valor TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  role VARCHAR(20) NOT NULL DEFAULT 'cliente',
  nome VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  cpf VARCHAR(14) NULL,
  telefone VARCHAR(20) NULL,
  nascimento DATE NULL,
  cep VARCHAR(9) NULL,
  bairro VARCHAR(100) NULL,
  cidade VARCHAR(100) NULL,
  uf CHAR(2) NULL,
  ativo TINYINT NOT NULL DEFAULT 1,
  aceite_termos_em DATETIME NULL,
  falhas_login INT NOT NULL DEFAULT 0,
  bloqueado_ate DATETIME NULL,
  totp_secret VARCHAR(120) NULL,
  totp_ativo TINYINT NOT NULL DEFAULT 0,
  senha_alterada_em DATETIME NULL,
  last_login_at DATETIME NULL,
  last_login_ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE clinics (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  nome VARCHAR(150) NOT NULL,
  razao_social VARCHAR(190) NULL,
  cnpj VARCHAR(18) NOT NULL,
  slug VARCHAR(170) NOT NULL UNIQUE,
  descricao TEXT NULL,
  responsavel_tecnico VARCHAR(150) NULL,
  registro_conselho VARCHAR(60) NULL,
  telefone VARCHAR(20) NULL,
  whatsapp VARCHAR(20) NULL,
  email VARCHAR(190) NULL,
  cep VARCHAR(9) NULL,
  endereco VARCHAR(190) NULL,
  numero VARCHAR(20) NULL,
  complemento VARCHAR(100) NULL,
  bairro VARCHAR(100) NULL,
  cidade VARCHAR(100) NULL,
  uf CHAR(2) NULL,
  horario TEXT NULL,
  logo VARCHAR(190) NULL,
  capa VARCHAR(190) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  motivo_status VARCHAR(255) NULL,
  commission_pct DECIMAL(5,2) NULL,
  gateway VARCHAR(20) NULL,
  asaas_wallet_id VARCHAR(80) NULL,
  asaas_account_id VARCHAR(80) NULL,
  mp_user_id VARCHAR(40) NULL,
  mp_access_token TEXT NULL,
  mp_refresh_token TEXT NULL,
  mp_token_expires DATETIME NULL,
  cielo_subordinate_id VARCHAR(80) NULL,
  aceita_pix TINYINT NOT NULL DEFAULT 1,
  aceita_cartao TINYINT NOT NULL DEFAULT 1,
  aceita_boleto TINYINT NOT NULL DEFAULT 0,
  rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count INT NOT NULL DEFAULT 0,
  aprovada_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_clinics_status ON clinics (status);
CREATE INDEX idx_clinics_bairro ON clinics (cidade, bairro);

CREATE TABLE categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  slug VARCHAR(100) NOT NULL UNIQUE,
  icone VARCHAR(40) NULL,
  descricao VARCHAR(255) NULL,
  commission_pct DECIMAL(5,2) NULL,
  ordem INT NOT NULL DEFAULT 0,
  ativo TINYINT NOT NULL DEFAULT 1,
  criada_por_clinic_id INT UNSIGNED NULL,
  created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Serviços que cada clínica declara oferecer (cadastro / perfil)
CREATE TABLE clinic_services (
  clinic_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (clinic_id, category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fotos do ambiente, fachada e localização
CREATE TABLE clinic_photos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  arquivo VARCHAR(190) NOT NULL,
  legenda VARCHAR(150) NULL,
  ordem INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_photos_clinic ON clinic_photos (clinic_id, ordem);

-- Histórico de mudanças de comissão (a clínica é informada)
CREATE TABLE commission_changes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  escopo VARCHAR(20) NOT NULL,
  referencia_id INT UNSIGNED NULL,
  descricao VARCHAR(190) NOT NULL,
  pct_anterior DECIMAL(5,2) NULL,
  pct_novo DECIMAL(5,2) NULL,
  vigencia DATETIME NOT NULL,
  aplicada TINYINT NOT NULL DEFAULT 0,
  admin_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE specialties (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  slug VARCHAR(100) NOT NULL UNIQUE,
  ativo TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE doctors (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  specialty_id INT UNSIGNED NULL,
  nome VARCHAR(150) NOT NULL,
  conselho VARCHAR(40) NULL,
  rqe VARCHAR(40) NULL,
  bio TEXT NULL,
  foto VARCHAR(190) NULL,
  ativo TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_doctors_clinic ON doctors (clinic_id);

CREATE TABLE offers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  specialty_id INT UNSIGNED NULL,
  doctor_id INT UNSIGNED NULL,
  titulo VARCHAR(190) NOT NULL,
  slug VARCHAR(200) NOT NULL,
  descricao TEXT NULL,
  itens_pacote TEXT NULL,
  preparo TEXT NULL,
  prazo_resultado VARCHAR(100) NULL,
  requer_agendamento TINYINT NOT NULL DEFAULT 1,
  preco_cheio DECIMAL(10,2) NOT NULL,
  preco DECIMAL(10,2) NOT NULL,
  estoque INT NULL,
  vendidos INT NOT NULL DEFAULT 0,
  validade_dias INT NOT NULL DEFAULT 60,
  imagem VARCHAR(190) NULL,
  destaque_ate DATETIME NULL,
  ativo TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_offers_clinic ON offers (clinic_id, ativo);
CREATE INDEX idx_offers_cat ON offers (category_id, ativo);

CREATE TABLE coupons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(40) NOT NULL UNIQUE,
  descricao VARCHAR(190) NULL,
  tipo VARCHAR(10) NOT NULL DEFAULT 'pct',
  valor DECIMAL(10,2) NOT NULL,
  minimo DECIMAL(10,2) NOT NULL DEFAULT 0,
  custeado_por VARCHAR(20) NOT NULL DEFAULT 'plataforma',
  clinic_id INT UNSIGNED NULL,
  primeira_compra TINYINT NOT NULL DEFAULT 0,
  valido_ate DATETIME NULL,
  usos_max INT NULL,
  usos INT NOT NULL DEFAULT 0,
  ativo TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(20) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  clinic_id INT UNSIGNED NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'aguardando_pagamento',
  subtotal DECIMAL(10,2) NOT NULL,
  desconto DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL,
  coupon_id INT UNSIGNED NULL,
  cupom_custeado_por VARCHAR(20) NULL,
  commission_pct DECIMAL(5,2) NOT NULL,
  commission_value DECIMAL(10,2) NOT NULL,
  clinic_value DECIMAL(10,2) NOT NULL,
  gateway VARCHAR(20) NOT NULL,
  forma_pagamento VARCHAR(20) NULL,
  gateway_payment_id VARCHAR(120) NULL,
  gateway_status VARCHAR(60) NULL,
  payment_url TEXT NULL,
  pix_qrcode TEXT NULL,
  pix_copia_cola TEXT NULL,
  voucher VARCHAR(10) NOT NULL,
  observacao TEXT NULL,
  agendado_para DATETIME NULL,
  motivo_cancelamento VARCHAR(255) NULL,
  valido_ate DATETIME NULL,
  created_at DATETIME NOT NULL,
  paid_at DATETIME NULL,
  confirmed_at DATETIME NULL,
  done_at DATETIME NULL,
  canceled_at DATETIME NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_orders_user ON orders (user_id, created_at);
CREATE INDEX idx_orders_clinic ON orders (clinic_id, status);
CREATE INDEX idx_orders_gw ON orders (gateway, gateway_payment_id);

CREATE TABLE order_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  offer_id INT UNSIGNED NOT NULL,
  titulo VARCHAR(190) NOT NULL,
  categoria VARCHAR(100) NULL,
  quantidade INT NOT NULL DEFAULT 1,
  preco_unit DECIMAL(10,2) NOT NULL,
  preco_cheio DECIMAL(10,2) NOT NULL,
  total DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_items_order ON order_items (order_id);

CREATE TABLE messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  autor VARCHAR(20) NOT NULL,
  user_id INT UNSIGNED NULL,
  texto TEXT NOT NULL,
  lida_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_messages_order ON messages (order_id, id);

CREATE TABLE reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  clinic_id INT UNSIGNED NOT NULL,
  nota DECIMAL(3,2) NOT NULL,
  nota_atendimento INT NOT NULL,
  nota_pontualidade INT NOT NULL,
  nota_estrutura INT NOT NULL,
  nota_explicacao INT NOT NULL,
  recomenda TINYINT NOT NULL DEFAULT 1,
  comentario TEXT NULL,
  resposta TEXT NULL,
  respondida_em DATETIME NULL,
  oculta TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_reviews_clinic ON reviews (clinic_id);

CREATE TABLE favorites (
  user_id INT UNSIGNED NOT NULL,
  clinic_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, clinic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  clinic_id INT UNSIGNED NULL,
  tipo VARCHAR(30) NOT NULL DEFAULT 'info',
  texto VARCHAR(255) NOT NULL,
  link VARCHAR(255) NULL,
  lida_em DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_notif_user ON notifications (user_id, lida_em);
CREATE INDEX idx_notif_clinic ON notifications (clinic_id, lida_em);

CREATE TABLE payment_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  gateway VARCHAR(20) NOT NULL,
  evento VARCHAR(80) NULL,
  referencia VARCHAR(120) NULL,
  order_id INT UNSIGNED NULL,
  payload TEXT NULL,
  resultado VARCHAR(255) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_events_ref ON payment_events (gateway, referencia);

-- Segurança: limite de tentativas por IP/ação (contra força bruta e robôs)
CREATE TABLE rate_limits (
  chave VARCHAR(190) NOT NULL PRIMARY KEY,
  tentativas INT NOT NULL DEFAULT 0,
  janela_inicio INT NOT NULL,
  bloqueado_ate INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Segurança: trilha de auditoria (logins, ações do admin, mudanças sensíveis)
CREATE TABLE audit_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  acao VARCHAR(80) NOT NULL,
  alvo_tipo VARCHAR(30) NULL,
  alvo_id INT UNSIGNED NULL,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  dados TEXT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_audit_acao ON audit_log (acao, created_at);

-- Recuperação de senha (o token é guardado só como hash)
CREATE TABLE password_resets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira_em DATETIME NOT NULL,
  usado_em DATETIME NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_reset_hash ON password_resets (token_hash);
