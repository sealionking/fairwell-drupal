<?php

namespace Drupal\ragflow_auth\Authentication\Provider;

use Drupal\Core\Authentication\AuthenticationProviderInterface;
use Drupal\Core\Authentication\AuthenticationException;
use Drupal\externalauth\Authmap;
use Drupal\ragflow_auth\RagflowClient;
use Symfony\Component\HttpFoundation\Request;
use Drupal\user\Entity\User;
use Drupal\Core\Config\ConfigFactoryInterface;

class RagflowAuth implements AuthenticationProviderInterface {
  protected RagflowClient $ragflowClient;
  protected Authmap $authmap;
  protected ConfigFactoryInterface $configFactory;
  protected bool $enabled;

  public function __construct(RagflowClient $ragflowClient, Authmap $authmap, ConfigFactoryInterface $configFactory) {
    $this->ragflowClient = $ragflowClient;
    $this->authmap = $authmap;
    $this->configFactory = $configFactory;
    $this->enabled = $this->configFactory->get('ragflow_auth.settings')->get('enabled') ?? true;
  }

  public function applies(Request $request): bool {
    if (!$this->enabled) return false;
    $auth = $request->headers->get('Authorization', '');
    return (bool) preg_match('/^Bearer\s+[^\s]+$/', $auth);
  }

  public function authenticate(Request $request) {
    $auth = $request->headers->get('Authorization', '');
    if (!preg_match('/^Bearer\s+([^\s]+)$/', $auth, $m)) {
      throw new AuthenticationException('Missing Bearer token');
    }
    $token = $m[1];

    $userData = $this->ragflowClient->verifyToken($token);
    if (!$userData) {
      throw new AuthenticationException('Invalid or expired RAGFlow token');
    }

    $sub = $userData['id'] ?? ($userData['sub'] ?? '');
    if (!$sub) {
      throw new AuthenticationException('RAGFlow token missing user identifier');
    }

    $uid = $this->authmap->getUid('ragflow', $sub);
    if ($uid) {
      $account = User::load($uid);
      if ($account) return $account;
    }

    $name = $userData['name'] ?? ($userData['username'] ?? $sub);
    $mail = $userData['email'] ?? null;
    $account = User::create([
      'name' => $name,
      'mail' => $mail ?: "{$sub}@ragflow.local",
      'status' => 1,
    ]);
    $account->save();
    $this->authmap->save($account, 'ragflow', $sub);
    return $account;
  }

  public function challengeException(Request $request, AuthenticationException $exception) {
    throw $exception;
  }

  public function cleanup(Request $request) {}
}
