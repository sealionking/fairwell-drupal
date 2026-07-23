<?php

namespace Drupal\ragflow_auth;

use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

class RagflowClient {
  protected Client $httpClient;
  protected ConfigFactoryInterface $configFactory;
  protected ?string $baseUrl = null;
  protected ?string $apiToken = null;
  protected ?string $jwtSecret = null;
  protected int $cacheTtl = 3600;
  protected array $cache = [];
  protected array $cacheTimes = [];

  public function __construct(Client $httpClient, ConfigFactoryInterface $configFactory) {
    $this->httpClient = $httpClient;
    $this->configFactory = $configFactory;
  }

  protected function getConfig(string $key, mixed $default = null): mixed {
    $config = $this->configFactory->get('ragflow_auth.settings');
    return $config->get($key) ?? $default;
  }

  protected function getBaseUrl(): string {
    if ($this->baseUrl === null) {
      $this->baseUrl = rtrim($this->getConfig('base_url', 'http://localhost:9380'), '/');
    }
    return $this->baseUrl;
  }

  protected function getApiToken(): string {
    if ($this->apiToken === null) {
      $this->apiToken = $this->getConfig('api_token', '') ?: '';
    }
    return $this->apiToken;
  }

  protected function getJwtSecret(): string {
    if ($this->jwtSecret === null) {
      $this->jwtSecret = $this->getConfig('jwt_secret', '') ?: $this->fetchJwtSecret();
    }
    return $this->jwtSecret;
  }

  public function login(string $username, string $password): ?array {
    try {
      $response = $this->httpClient->post($this->getBaseUrl() . '/api/v1/user/login', [
        'json' => [
          'username' => $username,
          'password' => $password,
        ],
        'timeout' => 10.0,
      ]);
      $data = json_decode($response->getBody()->getContents(), true);
      if (isset($data['data']['access_token'])) {
        return [
          'token' => $data['data']['access_token'],
          'refresh_token' => $data['data']['refresh_token'] ?? null,
          'expires_in' => $data['data']['expires_in'] ?? 86400,
        ];
      }
    } catch (RequestException $e) {
      return null;
    }
    return null;
  }

  public function verifyToken(string $token): ?array {
    $cacheKey = 'token_' . md5($token);
    $now = time();

    if (isset($this->cache[$cacheKey]) && isset($this->cacheTimes[$cacheKey])) {
      if (($now - $this->cacheTimes[$cacheKey]) < $this->cacheTtl) {
        return $this->cache[$cacheKey];
      }
    }

    $userData = $this->verifyTokenLocally($token);
    if ($userData) {
      $this->cache[$cacheKey] = $userData;
      $this->cacheTimes[$cacheKey] = $now;
      return $userData;
    }

    $userData = $this->verifyTokenRemotely($token);
    if ($userData) {
      $this->cache[$cacheKey] = $userData;
      $this->cacheTimes[$cacheKey] = $now;
    }

    return $userData;
  }

  protected function verifyTokenLocally(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;

    [$h64, $p64, $s64] = $parts;
    $header = json_decode($this->b64Decode($h64), true);
    $payload = json_decode($this->b64Decode($p64), true);
    $sig = $this->b64Decode($s64);

    if (!$header || !$payload) return null;

    $alg = $header['alg'] ?? '';
    $now = time();

    if (($payload['exp'] ?? 0) < $now) return null;
    if (isset($payload['nbf']) && $payload['nbf'] > $now) return null;

    if ($alg === 'HS256') {
      $secret = $this->getJwtSecret();
      if ($secret) {
        $expectedSig = hash_hmac('sha256', "$h64.$p64", $secret, true);
        if (hash_equals($expectedSig, $sig)) {
          return $payload;
        }
      }
    }

    $sharedSecret = $this->getConfig('shared_secret', '');
    if ($sharedSecret && $alg === 'HS256') {
      $expectedSig = hash_hmac('sha256', "$h64.$p64", $sharedSecret, true);
      if (hash_equals($expectedSig, $sig)) {
        return $payload;
      }
    }

    return null;
  }

