-- ============================================================================
-- Migração v2.0 — Módulos Estratégicos Territoriais e de Comunicação
-- Compatível com MySQL 5.7+ / 8.0+ / MariaDB 10.4+ (idempotente)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Propostas e Plano Colaborativo por Bairro / Categoria
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `propostas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codigo` VARCHAR(30) NOT NULL,
    `titulo` VARCHAR(220) NOT NULL,
    `categoria_id` INT UNSIGNED NOT NULL,
    `bairro_id` INT UNSIGNED DEFAULT NULL,
    `regiao_administrativa` VARCHAR(100) DEFAULT NULL,
    `problema_identificado` TEXT NOT NULL,
    `proposta_solucao` TEXT NOT NULL,
    `beneficio_esperado` TEXT DEFAULT NULL,
    `viabilidade` ENUM('curto_prazo','medio_prazo','longo_prazo') NOT NULL DEFAULT 'medio_prazo',
    `status` ENUM('rascunho','em_consulta','validada','publicada') NOT NULL DEFAULT 'rascunho',
    `responsavel_id` INT UNSIGNED DEFAULT NULL,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_propostas_codigo` (`codigo`),
    KEY `idx_propostas_categoria` (`categoria_id`),
    KEY `idx_propostas_bairro` (`bairro_id`),
    KEY `idx_propostas_status` (`status`),
    CONSTRAINT `fk_propostas_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `demanda_categorias` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_propostas_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_propostas_responsavel` FOREIGN KEY (`responsavel_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_propostas_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Comunicação & Calendário Editorial (Redes Sociais integradas ao território)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `comunicacao_pautas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `titulo` VARCHAR(220) NOT NULL,
    `rede_social` ENUM('instagram','reels','tiktok','whatsapp','youtube','facebook','outro') NOT NULL DEFAULT 'instagram',
    `formato` VARCHAR(80) NOT NULL DEFAULT 'Reels / Vídeo curto',
    `pilar` VARCHAR(100) NOT NULL DEFAULT 'Diagnóstico de Bairro',
    `bairro_id` INT UNSIGNED DEFAULT NULL,
    `visita_id` INT UNSIGNED DEFAULT NULL,
    `demanda_id` INT UNSIGNED DEFAULT NULL,
    `proposta_id` INT UNSIGNED DEFAULT NULL,
    `gancho` VARCHAR(255) DEFAULT NULL,
    `roteiro` TEXT DEFAULT NULL,
    `legenda` TEXT DEFAULT NULL,
    `hashtags` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('ideia','roteiro','gravacao','edicao','agendado','publicado','arquivado') NOT NULL DEFAULT 'ideia',
    `data_publicacao` DATE DEFAULT NULL,
    `hora_publicacao` TIME DEFAULT NULL,
    `link_publicacao` VARCHAR(255) DEFAULT NULL,
    `alcance` INT UNSIGNED NOT NULL DEFAULT 0,
    `curtidas` INT UNSIGNED NOT NULL DEFAULT 0,
    `comentarios` INT UNSIGNED NOT NULL DEFAULT 0,
    `compartilhamentos` INT UNSIGNED NOT NULL DEFAULT 0,
    `responsavel_id` INT UNSIGNED DEFAULT NULL,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_com_status` (`status`),
    KEY `idx_com_data` (`data_publicacao`),
    KEY `idx_com_bairro` (`bairro_id`),
    KEY `idx_com_rede` (`rede_social`),
    CONSTRAINT `fk_com_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_com_visita` FOREIGN KEY (`visita_id`) REFERENCES `visitas` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_com_demanda` FOREIGN KEY (`demanda_id`) REFERENCES `demandas` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_com_proposta` FOREIGN KEY (`proposta_id`) REFERENCES `propostas` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_com_responsavel` FOREIGN KEY (`responsavel_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_com_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Metas de Cobertura por Região Administrativa
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `metas_territoriais` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `regiao_administrativa` VARCHAR(100) NOT NULL,
    `meta_visitas_mes` INT UNSIGNED NOT NULL DEFAULT 4,
    `meta_localidades_mes` INT UNSIGNED NOT NULL DEFAULT 2,
    `coordenador_id` INT UNSIGNED DEFAULT NULL,
    `observacoes` TEXT DEFAULT NULL,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_meta_regiao` (`regiao_administrativa`),
    CONSTRAINT `fk_meta_coordenador` FOREIGN KEY (`coordenador_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Voluntários e Mobilização por Bairro (LGPD Opt-in)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `voluntarios` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome_completo` VARCHAR(180) NOT NULL,
    `telefone` VARCHAR(35) DEFAULT NULL,
    `email` VARCHAR(180) DEFAULT NULL,
    `bairro_id` INT UNSIGNED DEFAULT NULL,
    `area_atuacao` VARCHAR(100) NOT NULL DEFAULT 'Apoio em reuniões',
    `disponibilidade` VARCHAR(80) NOT NULL DEFAULT 'Flexível',
    `consentimento_lgpd` TINYINT(1) NOT NULL DEFAULT 1,
    `data_consentimento` DATE NOT NULL,
    `retencao_ate` DATE NOT NULL,
    `status` ENUM('ativo','inativo','anonimizado') NOT NULL DEFAULT 'ativo',
    `anonimizado_em` DATETIME DEFAULT NULL,
    `observacoes` TEXT DEFAULT NULL,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_vol_bairro` (`bairro_id`),
    KEY `idx_vol_status` (`status`),
    KEY `idx_vol_retencao` (`retencao_ate`),
    CONSTRAINT `fk_vol_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_vol_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `voluntario_tarefas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `voluntario_id` INT UNSIGNED NOT NULL,
    `bairro_id` INT UNSIGNED DEFAULT NULL,
    `titulo` VARCHAR(200) NOT NULL,
    `data_prevista` DATE NOT NULL,
    `status` ENUM('pendente','em_andamento','concluida','cancelada') NOT NULL DEFAULT 'pendente',
    `observacoes` TEXT DEFAULT NULL,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_vt_vol` (`voluntario_id`),
    KEY `idx_vt_data` (`data_prevista`),
    CONSTRAINT `fk_vt_voluntario` FOREIGN KEY (`voluntario_id`) REFERENCES `voluntarios` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_vt_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_vt_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Permissões padrão dos novos módulos (4 perfis)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `perfil_permissoes` (`perfil`, `modulo`, `pode_ver`, `pode_criar`, `pode_editar`, `pode_excluir`, `pode_exportar`) VALUES
-- Administrador
('administrador', 'cobertura',   1, 1, 1, 1, 1),
('administrador', 'comunicacao', 1, 1, 1, 1, 1),
('administrador', 'propostas',   1, 1, 1, 1, 1),
('administrador', 'voluntarios', 1, 1, 1, 1, 1),
-- Coordenador
('coordenador', 'cobertura',     1, 1, 1, 0, 1),
('coordenador', 'comunicacao',   1, 1, 1, 1, 1),
('coordenador', 'propostas',     1, 1, 1, 1, 1),
('coordenador', 'voluntarios',   1, 1, 1, 0, 1),
-- Operador
('operador', 'cobertura',        1, 0, 0, 0, 0),
('operador', 'comunicacao',      1, 1, 1, 0, 0),
('operador', 'propostas',        1, 1, 1, 0, 0),
('operador', 'voluntarios',      0, 0, 0, 0, 0),
-- Consulta
('consulta', 'cobertura',        1, 0, 0, 0, 0),
('consulta', 'comunicacao',      1, 0, 0, 0, 0),
('consulta', 'propostas',        1, 0, 0, 0, 1),
('consulta', 'voluntarios',      0, 0, 0, 0, 0);
