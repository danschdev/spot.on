<?php

declare(strict_types=1);

namespace App\Spotify;

use JsonException;

/**
 * Handles Spotify access token retrieval via the Client Credentials flow.
 *
 * @see https://developer.spotify.com/documentation/web-api/tutorials/client-credentials-flow
 */
final class SpotifyTokenClient
{
    public const TOKEN_URL = 'https://accounts.spotify.com/api/token';
    public const PLACEHOLDER_CLIENT_ID = 'your_spotify_client_id';
    public const PLACEHOLDER_CLIENT_SECRET = 'your_spotify_client_secret';

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
    ) {
    }

    /**
     * Returns a failure result array when credentials are missing or still placeholders, or null when valid.
     *
     * @return array{
     *     ok: false,
     *     summary: string,
     *     details: string,
     *     http_status: null,
     *     duration_ms: null,
     *     token_type: null,
     *     expires_in: null,
     *     access_token: null
     * }|null
     */
    public static function validateCredentials(string $clientId, string $clientSecret, string $envFile): ?array
    {
        $missingKeys = [];
        $placeholderKeys = [];

        if ($clientId === '') {
            $missingKeys[] = 'SPOTIFY_CLIENT_ID';
        } elseif ($clientId === self::PLACEHOLDER_CLIENT_ID) {
            $placeholderKeys[] = 'SPOTIFY_CLIENT_ID';
        }

        if ($clientSecret === '') {
            $missingKeys[] = 'SPOTIFY_CLIENT_SECRET';
        } elseif ($clientSecret === self::PLACEHOLDER_CLIENT_SECRET) {
            $placeholderKeys[] = 'SPOTIFY_CLIENT_SECRET';
        }

        if ($missingKeys === [] && $placeholderKeys === []) {
            return null;
        }

        $problems = [];
        if ($missingKeys !== []) {
            $problems[] = 'Missing: ' . implode(', ', $missingKeys);
        }
        if ($placeholderKeys !== []) {
            $problems[] = 'Still using placeholder value: ' . implode(', ', $placeholderKeys);
        }

        return [
            'ok' => false,
            'summary' => 'Spotify credentials are not configured yet',
            'details' => implode('. ', $problems) . ". Update {$envFile} with your real values from the Spotify Developer Dashboard.",
            'http_status' => null,
            'duration_ms' => null,
            'token_type' => null,
            'expires_in' => null,
            'access_token' => null,
        ];
    }

    public static function maskToken(string $token): string
    {
        $length = strlen($token);
        if ($length <= 12) {
            return str_repeat('*', $length);
        }

        return substr($token, 0, 6) . '…' . substr($token, -4) . " ({$length} chars)";
    }

    /**
     * @return array{
     *     ok: bool,
     *     summary: string,
     *     details: string,
     *     http_status: int|null,
     *     duration_ms: int|null,
     *     token_type: string|null,
     *     expires_in: int|null,
     *     access_token: string|null
     * }
     */
    public function requestAccessToken(): array
    {
        $credentials = base64_encode($this->clientId . ':' . $this->clientSecret);
        $startTime = hrtime(true);

        $ch = curl_init(self::TOKEN_URL);
        if ($ch === false) {
            return $this->failure('Failed to initialize cURL', 'PHP could not create a cURL handle for the request.');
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
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'client_credentials',
            ]),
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

            return $this->failure("Spotify rejected the token request ({$error})", $description, $status, $durationMs);
        }

        $tokenType = isset($payload['token_type']) && is_string($payload['token_type']) ? $payload['token_type'] : 'Bearer';
        $expiresIn = isset($payload['expires_in']) && is_int($payload['expires_in']) ? $payload['expires_in'] : null;

        return [
            'ok' => true,
            'summary' => 'Access token received from Spotify',
            'details' => 'Your Client ID and Client Secret were accepted via the Client Credentials flow.',
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
            'token_type' => $tokenType,
            'expires_in' => $expiresIn,
            'access_token' => $payload['access_token'],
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
     *     access_token: null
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
        ];
    }
}
