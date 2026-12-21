<?php

declare(strict_types=1);

use App\Spotify\SpotifyOAuthClient;
use App\Spotify\SpotifyUserSession;

/** @var array{app_env: string, env_file: string} $config */
$config = require dirname(__DIR__) . '/src/bootstrap.php';

header('Cache-Control: no-store');

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$clientId = envValue('SPOTIFY_CLIENT_ID');
$clientSecret = envValue('SPOTIFY_CLIENT_SECRET');
$redirectUri = envValue('SPOTIFY_REDIRECT_URI');

$validationError = SpotifyOAuthClient::validateOAuthConfig(
    $clientId,
    $clientSecret,
    $redirectUri,
    $config['env_file'],
);

if ($validationError === null) {
    $state = SpotifyUserSession::createState();
    $oauthClient = new SpotifyOAuthClient($clientId, $clientSecret);
    $authorizeUrl = $oauthClient->buildAuthorizeUrl($redirectUri, $state);

    header('Location: ' . $authorizeUrl);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Spotify Login — spot.on</title>
    <style>
        :root {
            color-scheme: light dark;
            --bg: #f5f7fa;
            --surface: #ffffff;
            --text: #182026;
            --muted: #5c6b7a;
            --border: #dde3ea;
            --err-bg: #fdecec;
            --err-border: #d93838;
            --err-text: #8c1d1d;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #111418;
                --surface: #1b2026;
                --text: #eef2f6;
                --muted: #9aa7b4;
                --border: #2e3742;
                --err-bg: #2f1517;
                --err-border: #e05252;
                --err-text: #f6a0a0;
            }
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 2rem 1rem;
            font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
        }
        main {
            max-width: 640px;
            margin: 0 auto;
        }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
        }
        .header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        h1 {
            font-size: 1.25rem;
            margin: 0;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.75rem;
            border-radius: 999px;
            font-size: 0.85rem;
            font-weight: 600;
            background: var(--err-bg);
            border: 1px solid var(--err-border);
            color: var(--err-text);
        }
        .banner {
            border-left: 4px solid var(--err-border);
            border-radius: 6px;
            padding: 0.9rem 1rem;
            margin-bottom: 1.25rem;
            background: var(--err-bg);
            color: var(--err-text);
        }
        .banner strong {
            display: block;
            margin-bottom: 0.2rem;
        }
        .actions {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border);
        }
        .link {
            color: var(--muted);
            text-decoration: none;
            font-size: 0.9rem;
        }
        .link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <main>
        <div class="card">
            <div class="header">
                <h1>Spotify Login</h1>
                <span class="badge">✕ Failure</span>
            </div>

            <div class="banner">
                <strong><?= escapeHtml($validationError['summary']) ?></strong>
                <span><?= escapeHtml($validationError['details']) ?></span>
            </div>

            <div class="actions">
                <a class="link" href="/">← Back to home</a>
            </div>
        </div>
    </main>
</body>
</html>
