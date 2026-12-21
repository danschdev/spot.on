<?php

declare(strict_types=1);

use App\Spotify\SpotifyOAuthClient;
use App\Spotify\SpotifyTokenClient;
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

$result = SpotifyOAuthClient::validateOAuthConfig(
    $clientId,
    $clientSecret,
    $redirectUri,
    $config['env_file'],
);

if ($result === null) {
    $oauthError = isset($_GET['error']) && is_string($_GET['error']) ? trim($_GET['error']) : '';
    $code = isset($_GET['code']) && is_string($_GET['code']) ? trim($_GET['code']) : '';
    $state = isset($_GET['state']) && is_string($_GET['state']) ? trim($_GET['state']) : '';

    if ($oauthError !== '') {
        SpotifyUserSession::consumeAndVerifyState($state);
        $result = [
            'ok' => false,
            'summary' => 'Spotify authorization was denied or cancelled',
            'details' => "Spotify returned error: {$oauthError}.",
            'http_status' => null,
            'duration_ms' => null,
            'token_type' => null,
            'expires_in' => null,
            'access_token' => null,
            'refresh_token' => null,
            'scope' => null,
        ];
    } elseif (!SpotifyUserSession::consumeAndVerifyState($state)) {
        $result = [
            'ok' => false,
            'summary' => 'Invalid or missing OAuth state',
            'details' => 'The session state could not be verified. Make sure you open the app via the same host as SPOTIFY_REDIRECT_URI (e.g. http://127.0.0.1:8080) and try logging in again.',
            'http_status' => null,
            'duration_ms' => null,
            'token_type' => null,
            'expires_in' => null,
            'access_token' => null,
            'refresh_token' => null,
            'scope' => null,
        ];
    } elseif ($code === '') {
        $result = [
            'ok' => false,
            'summary' => 'Missing authorization code',
            'details' => 'Spotify did not include an authorization code in the callback request.',
            'http_status' => null,
            'duration_ms' => null,
            'token_type' => null,
            'expires_in' => null,
            'access_token' => null,
            'refresh_token' => null,
            'scope' => null,
        ];
    } else {
        $result = (new SpotifyOAuthClient($clientId, $clientSecret))->exchangeCode($code, $redirectUri);
        if ($result['ok'] && $result['access_token'] !== null) {
            SpotifyUserSession::storeTokens(
                $result['access_token'],
                $result['refresh_token'],
                $result['expires_in'],
                $result['scope'],
            );
        }
    }
}

$isOk = $result['ok'];
$badgeLabel = $isOk ? 'Success' : 'Failure';
$tokenPreview = $isOk && $result['access_token'] !== null
    ? SpotifyTokenClient::maskToken($result['access_token'])
    : null;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Spotify OAuth Callback — spot.on</title>
    <style>
        :root {
            color-scheme: light dark;
            --bg: #f5f7fa;
            --surface: #ffffff;
            --text: #182026;
            --muted: #5c6b7a;
            --border: #dde3ea;
            --ok-bg: #e6f6ec;
            --ok-border: #1e9e54;
            --ok-text: #126134;
            --err-bg: #fdecec;
            --err-border: #d93838;
            --err-text: #8c1d1d;
            --accent: #1db954;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #111418;
                --surface: #1b2026;
                --text: #eef2f6;
                --muted: #9aa7b4;
                --border: #2e3742;
                --ok-bg: #12291c;
                --ok-border: #27c067;
                --ok-text: #86e8ac;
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
            border: 1px solid transparent;
        }
        .badge.ok {
            background: var(--ok-bg);
            border-color: var(--ok-border);
            color: var(--ok-text);
        }
        .badge.err {
            background: var(--err-bg);
            border-color: var(--err-border);
            color: var(--err-text);
        }
        .banner {
            border-left: 4px solid;
            border-radius: 6px;
            padding: 0.9rem 1rem;
            margin-bottom: 1.25rem;
        }
        .banner.ok {
            background: var(--ok-bg);
            border-color: var(--ok-border);
            color: var(--ok-text);
        }
        .banner.err {
            background: var(--err-bg);
            border-color: var(--err-border);
            color: var(--err-text);
        }
        .banner strong {
            display: block;
            margin-bottom: 0.2rem;
        }
        dl {
            display: grid;
            grid-template-columns: max-content 1fr;
            gap: 0.5rem 1.25rem;
            margin: 0;
            font-size: 0.95rem;
        }
        dt {
            color: var(--muted);
            font-weight: 500;
        }
        dd {
            margin: 0;
            word-break: break-word;
            font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
            font-size: 0.88rem;
        }
        .actions {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border);
        }
        .btn {
            display: inline-block;
            padding: 0.45rem 0.9rem;
            border-radius: 6px;
            background: var(--accent);
            color: #0b1910;
            font-weight: 600;
            text-decoration: none;
            font-size: 0.9rem;
        }
        .btn:hover {
            filter: brightness(1.05);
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
                <h1>Spotify OAuth Callback</h1>
                <span class="badge <?= $isOk ? 'ok' : 'err' ?>"><?= $isOk ? '✓' : '✕' ?> <?= escapeHtml($badgeLabel) ?></span>
            </div>

            <div class="banner <?= $isOk ? 'ok' : 'err' ?>">
                <strong><?= escapeHtml($result['summary']) ?></strong>
                <span><?= escapeHtml($result['details']) ?></span>
            </div>

            <dl>
                <dt>Flow</dt>
                <dd>authorization_code</dd>

                <dt>Environment</dt>
                <dd><?= escapeHtml($config['app_env']) ?> (<?= escapeHtml($config['env_file']) ?>)</dd>

                <?php if ($result['http_status'] !== null): ?>
                    <dt>HTTP Status</dt>
                    <dd><?= escapeHtml((string) $result['http_status']) ?></dd>
                <?php endif; ?>

                <?php if ($result['duration_ms'] !== null): ?>
                    <dt>Response Time</dt>
                    <dd><?= escapeHtml((string) $result['duration_ms']) ?> ms</dd>
                <?php endif; ?>

                <?php if ($isOk && $result['expires_in'] !== null): ?>
                    <dt>Expires In</dt>
                    <dd><?= escapeHtml((string) $result['expires_in']) ?> s (<?= escapeHtml((string) round($result['expires_in'] / 60)) ?> min)</dd>
                <?php endif; ?>

                <?php if ($tokenPreview !== null): ?>
                    <dt>Access Token</dt>
                    <dd><?= escapeHtml($tokenPreview) ?></dd>
                <?php endif; ?>

                <?php if ($isOk): ?>
                    <dt>Refresh Token</dt>
                    <dd><?= $result['refresh_token'] !== null ? 'Stored in session' : 'Not provided' ?></dd>
                <?php endif; ?>

                <?php if ($isOk && $result['scope'] !== null): ?>
                    <dt>Granted Scopes</dt>
                    <dd><?= escapeHtml($result['scope']) ?></dd>
                <?php endif; ?>
            </dl>

            <div class="actions">
                <?php if ($isOk): ?>
                    <a class="btn" href="/spotify-playlist.php">Open playlist test</a>
                <?php else: ?>
                    <a class="btn" href="/spotify-login.php">Try login again</a>
                <?php endif; ?>
                <a class="link" href="/">← Back to home</a>
            </div>
        </div>
    </main>
</body>
</html>
