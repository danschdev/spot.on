<?php

declare(strict_types=1);

use App\Spotify\SpotifyUserSession;

require dirname(__DIR__) . '/src/bootstrap.php';

header('Cache-Control: no-store');

SpotifyUserSession::clear();

header('Location: /');
exit;
