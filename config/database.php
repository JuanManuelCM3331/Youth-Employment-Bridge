<?php

use App\Core\DemoLogin;
use App\Core\Env;

Env::load(__DIR__ . '/../.env');

$config = [
    'host' => Env::get('YEB_DB_HOST', '127.0.0.1'),
    'port' => Env::get('YEB_DB_PORT', '3306'),
    'database' => Env::get('YEB_DB_DATABASE', 'yeb_portal'),
    'username' => Env::get('YEB_DB_USERNAME', 'root'),
    'password' => Env::get('YEB_DB_PASSWORD', ''),
];

// La configuración por defecto de XAMPP solo corresponde al desarrollo local.
if (PHP_SAPI !== 'cli' && !DemoLogin::isLocal()
    && (strcasecmp($config['username'], 'root') === 0 || $config['password'] === '')) {
    throw new RuntimeException('La conexión al portal requiere una cuenta de base de datos dedicada.');
}

return $config;
