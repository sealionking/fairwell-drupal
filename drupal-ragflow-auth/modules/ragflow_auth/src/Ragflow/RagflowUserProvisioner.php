<?php

namespace Drupal\ragflow_auth\Ragflow;

use Drupal\user\Entity\User;
use Drupal\externalauth\Authmap;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Site\Settings;
use GuzzleHttp\Client;

class RagflowUserProvisioner {
  protected Authmap $authmap;
  protected EntityTypeManagerInterface $entityTypeManager;
  protected Client $httpClient;
  protected string $ragflowBaseUrl;
  protected string $apiToken;

  public function __construct(
    Authmap $authmap,
    EntityTypeManagerInterface $entityTypeManager,
    Client $httpClient
  ) {
    $this->authmap = $authmap;
    $this->entityTypeManager = $entityTypeManager;
    $this->httpClient = $httpClient;
    $this->ragflowBaseUrl = rtrim(Settings::get('ragflow_base_url', 'http://localhost:9380'), '/');
    $this->apiToken = Settings::get('ragflow_api_token', '');
  }

  public function provisionUser(User $drupalUser): ?array {
    $ragflowId = $this->authmap->getUid('ragflow', $drupalUser->id());

    if ($ragflowId) {
      return $this->syncUserToRagflow($ragflowId, $drupalUser);
    }

    return $this->createUserInRagflow($drupalUser);
  }

  protected function createUserInRagflow(User $drupalUser): ?array {
    $userData = $this->buildRagflowUserData($drupalUser);

    try {
      $response = $this->httpClient->post($this->ragflowBaseUrl . '/api/v1/user', [
        'headers' => [
          'Authorization' => 'Bearer ' . $this->apiToken,
          'Content-Type' => 'application/json',
        ],
        'json' => $userData,
        'timeout' => 10.0,
      ]);

      $result = json_decode($response->getBody()->getContents(), true);

      if (isset($result['data']['id'])) {
        $this->authmap->save($drupalUser, 'ragflow', $result['data']['id']);
        return $result['data'];
      }
    } catch (\Exception $e) {
      \Drupal::logger('ragflow_auth')->error('Failed to create user in RAGFlow: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

    return null;
  }

  protected function syncUserToRagflow(string $ragflowId, User $drupalUser): ?array {
    $userData = $this->buildRagflowUserData($drupalUser);

    try {
      $response = $this->httpClient->put($this->ragflowBaseUrl . '/api/v1/user/' . $ragflowId, [
        'headers' => [
          'Authorization' => 'Bearer ' . $this->apiToken,
          'Content-Type' => 'application/json',
        ],
        'json' => $userData,
        'timeout' => 10.0,
      ]);

      $result = json_decode($response->getBody()->getContents(), true);

      if (isset($result['data'])) {
        return $result['data'];
      }
    } catch (\Exception $e) {
      \Drupal::logger('ragflow_auth')->error('Failed to sync user to RAGFlow: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

    return null;
  }

  protected function buildRagflowUserData(User $drupalUser): array {
    return [
      'name' => $drupalUser->getDisplayName(),
      'email' => $drupalUser->getEmail(),
      'phone' => $drupalUser->get('field_phone')->value ?? '',
      'status' => $drupalUser->isActive() ? '1' : '0',
    ];
  }

  public function deprovisionUser(User $drupalUser): bool {
    $ragflowId = $this->authmap->getUid('ragflow', $drupalUser->id());

    if (!$ragflowId) {
      return true;
    }

    try {
      $response = $this->httpClient->delete($this->ragflowBaseUrl . '/api/v1/user/' . $ragflowId, [
        'headers' => [
          'Authorization' => 'Bearer ' . $this->apiToken,
          'Content-Type' => 'application/json',
        ],
        'timeout' => 10.0,
      ]);

      $this->authmap->delete($drupalUser, 'ragflow');
      return true;
    } catch (\Exception $e) {
      \Drupal::logger('ragflow_auth')->error('Failed to deprovision user from RAGFlow: @message', [
        '@message' => $e->getMessage(),
      ]);
      return false;
    }
  }

  public function getRagflowUser(string $ragflowId): ?array {
    try {
      $response = $this->httpClient->get($this->ragflowBaseUrl . '/api/v1/user/' . $ragflowId, [
        'headers' => [
          'Authorization' => 'Bearer ' . $this->apiToken,
          'Content-Type' => 'application/json',
        ],
        'timeout' => 5.0,
      ]);

      $result = json_decode($response->getBody()->getContents(), true);
      return $result['data'] ?? null;
    } catch (\Exception $e) {
      return null;
    }
  }

  public function listRagflowUsers(): array {
    try {
      $response = $this->httpClient->get($this->ragflowBaseUrl . '/api/v1/users', [
        'headers' => [
          'Authorization' => 'Bearer ' . $this->apiToken,
          'Content-Type' => 'application/json',
        ],
        'timeout' => 10.0,
      ]);

      $result = json_decode($response->getBody()->getContents(), true);
      return $result['data'] ?? [];
    } catch (\Exception $e) {
      return [];
    }
  }
}
