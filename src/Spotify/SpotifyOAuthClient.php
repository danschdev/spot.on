<?php

declare(strict_types=1);

namespace App\Spotify;

use JsonException;

/**
 * Handles Spotify User OAuth via the Authorization Code flow.
 *
 * @see https://developer.spotify.com/documentation/web-api/tutorials/code-flow
 */
final class SpotifyOAuthClient
{
    public const AUTHORIZE_URL = 'https://accounts.spotify.com/authorize';
    public const TOKEN_URL = SpotifyTokenClient::TOKEN_URL;

    /**
     * Scopes required for reading private/collaborative playlists and creating/modifying playlists.
     *
     * @var list<string>
     */
    public const DEFAULT_SCOPES = [
        'playlist-read-private',
        'playlist-read-collaborative',
        'playlist-modify-private',
        'playlist-modify-public',
    ];

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
    ) {
    }

    /**
     * Validates Client ID, Client Secret, and Redirect URI for Authorization Code OAuth.
     *
     * @return array{
     *     ok: false,
     *     summary: string,
     *     details: string,
     *     http_status: null,
     *     duration_ms: null,
     *     token_type: null,
     *     expires_in: null,
     *     access_token: null,
     *     refresh_token: null,
     *     scope: null
     * }|null
     */
    public static function validateOAuthConfig(
        string $clientId,
        string $clientSecret,
        string $redirectUri,
        string $envFile,
    ): ?array {
        $credentialError = SpotifyTokenClient::validateCredentials($clientId, $clientSecret, $envFile);
        if ($credentialError !== null) {
            return [
                'ok' => false,
                'summary' => $credentialError['summary'],
                'details' => $credentialError['details'],
                'http_status' => null,
                'duration_ms' => null,
                'token_type' => null,
                'expires_in' => null,
                'access_token' => null,
                'refresh_token' => null,
                'scope' => null,
            ];
        }

        if ($redirectUri === '') {
            return [
                'ok' => false,
                'summary' => 'Spotify redirect URI is not configured yet',
                'details' => "Missing: SPOTIFY_REDIRECT_URI. Update {$envFile} with your callback URL (e.g. http://127.0.0.1:8080/spotify-callback.php).",
                'http_status' => null,
                'duration_ms' => null,
                'token_type' => null,
                'expires_in' => null,
                'access_token' => null,
                'refresh_token' => null,
                'scope' => null,
            ];
        }

        if (filter_var($redirectUri, FILTER_VALIDATE_URL) === false) {
            return [
                'ok' => false,
                'summary' => 'Spotify redirect URI is invalid',
                'details' => "SPOTIFY_REDIRECT_URI in {$envFile} must be a valid URL (e.g. http://127.0.0.1:8080/spotify-callback.php).",
                'http_status' => null,
                'duration_ms' => null,
                'token_type' => null,
                'expires_in' => null,
                'access_token' => null,
                'refresh_token' => null,
                'scope' => null,
            ];
        }

        return null;
    }

    /**
     * Builds the Spotify authorization URL to redirect the user to.
     *
     * @param list<string> $scopes
     */
    public function buildAuthorizeUrl(
        string $redirectUri,
        string $state,
        array $scopes = self::DEFAULT_SCOPES,
        bool $showDialog = false,
    ): string {
        $params = [
            'client_id' => $this->clientId,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ];

        if ($scopes !== []) {
            $params['scope'] = implode(' ', $scopes);
        }

        if ($showDialog) {
            $params['show_dialog'] = 'true';
        }

        return self::AUTHORIZE_URL . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchanges an authorization code from the callback for an access and refresh token.
     *
     * @return array{
     *     ok: bool,
     *     summary: string,
     *     details: string,
     *     http_status: int|null,
     *     duration_ms: int|null,
     *     token_type: string|null,
     *     expires_in: int|null,
     *     access_token: string|null,
     *     refresh_token: string|null,
     *     scope: string|null
     * }
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        return $this->requestToken(
            [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
            ],
            'Spotify login successful',
            'Authorization code exchanged for user access and refresh tokens.',
        );
    }

    /**
     * Refreshes an expired user access token using a stored refresh token.
     *
     * @return array{
     *     ok: bool,
     *     summary: string,
     *     details: string,
     *     http_status: int|null,
     *     duration_ms: int|null,
     *     token_type: string|null,
     *     expires_in: int|null,
     *     access_token: string|null,
     *     refresh_token: string|null,
     *     scope: string|null
     * }
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        return $this->requestToken(
            [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ],
            'Spotify access token refreshed',
            'User access token was renewed via refresh token.',
        );
    }

    /**
     * @param array<string, string> $postParams
     * @return array{
     *     ok: bool,
     *     summary: string,
     *     details: string,
     *     http_status: int|null,
     *     duration_ms: int|null,
     *     token_type: string|null,
     *     expires_in: int|null,
     *     access_token: string|null,
     *     refresh_token: string|null,
     *     scope: string|null
     * }
     */
    private function requestToken(array $postParams, string $successSummary, string $successDetails): array
    {
        $credentials = base64_encode($this->clientId . ':' . $this->clientSecret);
        $startTime = hrtime(true);

        $ch = curl_init(self::TOKEN_URL);
        if ($ch === false) {
            return $this->failure('Failed to initialize cURL', 'PHP could not create a cURL handle for the OAuth token request.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Authorization: Basic ' . $credentials,
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_POSTFIELDS => http_build_query($postParams),
        ]);

        $rawBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $curlErrno = curl_errno($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $durationMs = (int) round((hrtime(true) - $startTime) / 1_000_000);
        unset($ch);

        $status = $httpStatus > 0 ? $httpStatus : null;

        if ($rawBody === false || $curlErrno !== 0) {
            return $this->failure(
                'Network request to Spotify failed',
                $curlError !== '' ? $curlError : "cURL error #{$curlErrno}",
                $status,
                $durationMs,
            );
        }

        try {
            /** @var mixed $payload */
            $payload = json_decode((string) $rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            return $this->failure('Spotify returned invalid JSON', $e->getMessage(), $status, $durationMs);
        }

        if (!is_array($payload)) {
            return $this->failure('Unexpected response format from Spotify', 'Expected a JSON object response.', $status, $durationMs);
        }

        if ($httpStatus !== 200 || !isset($payload['access_token']) || !is_string($payload['access_token'])) {
            $error = isset($payload['error']) && is_string($payload['error']) ? $payload['error'] : 'unknown_error';
            $description = isset($payload['error_description']) && is_string($payload['error_description'])
                ? $payload['error_description']
                : 'Spotify did not return an access token.';

            return $this->failure("Spotify rejected the OAuth token request ({$error})", $description, $status, $durationMs);
        }

        $tokenType = isset($payload['token_type']) && is_string($payload['token_type']) ? $payload['token_type'] : 'Bearer';
        $expiresIn = isset($payload['expires_in']) && is_int($payload['expires_in']) ? $payload['expires_in'] : null;
        $refreshToken = isset($payload['refresh_token']) && is_string($payload['refresh_token']) && $payload['refresh_token'] !== ''
            ? $payload['refresh_token']
            : null;
        $scope = isset($payload['scope']) && is_string($payload['scope']) ? $payload['scope'] : null;

        return [
            'ok' => true,
            'summary' => $successSummary,
            'details' => $successDetails,
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
            'token_type' => $tokenType,
            'expires_in' => $expiresIn,
            'access_token' => $payload['access_token'],
            'refresh_token' => $refreshToken,
            'scope' => $scope,
        ];
    }

    /**
     * @return array{
     *     ok: false,
     *     summary: string,
     *     details: string,
     *     http_status: int|null,
     *     duration_ms: int|null,
     *     token_type: null,
     *     expires_in: null,
     *     access_token: null,
     *     refresh_token: null,
     *     scope: null
     * }
     */
    private function failure(string $summary, string $details, ?int $httpStatus = null, ?int $durationMs = null): array
    {
        return [
            'ok' => false,
            'summary' => $summary,
            'details' => $details,
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
            'token_type' => null,
            'expires_in' => null,
            'access_token' => null,
            'refresh_token' => null,
            'scope' => null,
        ];
    }
}
