<?php

declare(strict_types=1);

namespace App\Spotify;

/**
 * Manages Spotify user OAuth tokens and CSRF state in the native PHP session.
 */
final class SpotifyUserSession
{
    private const SESSION_TOKEN_KEY = 'spotify_oauth';
    private const SESSION_STATE_KEY = 'spotify_oauth_state';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) === '443')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null) === 'https');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    public static function createState(): string
    {
        self::start();
        $state = bin2hex(random_bytes(16));
        $_SESSION[self::SESSION_STATE_KEY] = $state;

        return $state;
    }

    public static function consumeAndVerifyState(string $state): bool
    {
        self::start();
        $expected = $_SESSION[self::SESSION_STATE_KEY] ?? null;
        unset($_SESSION[self::SESSION_STATE_KEY]);

        return is_string($expected) && $expected !== '' && $state !== '' && hash_equals($expected, $state);
    }

    public static function storeTokens(
        string $accessToken,
        ?string $refreshToken,
        ?int $expiresIn,
        ?string $scope = null,
    ): void {
        self::start();

        $existing = self::getTokenInfo();
        $resolvedRefreshToken = $refreshToken ?? ($existing['refresh_token'] ?? null);
        $resolvedScope = $scope ?? ($existing['scope'] ?? null);

        $_SESSION[self::SESSION_TOKEN_KEY] = [
            'access_token' => $accessToken,
            'refresh_token' => $resolvedRefreshToken,
            'expires_at' => $expiresIn !== null ? time() + $expiresIn : null,
            'scope' => $resolvedScope,
            'updated_at' => time(),
        ];
    }

    public static function isLoggedIn(): bool
    {
        return self::getTokenInfo() !== null;
    }

    /**
     * @return array{
     *     access_token: string,
     *     refresh_token: string|null,
     *     expires_at: int|null,
     *     scope: string|null,
     *     updated_at: int
     * }|null
     */
    public static function getTokenInfo(): ?array
    {
        self::start();
        $data = $_SESSION[self::SESSION_TOKEN_KEY] ?? null;

        if (!is_array($data) || !isset($data['access_token']) || !is_string($data['access_token']) || $data['access_token'] === '') {
            return null;
        }

        return [
            'access_token' => $data['access_token'],
            'refresh_token' => isset($data['refresh_token']) && is_string($data['refresh_token']) && $data['refresh_token'] !== ''
                ? $data['refresh_token']
                : null,
            'expires_at' => isset($data['expires_at']) && is_int($data['expires_at']) ? $data['expires_at'] : null,
            'scope' => isset($data['scope']) && is_string($data['scope']) ? $data['scope'] : null,
            'updated_at' => isset($data['updated_at']) && is_int($data['updated_at']) ? $data['updated_at'] : time(),
        ];
    }

    public static function clear(): void
    {
        self::start();
        unset($_SESSION[self::SESSION_TOKEN_KEY], $_SESSION[self::SESSION_STATE_KEY]);
    }

    /**
     * Returns a valid user access token from the session, refreshing it automatically if expired.
     *
     * @return array{
     *     ok: bool,
     *     access_token: string|null,
     *     refreshed: bool,
     *     summary: string,
     *     details: string,
     *     http_status: int|null,
     *     duration_ms: int|null
     * }
     */
    public static function getValidAccessToken(SpotifyOAuthClient $oauthClient, int $leewaySeconds = 60): array
    {
        $tokenInfo = self::getTokenInfo();
        if ($tokenInfo === null) {
            return [
                'ok' => false,
                'access_token' => null,
                'refreshed' => false,
                'summary' => 'Spotify user login required',
                'details' => 'Log in with your Spotify account to read private playlists and perform user-scoped API requests.',
                'http_status' => null,
                'duration_ms' => null,
            ];
        }

        $expiresAt = $tokenInfo['expires_at'];
        if ($expiresAt === null || ($expiresAt - $leewaySeconds) > time()) {
            return [
                'ok' => true,
                'access_token' => $tokenInfo['access_token'],
                'refreshed' => false,
                'summary' => 'Using active Spotify user session',
                'details' => 'Access token is valid.',
                'http_status' => null,
                'duration_ms' => null,
            ];
        }

        if ($tokenInfo['refresh_token'] === null) {
            self::clear();

            return [
                'ok' => false,
                'access_token' => null,
                'refreshed' => false,
                'summary' => 'Spotify session expired',
                'details' => 'The access token expired and no refresh token is available. Please log in again.',
                'http_status' => null,
                'duration_ms' => null,
            ];
        }

        $refreshResult = $oauthClient->refreshAccessToken($tokenInfo['refresh_token']);
        if (!$refreshResult['ok'] || $refreshResult['access_token'] === null) {
            if (in_array($refreshResult['http_status'], [400, 401], true)) {
                self::clear();
            }

            return [
                'ok' => false,
                'access_token' => null,
                'refreshed' => false,
                'summary' => $refreshResult['summary'],
                'details' => $refreshResult['details'],
                'http_status' => $refreshResult['http_status'],
                'duration_ms' => $refreshResult['duration_ms'],
            ];
        }

        self::storeTokens(
            $refreshResult['access_token'],
            $refreshResult['refresh_token'],
            $refreshResult['expires_in'],
            $refreshResult['scope'],
        );

        return [
            'ok' => true,
            'access_token' => $refreshResult['access_token'],
            'refreshed' => true,
            'summary' => $refreshResult['summary'],
            'details' => $refreshResult['details'],
            'http_status' => $refreshResult['http_status'],
            'duration_ms' => $refreshResult['duration_ms'],
        ];
    }
}
