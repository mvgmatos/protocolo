<?php
// Suporte MultiViews/Fallback para rotas diretas de usuários
$_SERVER['SISREL_RESOURCE_OVERRIDE'] = 'users';
require_once __DIR__ . '/index.php';
