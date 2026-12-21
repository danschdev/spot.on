<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$rootDir = dirname(__DIR__);
require $rootDir . '/vendor/autoload.php';

$appEnv = getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? 'local');
$envFile = $appEnv === 'production' ? '.env.production' : '.env';

Dotenv::createImmutable($rootDir, $envFile)->safeLoad();

if (!function_exists('envValue')) {
    function envValue(string $key): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return is_string($value) ? trim($value) : '';
    }
}

return [
    'app_env' => $appEnv,
    'env_file' => $envFile,
];
