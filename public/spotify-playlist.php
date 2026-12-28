<?php

declare(strict_types=1);

use App\Spotify\SpotifyOAuthClient;
use App\Spotify\SpotifyTokenClient;
use App\Spotify\SpotifyUserSession;

/** @var array{app_env: string, env_file: string} $config */
$config = require dirname(__DIR__) . '/src/bootstrap.php';

header('Cache-Control: no-store');

const SPOTIFY_API_BASE = 'https://api.spotify.com/v1';
const PLACEHOLDER_PLAYLIST_ID = 'your_spotify_playlist_id';

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Fetches a playlist from Spotify's Web API using a bearer access token.
 * Supports both the February 2026 schema (items.items[].item) and legacy schema (tracks.items[].track).
 *
 * @return array{
 *     ok: bool,
 *     summary: string,
 *     details: string,
 *     http_status: int|null,
 *     duration_ms: int|null,
 *     playlist_title: string|null,
 *     tracks: list<array{title: string, artists: string}>,
 *     items_missing: bool
 * }
 */
function fetchSpotifyPlaylist(string $accessToken, string $playlistId): array
{
    $url = SPOTIFY_API_BASE . '/playlists/' . rawurlencode($playlistId);
    $startTime = hrtime(true);

    $ch = curl_init($url);
    if ($ch === false) {
        return [
            'ok' => false,
            'summary' => 'Failed to initialize cURL',
            'details' => 'PHP could not create a cURL handle for the playlist request.',
            'http_status' => null,
            'duration_ms' => null,
            'playlist_title' => null,
            'tracks' => [],
            'items_missing' => false,
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
        ],
    ]);

    $rawBody = curl_exec($ch);
    $curlError = curl_error($ch);
    $curlErrno = curl_errno($ch);
    $httpStatus = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $durationMs = (int) round((hrtime(true) - $startTime) / 1_000_000);
    unset($ch);

    $status = $httpStatus > 0 ? $httpStatus : null;

    if ($rawBody === false || $curlErrno !== 0) {
        return [
            'ok' => false,
            'summary' => 'Network request to Spotify failed',
            'details' => $curlError !== '' ? $curlError : "cURL error #{$curlErrno}",
            'http_status' => $status,
            'duration_ms' => $durationMs,
            'playlist_title' => null,
            'tracks' => [],
            'items_missing' => false,
        ];
    }

    try {
        /** @var mixed $payload */
        $payload = json_decode((string) $rawBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        return [
            'ok' => false,
            'summary' => 'Spotify returned invalid JSON',
            'details' => $e->getMessage(),
            'http_status' => $status,
            'duration_ms' => $durationMs,
            'playlist_title' => null,
            'tracks' => [],
            'items_missing' => false,
        ];
    }

    if (!is_array($payload)) {
        return [
            'ok' => false,
            'summary' => 'Unexpected response format from Spotify',
            'details' => 'Expected a JSON object response.',
            'http_status' => $status,
            'duration_ms' => $durationMs,
            'playlist_title' => null,
            'tracks' => [],
            'items_missing' => false,
        ];
    }

    if ($httpStatus !== 200) {
        $errorMessage = 'Spotify could not return the requested playlist.';
        if (isset($payload['error']['message']) && is_string($payload['error']['message'])) {
            $errorMessage = $payload['error']['message'];
        } elseif (isset($payload['error']) && is_string($payload['error'])) {
            $errorMessage = $payload['error'];
        }

        if (in_array($httpStatus, [401, 403], true)) {
            $errorMessage .= ' Note: Under Spotify\'s February 2026 Web API rules, Client Credentials tokens cannot read playlist items on Development Mode apps — user OAuth is required for playlists owned or collaborated on by the user.';
        }

        return [
            'ok' => false,
            'summary' => 'Spotify rejected the playlist request',
            'details' => $errorMessage,
            'http_status' => $status,
            'duration_ms' => $durationMs,
            'playlist_title' => null,
            'tracks' => [],
            'items_missing' => false,
        ];
    }

    $playlistTitle = isset($payload['name']) && is_string($payload['name']) ? $payload['name'] : '(Untitled playlist)';

    $itemContainer = null;
    if (isset($payload['items']) && is_array($payload['items'])) {
        $itemContainer = $payload['items'];
    } elseif (isset($payload['tracks']) && is_array($payload['tracks'])) {
        $itemContainer = $payload['tracks'];
    }

    $rows = ($itemContainer !== null && isset($itemContainer['items']) && is_array($itemContainer['items']))
        ? $itemContainer['items']
        : null;

    if ($rows === null) {
        return [
            'ok' => true,
            'summary' => 'Playlist metadata loaded, but items were omitted',
            'details' => 'Spotify returned the playlist title without a track list. Under Spotify\'s 2026 API rules, playlist items may require user OAuth and are restricted on Spotify-owned editorial playlists.',
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
            'playlist_title' => $playlistTitle,
            'tracks' => [],
            'items_missing' => true,
        ];
    }

    $tracks = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $entry = $row['item'] ?? $row['track'] ?? null;
        if (!is_array($entry)) {
            continue;
        }

        $title = isset($entry['name']) && is_string($entry['name']) ? $entry['name'] : '(Unknown title)';

        $artistNames = [];
        if (isset($entry['artists']) && is_array($entry['artists'])) {
            foreach ($entry['artists'] as $artist) {
                if (is_array($artist) && isset($artist['name']) && is_string($artist['name']) && $artist['name'] !== '') {
                    $artistNames[] = $artist['name'];
                }
            }
        } elseif (isset($entry['show']['name']) && is_string($entry['show']['name']) && $entry['show']['name'] !== '') {
            $artistNames[] = $entry['show']['name'];
        }

        $tracks[] = [
            'title' => $title,
            'artists' => $artistNames !== [] ? implode(', ', $artistNames) : '—',
        ];
    }

    $count = count($tracks);

    return [
        'ok' => true,
        'summary' => "Loaded {$count} " . ($count === 1 ? 'track' : 'tracks') . ' from Spotify',
        'details' => "Playlist \"{$playlistTitle}\" retrieved successfully.",
        'http_status' => $httpStatus,
        'duration_ms' => $durationMs,
        'playlist_title' => $playlistTitle,
        'tracks' => $tracks,
        'items_missing' => false,
    ];
}

