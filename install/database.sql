-- ============================================================================
-- Sistema de Gestão Territorial e Administrativa (SGT)
-- Script de criação do banco de dados — MySQL 5.7+ / 8.0+ / MariaDB 10.4+
-- Compatível com hospedagem compartilhada e painel Plesk
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Usuários e Perfis
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `usuarios` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(150) NOT NULL,
    `email` VARCHAR(180) NOT NULL,
    `senha_hash` VARCHAR(255) NOT NULL,
    `cargo` VARCHAR(100) DEFAULT NULL,
    `telefone` VARCHAR(30) DEFAULT NULL,
    `perfil` ENUM('administrador','coordenador','operador','consulta') NOT NULL DEFAULT 'consulta',
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `ultimo_acesso` DATETIME DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_usuarios_email` (`email`),
    KEY `idx_usuarios_perfil_ativo` (`perfil`, `ativo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `perfil_permissoes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `perfil` ENUM('administrador','coordenador','operador','consulta') NOT NULL,
    `modulo` VARCHAR(50) NOT NULL,
    `pode_ver` TINYINT(1) NOT NULL DEFAULT 0,
    `pode_criar` TINYINT(1) NOT NULL DEFAULT 0,
    `pode_editar` TINYINT(1) NOT NULL DEFAULT 0,
    `pode_excluir` TINYINT(1) NOT NULL DEFAULT 0,
    `pode_exportar` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_perfil_modulo` (`perfil`, `modulo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_tentativas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(180) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `sucesso` TINYINT(1) NOT NULL DEFAULT 0,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_login_email_data` (`email`, `criado_em`),
    KEY `idx_login_ip_data` (`ip_address`, `criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Divisão Territorial: Bairros e Localidades
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bairros` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(120) NOT NULL,
    `regiao_administrativa` VARCHAR(100) DEFAULT NULL,
    `codigo_municipal` VARCHAR(30) DEFAULT NULL,
    `latitude` DECIMAL(10,7) DEFAULT NULL,
    `longitude` DECIMAL(10,7) DEFAULT NULL,
    `populacao_estimada` INT UNSIGNED DEFAULT NULL,
    `observacoes` TEXT DEFAULT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bairros_nome` (`nome`),
    KEY `idx_bairros_regiao` (`regiao_administrativa`),
    KEY `idx_bairros_ativo` (`ativo`),
    CONSTRAINT `fk_bairros_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `localidades` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bairro_id` INT UNSIGNED NOT NULL,
    `nome` VARCHAR(180) NOT NULL,
    `tipo` VARCHAR(80) NOT NULL DEFAULT 'Equipamento Público',
    `endereco` VARCHAR(255) DEFAULT NULL,
    `ponto_referencia` VARCHAR(255) DEFAULT NULL,
    `latitude` DECIMAL(10,7) DEFAULT NULL,
    `longitude` DECIMAL(10,7) DEFAULT NULL,
    `observacoes` TEXT DEFAULT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_localidades_bairro` (`bairro_id`),
    KEY `idx_localidades_tipo` (`tipo`),
    KEY `idx_localidades_ativo` (`ativo`),
    CONSTRAINT `fk_localidades_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_localidades_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Visitas e Atividades de Campo
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `visitas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `data_visita` DATE NOT NULL,
    `horario` TIME NOT NULL,
    `bairro_id` INT UNSIGNED NOT NULL,
    `localidade_id` INT UNSIGNED DEFAULT NULL,
    `tipo_atividade` VARCHAR(100) NOT NULL,
    `status` ENUM('realizada','agendada','cancelada') NOT NULL DEFAULT 'realizada',
    `latitude` DECIMAL(10,7) DEFAULT NULL,
    `longitude` DECIMAL(10,7) DEFAULT NULL,
    `responsavel_id` INT UNSIGNED NOT NULL,
    `descricao` TEXT NOT NULL,
    `observacoes` TEXT DEFAULT NULL,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_visitas_data` (`data_visita`),
    KEY `idx_visitas_bairro` (`bairro_id`),
    KEY `idx_visitas_localidade` (`localidade_id`),
    KEY `idx_visitas_responsavel` (`responsavel_id`),
    KEY `idx_visitas_status` (`status`),
    CONSTRAINT `fk_visitas_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_visitas_localidade` FOREIGN KEY (`localidade_id`) REFERENCES `localidades` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_visitas_responsavel` FOREIGN KEY (`responsavel_id`) REFERENCES `usuarios` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_visitas_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Demandas Comunitárias
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `demanda_categorias` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `cor_hex` VARCHAR(7) NOT NULL DEFAULT '#0D7C66',
    `icone` VARCHAR(50) NOT NULL DEFAULT 'bi-tag',
    `ordem` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_demanda_cat_nome` (`nome`),
    UNIQUE KEY `uq_demanda_cat_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `demandas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identificador` VARCHAR(30) NOT NULL,
    `titulo` VARCHAR(200) NOT NULL,
    `descricao` TEXT NOT NULL,
    `categoria_id` INT UNSIGNED NOT NULL,
    `bairro_id` INT UNSIGNED NOT NULL,
    `localidade_id` INT UNSIGNED DEFAULT NULL,
    `latitude` DECIMAL(10,7) DEFAULT NULL,
    `longitude` DECIMAL(10,7) DEFAULT NULL,
    `data_registro` DATE NOT NULL,
    `status` ENUM('nova','em_analise','encaminhada','em_acompanhamento','concluida','arquivada') NOT NULL DEFAULT 'nova',
    `prioridade` ENUM('baixa','media','alta','urgente') NOT NULL DEFAULT 'media',
    `responsavel_id` INT UNSIGNED DEFAULT NULL,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `concluida_em` DATETIME DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_demandas_identificador` (`identificador`),
    KEY `idx_demandas_categoria` (`categoria_id`),
    KEY `idx_demandas_bairro` (`bairro_id`),
    KEY `idx_demandas_localidade` (`localidade_id`),
    KEY `idx_demandas_status` (`status`),
    KEY `idx_demandas_data` (`data_registro`),
    CONSTRAINT `fk_demandas_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `demanda_categorias` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_demandas_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_demandas_localidade` FOREIGN KEY (`localidade_id`) REFERENCES `localidades` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_demandas_responsavel` FOREIGN KEY (`responsavel_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_demandas_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `demanda_historico` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `demanda_id` INT UNSIGNED NOT NULL,
    `status_anterior` VARCHAR(40) DEFAULT NULL,
    `status_novo` VARCHAR(40) NOT NULL,
    `comentario` TEXT NOT NULL,
    `usuario_id` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_demanda_hist_demanda` (`demanda_id`),
    CONSTRAINT `fk_demanda_hist_demanda` FOREIGN KEY (`demanda_id`) REFERENCES `demandas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_demanda_hist_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Agenda Institucional
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `agenda_eventos` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `titulo` VARCHAR(200) NOT NULL,
    `tipo` ENUM('visita','reuniao','evento','atividade','compromisso') NOT NULL DEFAULT 'atividade',
    `data_inicio` DATE NOT NULL,
    `hora_inicio` TIME NOT NULL,
    `data_fim` DATE NOT NULL,
    `hora_fim` TIME DEFAULT NULL,
    `bairro_id` INT UNSIGNED DEFAULT NULL,
    `localidade_id` INT UNSIGNED DEFAULT NULL,
    `local_texto` VARCHAR(255) DEFAULT NULL,
    `latitude` DECIMAL(10,7) DEFAULT NULL,
    `longitude` DECIMAL(10,7) DEFAULT NULL,
    `responsavel_id` INT UNSIGNED DEFAULT NULL,
    `status` ENUM('agendado','confirmado','realizado','cancelado') NOT NULL DEFAULT 'agendado',
    `descricao` TEXT DEFAULT NULL,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_agenda_data` (`data_inicio`, `data_fim`),
    KEY `idx_agenda_tipo` (`tipo`),
    KEY `idx_agenda_bairro` (`bairro_id`),
    KEY `idx_agenda_status` (`status`),
    CONSTRAINT `fk_agenda_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_agenda_localidade` FOREIGN KEY (`localidade_id`) REFERENCES `localidades` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_agenda_responsavel` FOREIGN KEY (`responsavel_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_agenda_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Contatos Administrativos (Conformidade LGPD — acesso restrito)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contatos_administrativos` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome_completo` VARCHAR(180) NOT NULL,
    `cargo_funcao` VARCHAR(140) DEFAULT NULL,
    `orgao_entidade` VARCHAR(160) DEFAULT NULL,
    `bairro_id` INT UNSIGNED DEFAULT NULL,
    `localidade_id` INT UNSIGNED DEFAULT NULL,
    `telefone` VARCHAR(35) DEFAULT NULL,
    `email` VARCHAR(180) DEFAULT NULL,
    `finalidade_administrativa` TEXT NOT NULL,
    `base_legal_lgpd` ENUM('consentimento','obrigacao_legal','politicas_publicas','exercicio_direitos','legitimo_interesse') NOT NULL,
    `data_base_legal` DATE NOT NULL,
    `retencao_ate` DATE NOT NULL,
    `observacoes_administrativas` TEXT DEFAULT NULL,
    `status` ENUM('ativo','restrito','anonimizado') NOT NULL DEFAULT 'ativo',
    `anonimizado_em` DATETIME DEFAULT NULL,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_contatos_bairro` (`bairro_id`),
    KEY `idx_contatos_status` (`status`),
    KEY `idx_contatos_retencao` (`retencao_ate`),
    CONSTRAINT `fk_contatos_bairro` FOREIGN KEY (`bairro_id`) REFERENCES `bairros` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_contatos_localidade` FOREIGN KEY (`localidade_id`) REFERENCES `localidades` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_contatos_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lgpd_solicitacoes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `contato_id` INT UNSIGNED DEFAULT NULL,
    `tipo_solicitacao` ENUM('acesso','retificacao','portabilidade','restricao','anonimizacao','exclusao','revogacao') NOT NULL,
    `descricao` TEXT DEFAULT NULL,
    `status` ENUM('registrada','atendida','indeferida') NOT NULL DEFAULT 'atendida',
    `responsavel_id` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_lgpd_contato` (`contato_id`),
    KEY `idx_lgpd_data` (`criado_em`),
    CONSTRAINT `fk_lgpd_contato` FOREIGN KEY (`contato_id`) REFERENCES `contatos_administrativos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_lgpd_responsavel` FOREIGN KEY (`responsavel_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Camadas GeoJSON para Mapa Territorial
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `camadas_geojson` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(150) NOT NULL,
    `descricao` VARCHAR(255) DEFAULT NULL,
    `arquivo_nome` VARCHAR(255) NOT NULL,
    `cor_borda` VARCHAR(7) NOT NULL DEFAULT '#0F2942',
    `cor_preenchimento` VARCHAR(7) NOT NULL DEFAULT '#0D7C66',
    `opacidade` DECIMAL(3,2) NOT NULL DEFAULT 0.25,
    `visivel_padrao` TINYINT(1) NOT NULL DEFAULT 1,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_por` INT UNSIGNED DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_geojson_criado_por` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Configurações do Sistema e Logs de Auditoria
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `configuracoes` (
    `chave` VARCHAR(100) NOT NULL,
    `valor` TEXT DEFAULT NULL,
    `descricao` VARCHAR(255) DEFAULT NULL,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`chave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `logs_auditoria` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `usuario_id` INT UNSIGNED DEFAULT NULL,
    `usuario_nome` VARCHAR(150) DEFAULT NULL,
    `modulo` VARCHAR(60) NOT NULL,
    `acao` VARCHAR(80) NOT NULL,
    `registro_id` INT UNSIGNED DEFAULT NULL,
    `detalhes` TEXT DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_logs_modulo_data` (`modulo`, `criado_em`),
    KEY `idx_logs_usuario_data` (`usuario_id`, `criado_em`),
    CONSTRAINT `fk_logs_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DADOS ESTRUTURAIS OBRIGATÓRIOS (CATEGORIAS, PERMISSÕES E PARÂMETROS INICIAIS)
-- Nenhum registro operacional fictício é inserido neste script.
-- ============================================================================

INSERT INTO `demanda_categorias` (`nome`, `slug`, `cor_hex`, `icone`, `ordem`, `ativo`) VALUES
('Saúde', 'saude', '#DC2626', 'bi-heart-pulse', 1, 1),
('Educação', 'educacao', '#2563EB', 'bi-book', 2, 1),
('Infraestrutura', 'infraestrutura', '#EA580C', 'bi-building-gear', 3, 1),
('Iluminação', 'iluminacao', '#D97706', 'bi-lightbulb', 4, 1),
('Saneamento', 'saneamento', '#0891B2', 'bi-droplet', 5, 1),
('Transporte', 'transporte', '#4F46E5', 'bi-bus-front', 6, 1),
('Mobilidade', 'mobilidade', '#7C3AED', 'bi-signpost-split', 7, 1),
('Limpeza urbana', 'limpeza-urbana', '#16A34A', 'bi-recycle', 8, 1),
('Esporte', 'esporte', '#0D9488', 'bi-trophy', 9, 1),
('Meio ambiente', 'meio-ambiente', '#15803D', 'bi-tree', 10, 1),
('Assistência social', 'assistencia-social', '#BE185D', 'bi-people', 11, 1),
('Outros', 'outros', '#475569', 'bi-three-dots', 12, 1)
ON DUPLICATE KEY UPDATE `nome` = VALUES(`nome`);

-- Matriz padrão de permissões por perfil e módulo
INSERT INTO `perfil_permissoes` (`perfil`, `modulo`, `pode_ver`, `pode_criar`, `pode_editar`, `pode_excluir`, `pode_exportar`) VALUES
-- Administrador (acesso total)
('administrador', 'dashboard',     1, 1, 1, 1, 1),
('administrador', 'mapa',          1, 1, 1, 1, 1),
('administrador', 'bairros',       1, 1, 1, 1, 1),
('administrador', 'localidades',   1, 1, 1, 1, 1),
('administrador', 'visitas',       1, 1, 1, 1, 1),
('administrador', 'demandas',      1, 1, 1, 1, 1),
('administrador', 'agenda',        1, 1, 1, 1, 1),
('administrador', 'contatos',      1, 1, 1, 1, 1),
('administrador', 'equipe',        1, 1, 1, 1, 1),
('administrador', 'relatorios',    1, 1, 1, 1, 1),
('administrador', 'configuracoes', 1, 1, 1, 1, 1),
-- Coordenador (gestão operacional completa, relatórios e contatos, sem alterar configurações/equipe crítica)
('coordenador', 'dashboard',     1, 0, 0, 0, 1),
('coordenador', 'mapa',          1, 1, 1, 0, 1),
('coordenador', 'bairros',       1, 1, 1, 0, 1),
('coordenador', 'localidades',   1, 1, 1, 1, 1),
('coordenador', 'visitas',       1, 1, 1, 1, 1),
('coordenador', 'demandas',      1, 1, 1, 1, 1),
('coordenador', 'agenda',        1, 1, 1, 1, 1),
('coordenador', 'contatos',      1, 1, 1, 0, 1),
('coordenador', 'equipe',        1, 0, 0, 0, 0),
('coordenador', 'relatorios',    1, 0, 0, 0, 1),
('coordenador', 'configuracoes', 0, 0, 0, 0, 0),
-- Operador (registro e atualização de campo; sem acesso a contatos restritos, equipe e configurações)
('operador', 'dashboard',     1, 0, 0, 0, 0),
('operador', 'mapa',          1, 1, 1, 0, 0),
('operador', 'bairros',       1, 0, 0, 0, 0),
('operador', 'localidades',   1, 1, 1, 0, 0),
('operador', 'visitas',       1, 1, 1, 0, 0),
('operador', 'demandas',      1, 1, 1, 0, 0),
('operador', 'agenda',        1, 1, 1, 0, 0),
('operador', 'contatos',      0, 0, 0, 0, 0),
('operador', 'equipe',        0, 0, 0, 0, 0),
('operador', 'relatorios',    1, 0, 0, 0, 0),
('operador', 'configuracoes', 0, 0, 0, 0, 0),
-- Consulta (somente leitura gerencial, sem contatos restritos)
('consulta', 'dashboard',     1, 0, 0, 0, 0),
('consulta', 'mapa',          1, 0, 0, 0, 0),
('consulta', 'bairros',       1, 0, 0, 0, 0),
('consulta', 'localidades',   1, 0, 0, 0, 0),
('consulta', 'visitas',       1, 0, 0, 0, 0),
('consulta', 'demandas',      1, 0, 0, 0, 0),
('consulta', 'agenda',        1, 0, 0, 0, 0),
('consulta', 'contatos',      0, 0, 0, 0, 0),
('consulta', 'equipe',        0, 0, 0, 0, 0),
('consulta', 'relatorios',    1, 0, 0, 0, 1),
('consulta', 'configuracoes', 0, 0, 0, 0, 0),
-- Módulos Estratégicos v2.0 (Cobertura, Comunicação, Propostas e Voluntários)
('administrador', 'cobertura',   1, 1, 1, 1, 1),
('administrador', 'comunicacao', 1, 1, 1, 1, 1),
('administrador', 'propostas',   1, 1, 1, 1, 1),
('administrador', 'voluntarios', 1, 1, 1, 1, 1),
('coordenador', 'cobertura',     1, 1, 1, 0, 1),
('coordenador', 'comunicacao',   1, 1, 1, 1, 1),
('coordenador', 'propostas',     1, 1, 1, 1, 1),
('coordenador', 'voluntarios',   1, 1, 1, 0, 1),
('operador', 'cobertura',        1, 0, 0, 0, 0),
('operador', 'comunicacao',      1, 1, 1, 0, 0),
('operador', 'propostas',        1, 1, 1, 0, 0),
('operador', 'voluntarios',      0, 0, 0, 0, 0),
('consulta', 'cobertura',        1, 0, 0, 0, 0),
('consulta', 'comunicacao',      1, 0, 0, 0, 0),
('consulta', 'propostas',        1, 0, 0, 0, 1),
('consulta', 'voluntarios',      0, 0, 0, 0, 0)
ON DUPLICATE KEY UPDATE `pode_ver` = VALUES(`pode_ver`);

-- Configurações padrão do sistema (Vitória/ES)
INSERT INTO `configuracoes` (`chave`, `valor`, `descricao`) VALUES
('sistema_nome', 'SGT — Gestão Territorial e Administrativa', 'Nome institucional exibido no cabeçalho e relatórios'),
('sistema_subtitulo', 'Plataforma Privada de Acompanhamento Territorial', 'Subtítulo exibido na tela de login'),
('municipio_nome', 'Vitória', 'Município padrão de operação'),
('municipio_uf', 'ES', 'Unidade Federativa padrão'),
('mapa_lat_padrao', '-20.3155', 'Latitude inicial do mapa territorial'),
('mapa_lng_padrao', '-40.3128', 'Longitude inicial do mapa territorial'),
('mapa_zoom_padrao', '13', 'Nível de zoom inicial do mapa'),
('sessao_timeout_minutos', '60', 'Tempo limite de inatividade da sessão em minutos'),
('login_max_tentativas', '5', 'Número máximo de falhas de login em 15 minutos'),
('lgpd_retencao_contatos_meses', '24', 'Prazo padrão de retenção de contatos administrativos (meses)'),
('lgpd_retencao_logs_meses', '36', 'Prazo de retenção dos logs de auditoria (meses)'),
('lgpd_encarregado_contato', '', 'Canal de contato do Encarregado pelo Tratamento de Dados (DPO)')
ON DUPLICATE KEY UPDATE `descricao` = VALUES(`descricao`);

-- ----------------------------------------------------------------------------
-- 9. Módulos Estratégicos v2.0: Propostas, Comunicação, Cobertura e Voluntários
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

SET FOREIGN_KEY_CHECKS = 1;
