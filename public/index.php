<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$rootDir = dirname(__DIR__);
require $rootDir . '/vendor/autoload.php';

$appEnv = getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? 'local');
$envFile = $appEnv === 'production' ? '.env.production' : '.env';

Dotenv::createImmutable($rootDir, $envFile)->safeLoad();

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>spot.on</title>
</head>
<body>
    <h1>Hello, World!</h1>
</body>
</html>