$clientId = envValue('SPOTIFY_CLIENT_ID');
$clientSecret = envValue('SPOTIFY_CLIENT_SECRET');
$playlistId = envValue('SPOTIFY_PLAYLIST_ID');

$endpoint = 'GET ' . SPOTIFY_API_BASE . '/playlists/' . ($playlistId !== '' ? $playlistId : '{SPOTIFY_PLAYLIST_ID}');
$result = null;
$authFlowLabel = 'authorization_code (session)';
$needsLogin = false;

$validationError = SpotifyTokenClient::validateCredentials($clientId, $clientSecret, $config['env_file']);
if ($validationError !== null) {
    $result = [
        'ok' => false,
        'summary' => $validationError['summary'],
        'details' => $validationError['details'],
        'http_status' => null,
        'duration_ms' => null,
        'playlist_title' => null,
        'tracks' => [],
        'items_missing' => false,
    ];
} elseif ($playlistId === '' || $playlistId === PLACEHOLDER_PLAYLIST_ID) {
    $problem = $playlistId === ''
        ? 'Missing: SPOTIFY_PLAYLIST_ID.'
        : 'Still using placeholder value: SPOTIFY_PLAYLIST_ID.';

    $result = [
        'ok' => false,
        'summary' => 'Playlist ID is not configured yet',
        'details' => "{$problem} Update {$config['env_file']} with a Spotify playlist ID.",
        'http_status' => null,
        'duration_ms' => null,
        'playlist_title' => null,
        'tracks' => [],
        'items_missing' => false,
    ];
} else {
    $oauthClient = new SpotifyOAuthClient($clientId, $clientSecret);
    $tokenResult = SpotifyUserSession::getValidAccessToken($oauthClient);
    if (!$tokenResult['ok'] || $tokenResult['access_token'] === null) {
        $needsLogin = true;
        $result = [
            'ok' => false,
            'summary' => $tokenResult['summary'],
            'details' => $tokenResult['details'],
            'http_status' => $tokenResult['http_status'],
            'duration_ms' => $tokenResult['duration_ms'],
            'playlist_title' => null,
            'tracks' => [],
            'items_missing' => false,
        ];
    } else {
        if ($tokenResult['refreshed']) {
            $authFlowLabel = 'authorization_code (refreshed)';
        }
        $result = fetchSpotifyPlaylist($tokenResult['access_token'], $playlistId);
    }
}

$isOk = $result['ok'];
$badgeLabel = $isOk ? 'Success' : 'Failure';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Spotify Playlist Test — spot.on</title>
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
            max-width: 720px;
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
        h2 {
            font-size: 1.1rem;
            margin: 1.25rem 0 0.75rem;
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
            gap: 0.45rem 1.25rem;
            margin: 0;
            font-size: 0.92rem;
        }
        dt {
            color: var(--muted);
            font-weight: 500;
        }
        dd {
            margin: 0;
            word-break: break-word;
            font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
            font-size: 0.86rem;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.92rem;
        }
        th,
        td {
            text-align: left;
            padding: 0.55rem 0.5rem;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }
        th {
            color: var(--muted);
            font-weight: 600;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        td.num {
            width: 2.5rem;
            color: var(--muted);
        }
        .empty {
            color: var(--muted);
            font-size: 0.92rem;
            margin: 0.5rem 0 0;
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
                <h1>Spotify Playlist Test</h1>
                <span class="badge <?= $isOk ? 'ok' : 'err' ?>"><?= $isOk ? '✓' : '✕' ?> <?= escapeHtml($badgeLabel) ?></span>
            </div>

            <div class="banner <?= $isOk ? 'ok' : 'err' ?>">
                <strong><?= escapeHtml($result['summary']) ?></strong>
                <span><?= escapeHtml($result['details']) ?></span>
            </div>

            <dl>
                <dt>Endpoint</dt>
                <dd><?= escapeHtml($endpoint) ?></dd>

                <dt>Flow</dt>
                <dd><?= escapeHtml($authFlowLabel) ?></dd>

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
            </dl>

            <?php if ($isOk && $result['playlist_title'] !== null): ?>
                <h2><?= escapeHtml($result['playlist_title']) ?></h2>

                <?php if ($result['tracks'] !== []): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Song</th>
                                <th>Artist(s)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($result['tracks'] as $index => $track): ?>
                                <tr>
                                    <td class="num"><?= $index + 1 ?></td>
                                    <td><?= escapeHtml($track['title']) ?></td>
                                    <td><?= escapeHtml($track['artists']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php elseif (!$result['items_missing']): ?>
                    <p class="empty">This playlist contains no tracks.</p>
                <?php endif; ?>
            <?php endif; ?>

            <div class="actions">
                <?php if ($needsLogin): ?>
                    <a class="btn" href="/spotify-login.php">Log in with Spotify</a>
                <?php else: ?>
                    <a class="btn" href="/spotify-playlist.php">Reload playlist</a>
                    <a class="link" href="/spotify-logout.php">Log out</a>
                <?php endif; ?>
                <a class="link" href="/spotify-test.php">Token test →</a>
                <a class="link" href="/">← Back to home</a>
            </div>
        </div>
    </main>
</body>
</html>
