CREATE DATABASE IF NOT EXISTS via_pacifica
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE via_pacifica;

CREATE TABLE usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    email VARCHAR(180) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE casos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo CHAR(10) NOT NULL UNIQUE,
    criado_por INT UNSIGNED NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    local_ocorrencia VARCHAR(255) NULL,
    data_ocorrencia DATETIME NULL,
    status ENUM(
    'aguardando',
    'em_mediacao',
    'acordo_proposto',
    'resolvido',
    'encerrado'
    ) NOT NULL DEFAULT 'aguardando',
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    encerrado_em TIMESTAMP NULL,
    CONSTRAINT fk_casos_usuario
        FOREIGN KEY (criado_por) REFERENCES usuarios(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;


CREATE TABLE participantes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    caso_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    papel ENUM('parte_a','parte_b') NOT NULL,
    entrou_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_participante_caso_usuario (caso_id, usuario_id),
    CONSTRAINT fk_participante_caso
        FOREIGN KEY (caso_id) REFERENCES casos(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_participante_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE relatos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    caso_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    observacoes TEXT NOT NULL,
    sentimentos TEXT NULL,
    necessidades TEXT NULL,
    pedido TEXT NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 1,
    ativa BOOLEAN NOT NULL DEFAULT TRUE,
    cancelada_em TIMESTAMP NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_relato_caso_usuario_versao (caso_id, usuario_id, versao),
    INDEX idx_relato_tese_ativa (caso_id, usuario_id, ativa),
    CONSTRAINT fk_relato_caso
        FOREIGN KEY (caso_id) REFERENCES casos(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_relato_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE acordos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    caso_id INT UNSIGNED NOT NULL,
    proposto_por INT UNSIGNED NOT NULL,

    texto TEXT NOT NULL,

    aceite_a BOOLEAN NOT NULL DEFAULT FALSE,
    aceite_b BOOLEAN NOT NULL DEFAULT FALSE,

    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    aceito_a_em TIMESTAMP NULL,
    aceito_b_em TIMESTAMP NULL,

    CONSTRAINT fk_acordo_caso
        FOREIGN KEY (caso_id)
        REFERENCES casos(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_acordo_usuario
        FOREIGN KEY (proposto_por)
        REFERENCES usuarios(id)
        ON DELETE RESTRICT
);