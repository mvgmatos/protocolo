<?php
/**
 * SISAP - Guia de Ocorrência Digital & Módulo de Taxação
 * Configuração Geral da Aplicação PHP
 */

// Fuso horário oficial do sistema: Horário de Brasília (-03:00)
date_default_timezone_set('America/Sao_Paulo');

// Exibe erros em tela para diagnóstico imediato
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');
ini_set('memory_limit', '512M');

// Diretórios da aplicação
define('ROOT_DIR', __DIR__);
define('DATA_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'data');
define('UPLOADS_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'uploads');
define('UPLOADS_TAXACAO_DIR', UPLOADS_DIR . DIRECTORY_SEPARATOR . 'taxacao');
define('BACKUPS_DIR', DATA_DIR . DIRECTORY_SEPARATOR . 'backups');

// Caminho do banco SQLite
define('DB_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'sisap.sqlite');
define('AUDIT_DB_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'audit.sqlite');

// Senha padrão inicial
define('DEFAULT_PASSWORD', '123456');

// Garante existência das pastas necessárias
if (!is_dir(DATA_DIR)) {
    @mkdir(DATA_DIR, 0777, true);
}
if (!is_dir(BACKUPS_DIR)) {
    @mkdir(BACKUPS_DIR, 0777, true);
}
if (!is_dir(UPLOADS_TAXACAO_DIR)) {
    @mkdir(UPLOADS_TAXACAO_DIR, 0777, true);
}
