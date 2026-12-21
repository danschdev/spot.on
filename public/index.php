<?php

declare(strict_types=1);

use App\Spotify\SpotifyUserSession;

require dirname(__DIR__) . '/src/bootstrap.php';

header('Cache-Control: no-store');

$isLoggedIn = SpotifyUserSession::isLoggedIn();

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
    <p>Spotify User Session: <strong><?= $isLoggedIn ? 'Connected' : 'Not logged in' ?></strong></p>
    <?php if ($isLoggedIn): ?>
        <p><a href="/spotify-logout.php">Log out from Spotify</a></p>
    <?php else: ?>
        <p><a href="/spotify-login.php">Log in with Spotify</a></p>
    <?php endif; ?>
    <p><a href="/spotify-test.php">Test Spotify API token request</a></p>
    <p><a href="/spotify-playlist.php">Test Spotify playlist fetch</a></p>
</body>
</html>