  protected function verifyTokenRemotely(string $token): ?array {
    $apiToken = $this->getApiToken();
    if (!$apiToken) return null;

    try {
      $response = $this->httpClient->post($this->getBaseUrl() . '/api/v1/user/verify', [
        'headers' => [
          'Authorization' => 'Bearer ' . $apiToken,
          'Content-Type' => 'application/json',
        ],
        'json' => ['token' => $token],
        'timeout' => 5.0,
      ]);
      $data = json_decode($response->getBody()->getContents(), true);
      if (isset($data['data']['valid']) && $data['data']['valid']) {
        return $data['data']['user'] ?? null;
      }
    } catch (RequestException $e) {
      return null;
    }
    return null;
  }

  public function refreshToken(string $refreshToken): ?array {
    try {
      $response = $this->httpClient->post($this->getBaseUrl() . '/api/v1/user/refresh', [
        'json' => ['refresh_token' => $refreshToken],
        'timeout' => 10.0,
      ]);
      $data = json_decode($response->getBody()->getContents(), true);
      if (isset($data['data']['access_token'])) {
        return [
          'token' => $data['data']['access_token'],
          'refresh_token' => $data['data']['refresh_token'] ?? $refreshToken,
          'expires_in' => $data['data']['expires_in'] ?? 86400,
        ];
      }
    } catch (RequestException $e) {
      return null;
    }
    return null;
  }

  public function getUserProfile(string $token): ?array {
    try {
      $response = $this->httpClient->get($this->getBaseUrl() . '/api/v1/user/profile', [
        'headers' => [
          'Authorization' => 'Bearer ' . $token,
          'Content-Type' => 'application/json',
        ],
        'timeout' => 5.0,
      ]);
      $data = json_decode($response->getBody()->getContents(), true);
      return $data['data'] ?? null;
    } catch (RequestException $e) {
      return null;
    }
  }

  public function getLoginUrl(string $redirectUri = ''): string {
    $clientId = $this->getConfig('client_id', '');
    $baseUrl = $this->getBaseUrl();
    $redirectUri = urlencode($redirectUri ?: $this->getConfig('default_redirect', '/'));

    return $baseUrl . '/api/v1/user/oauth/authorize?client_id=' . urlencode($clientId) . '&redirect_uri=' . $redirectUri . '&response_type=code&scope=openid';
  }

  public function handleOAuthCallback(string $code, string $redirectUri = ''): ?array {
    try {
      $response = $this->httpClient->post($this->getBaseUrl() . '/api/v1/user/oauth/token', [
        'json' => [
          'code' => $code,
          'client_id' => $this->getConfig('client_id', ''),
          'client_secret' => $this->getConfig('client_secret', ''),
          'redirect_uri' => $redirectUri ?: $this->getConfig('default_redirect', ''),
          'grant_type' => 'authorization_code',
        ],
        'timeout' => 10.0,
      ]);
      $data = json_decode($response->getBody()->getContents(), true);
      if (isset($data['data']['access_token'])) {
        return [
          'token' => $data['data']['access_token'],
          'refresh_token' => $data['data']['refresh_token'] ?? null,
          'expires_in' => $data['data']['expires_in'] ?? 86400,
        ];
      }
    } catch (RequestException $e) {
      return null;
    }
    return null;
  }

  protected function fetchJwtSecret(): ?string {
    $apiToken = $this->getApiToken();
    if (!$apiToken) return null;

    try {
      $response = $this->httpClient->get($this->getBaseUrl() . '/api/v1/user/jwt_secret', [
        'headers' => [
          'Authorization' => 'Bearer ' . $apiToken,
          'Content-Type' => 'application/json',
        ],
        'timeout' => 5.0,
      ]);
      $data = json_decode($response->getBody()->getContents(), true);
      if (isset($data['data']['secret'])) {
        $this->jwtSecret = $data['data']['secret'];
        return $this->jwtSecret;
      }
    } catch (RequestException $e) {
      return null;
    }
    return null;
  }

  public function clearCache(string $token = null): void {
    if ($token) {
      $cacheKey = 'token_' . md5($token);
      unset($this->cache[$cacheKey], $this->cacheTimes[$cacheKey]);
    } else {
      $this->cache = [];
      $this->cacheTimes = [];
    }
  }

  protected function b64Decode(string $s): string {
    return base64_decode(strtr($s, '-_', '+/'));
  }
}
