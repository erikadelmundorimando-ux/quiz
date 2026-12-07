<?php
// includes/api_config.php
// External API Configuration (Google Gemini REST API)
// Configure your key in includes/secrets.local.php (copied from secrets.example.php)
// or via the GEMINI_API_KEY environment variable.

$_secretsPath = __DIR__ . '/secrets.local.php';
$_secrets = is_file($_secretsPath) ? (require $_secretsPath) : [];
$envKey = getenv('GEMINI_API_KEY');

define(
    'GEMINI_API_KEY',
    ($envKey !== false && $envKey !== '')
        ? $envKey
        : ($_secrets['GEMINI_API_KEY'] ?? 'YOUR_GEMINI_API_KEY_HERE')
);
define('GEMINI_MODEL', 'gemini-flash-lite-latest');
