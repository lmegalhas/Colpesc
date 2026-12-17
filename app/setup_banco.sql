-- ============================================================
-- Execute este script no pgAdmin ou no psql
-- 1. Primeiro crie o banco:
--    CREATE DATABASE colonia_z35;
-- 2. Depois conecte ao banco colonia_z35 e execute o resto abaixo
-- ============================================================

CREATE TABLE IF NOT EXISTS admins (
    id        SERIAL PRIMARY KEY,
    nome      TEXT NOT NULL,
    login     TEXT NOT NULL UNIQUE,
    senha     TEXT NOT NULL,
    is_super  BOOLEAN DEFAULT FALSE,
    permissao TEXT DEFAULT 'edit',
    bloqueado BOOLEAN DEFAULT FALSE,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE admins
    ADD COLUMN IF NOT EXISTS is_super BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS permissao TEXT DEFAULT 'edit',
    ADD COLUMN IF NOT EXISTS bloqueado BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

CREATE TABLE IF NOT EXISTS associados (
    id                     SERIAL PRIMARY KEY,
    matricula              TEXT,
    apelido                TEXT,
    nome                   TEXT NOT NULL,
    nome_mae               TEXT,
    nome_pai               TEXT,
    filiacao               TEXT,
    data_nascimento        TEXT,
    naturalidade           TEXT,
    naturalidade_uf        TEXT DEFAULT 'PA',
    estado_civil           TEXT,
    conjuge                TEXT,
    sexo                   TEXT,
    data_matricula_colonia TEXT,
    status_associado       TEXT DEFAULT 'ATIVO',
    rg                     TEXT,
    orgao_emissor_rg       TEXT,
    cpf                    TEXT,
    ctps                   TEXT,
    serie_ctps             TEXT,
    titulo_eleitor         TEXT,
    zona                   TEXT,
    secao                  TEXT,
    pis                    TEXT,
    cei                    TEXT,
    nit                    TEXT,
    caepf                  TEXT,
    rgp                    TEXT,
    data_rgp               TEXT,
    situacao_rgp           TEXT DEFAULT 'Ativo',
    registro_civil         TEXT,
    email                  TEXT,
    telefone               TEXT,
    cep                    TEXT,
    endereco               TEXT,
    numero                 TEXT,
    complemento            TEXT,
    bairro                 TEXT,
    cidade                 TEXT DEFAULT 'Bagre',
    estado                 TEXT DEFAULT 'PA',
    profissao              TEXT,
    tipo_embarcacao        TEXT,
    nome_embarcacao        TEXT,
    foto                   TEXT,

    observacoes            TEXT,
    criado_em              TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
ALTER TABLE associados 
    ADD COLUMN IF NOT EXISTS nome_mae TEXT,
    ADD COLUMN IF NOT EXISTS nome_pai TEXT,
    ADD COLUMN IF NOT EXISTS orgao_emissor_rg TEXT,
  ADD COLUMN IF NOT EXISTS pasta_arquivos TEXT;


UPDATE associados
     SET nome_mae = NULLIF(TRIM(SPLIT_PART(COALESCE(filiacao, ''), '/', 1)), '')
 WHERE (nome_mae IS NULL OR nome_mae = '')
     AND COALESCE(filiacao, '') <> '';

UPDATE associados
     SET nome_pai = NULLIF(TRIM(SPLIT_PART(COALESCE(filiacao, ''), '/', 2)), '')
 WHERE (nome_pai IS NULL OR nome_pai = '')
     AND POSITION('/' IN COALESCE(filiacao, '')) > 0;

CREATE TABLE IF NOT EXISTS documentos (
    id           SERIAL PRIMARY KEY,
    associado_id INTEGER NOT NULL,
    tipo         TEXT NOT NULL,
    titulo       TEXT NOT NULL,
    conteudo     TEXT,
    criado_em    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(associado_id) REFERENCES associados(id)
);

CREATE TABLE IF NOT EXISTS chat_messages (
    id             SERIAL PRIMARY KEY,
    admin_id       INTEGER NOT NULL,
    autor_nome     TEXT NOT NULL,
    mensagem       TEXT NOT NULL,
    associado_id   INTEGER,
    associado_nome TEXT,
    criado_em      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(admin_id) REFERENCES admins(id) ON DELETE CASCADE,
    FOREIGN KEY(associado_id) REFERENCES associados(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS arquivos_assoc (
    id            SERIAL PRIMARY KEY,
    associado_id  INTEGER NOT NULL,
    admin_id      INTEGER,
    nome_original TEXT NOT NULL,
    nome_fantasia TEXT,
    mime          TEXT,
    tamanho       BIGINT,
    caminho_arquivo TEXT,
    obs           TEXT,
    criado_em     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(associado_id) REFERENCES associados(id) ON DELETE CASCADE,
    FOREIGN KEY(admin_id)     REFERENCES admins(id) ON DELETE SET NULL
);

ALTER TABLE arquivos_assoc
    ADD COLUMN IF NOT EXISTS caminho_arquivo TEXT,
    ADD COLUMN IF NOT EXISTS obs TEXT;

CREATE TABLE IF NOT EXISTS admin_sessions (
    id         SERIAL PRIMARY KEY,
    admin_id   INTEGER NOT NULL,
    session_id TEXT NOT NULL UNIQUE,
    ip         TEXT,
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_seen  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    logout_at  TIMESTAMP,
    FOREIGN KEY(admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS blocked_ips (
    id        SERIAL PRIMARY KEY,
    ip        TEXT NOT NULL UNIQUE,
    motivo    TEXT,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Corrige sequência de IDs caso tenha ficado dessincronizada
SELECT setval(
    pg_get_serial_sequence('admins', 'id'),
    COALESCE((SELECT MAX(id) FROM admins), 0) + 1,
    false
);

