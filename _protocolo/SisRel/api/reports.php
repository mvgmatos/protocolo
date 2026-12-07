<?php
// Suporte MultiViews/Fallback para rotas diretas de relatórios
$_SERVER['SISREL_RESOURCE_OVERRIDE'] = 'reports';
require_once __DIR__ . '/index.php';
