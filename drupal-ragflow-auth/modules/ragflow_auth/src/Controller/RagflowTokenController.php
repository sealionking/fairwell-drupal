<?php

namespace Drupal\ragflow_auth\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\Core\Session\SessionManagerInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\ragflow_auth\RagflowClient;

class RagflowTokenController extends ControllerBase {
  protected RagflowClient $ragflowClient;
  protected PrivateTempStoreFactory $tempStoreFactory;
  protected SessionManagerInterface $sessionManager;

  public static function create(ContainerInterface $container) {
    $instance = new static();
    $instance->ragflowClient = $container->get('ragflow_auth.client');
    $instance->tempStoreFactory = $container->get('tempstore.private');
    $instance->sessionManager = $container->get('session_manager');
    return $instance;
  }

  public function refresh(Request $request): JsonResponse {
    $refreshToken = $_SESSION['ragflow_refresh_token'] ?? null;

    if (!$refreshToken) {
      return new JsonResponse(['error' => 'No refresh token available'], 400);
    }

    $tokenData = $this->ragflowClient->refreshToken($refreshToken);
    if (!$tokenData) {
      $this->messenger()->addError($this->t('Failed to refresh token. Please log in again.'));
      return new JsonResponse(['error' => 'Token refresh failed'], 401);
    }

    $_SESSION['ragflow_token'] = $tokenData['token'];
    $_SESSION['ragflow_refresh_token'] = $tokenData['refresh_token'] ?? $refreshToken;
    $_SESSION['ragflow_token_expires'] = time() + ($tokenData['expires_in'] ?? 86400);

    return new JsonResponse([
      'success' => true,
      'expires_in' => $tokenData['expires_in'] ?? 86400,
    ]);
  }

  public function logout(): JsonResponse {
    $token = $_SESSION['ragflow_token'] ?? null;
    if ($token) {
      $this->ragflowClient->clearCache($token);
    }

    $_SESSION = [];
    $this->sessionManager->regenerate();

    $this->messenger()->addStatus($this->t('You have been logged out successfully.'));

    return new JsonResponse(['success' => true, 'redirect' => '/user/login']);
  }

  public function status(): JsonResponse {
    $token = $_SESSION['ragflow_token'] ?? null;
    $expires = $_SESSION['ragflow_token_expires'] ?? 0;
    $now = time();

    if (!$token) {
      return new JsonResponse([
        'authenticated' => false,
        'message' => 'No token found',
      ]);
    }

    $timeRemaining = $expires - $now;
    if ($timeRemaining <= 0) {
      return new JsonResponse([
        'authenticated' => false,
        'message' => 'Token expired',
        'expired' => true,
      ]);
    }

    if ($timeRemaining < 300) {
      $refreshToken = $_SESSION['ragflow_refresh_token'] ?? null;
      if ($refreshToken) {
        $newTokenData = $this->ragflowClient->refreshToken($refreshToken);
        if ($newTokenData) {
          $_SESSION['ragflow_token'] = $newTokenData['token'];
          $_SESSION['ragflow_refresh_token'] = $newTokenData['refresh_token'] ?? $refreshToken;
          $_SESSION['ragflow_token_expires'] = time() + ($newTokenData['expires_in'] ?? 86400);

          $expires = $_SESSION['ragflow_token_expires'];
          $timeRemaining = $expires - $now;
        }
      }
    }

    $userData = $this->ragflowClient->verifyToken($token);

    return new JsonResponse([
      'authenticated' => true,
      'expires_at' => $expires,
      'expires_in' => $timeRemaining,
      'user' => $userData ? [
        'id' => $userData['id'] ?? null,
        'name' => $userData['name'] ?? null,
        'email' => $userData['email'] ?? null,
      ] : null,
    ]);
  }
}
