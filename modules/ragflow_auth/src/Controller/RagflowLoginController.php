<?php

namespace Drupal\ragflow_auth\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ragflow_auth\RagflowClient;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\Core\Site\Settings;

class RagflowLoginController extends ControllerBase {
  protected RagflowClient $ragflowClient;
  protected PrivateTempStoreFactory $tempStoreFactory;

  public static function create(ContainerInterface $container) {
    $instance = new static();
    $instance->ragflowClient = $container->get('ragflow_auth.client');
    $instance->tempStoreFactory = $container->get('tempstore.private');
    return $instance;
  }

  public function login() {
    $redirectUri = $this->getRequest()->get('destination', '');
    $redirectUri = $redirectUri ?: Settings::get('ragflow_default_redirect', '/user/dashboard');

    $store = $this->tempStoreFactory->get('ragflow_auth');
    $store->set('login_redirect_uri', $redirectUri);

    $loginUrl = $this->ragflowClient->getLoginUrl($this->buildRedirectUri());
    return new TrustedRedirectResponse($loginUrl);
  }

  public function oauthCallback(Request $request) {
    $code = $request->get('code');
    $error = $request->get('error');

    if ($error) {
      $this->messenger()->addError($this->t('Login failed: @error', ['@error' => $error]));
      return $this->redirect('user.login');
    }

    if (!$code) {
      $this->messenger()->addError($this->t('No authorization code received.'));
      return $this->redirect('user.login');
    }

    $tokenData = $this->ragflowClient->handleOAuthCallback($code, $this->buildRedirectUri());
    if (!$tokenData) {
      $this->messenger()->addError($this->t('Failed to exchange authorization code for token.'));
      return $this->redirect('user.login');
    }

    $userData = $this->ragflowClient->verifyToken($tokenData['token']);
    if (!$userData) {
      $this->messenger()->addError($this->t('Failed to verify user from token.'));
      return $this->redirect('user.login');
    }

    $this->authenticateUser($userData, $tokenData);

    $store = $this->tempStoreFactory->get('ragflow_auth');
    $redirectUri = $store->get('login_redirect_uri') ?: Settings::get('ragflow_default_redirect', '/user/dashboard');
    $store->delete('login_redirect_uri');

    return new RedirectResponse($redirectUri);
  }

  public function usernamePasswordLogin(Request $request) {
    $username = $request->request->get('username', '');
    $password = $request->request->get('password', '');
    $redirectUri = $request->request->get('redirect_uri', '') ?: Settings::get('ragflow_default_redirect', '/user/dashboard');

    if (empty($username) || empty($password)) {
      $this->messenger()->addError($this->t('Username and password are required.'));
      return $this->redirect('user.login');
    }

    $tokenData = $this->ragflowClient->login($username, $password);
    if (!$tokenData) {
      $this->messenger()->addError($this->t('Invalid username or password.'));
      return $this->redirect('user.login');
    }

    $userData = $this->ragflowClient->verifyToken($tokenData['token']);
    if (!$userData) {
      $this->messenger()->addError($this->t('Failed to verify user from token.'));
      return $this->redirect('user.login');
    }

    $this->authenticateUser($userData, $tokenData);

    return new RedirectResponse($redirectUri);
  }

  protected function authenticateUser(array $userData, array $tokenData): void {
    $sub = $userData['id'] ?? ($userData['sub'] ?? '');
    $name = $userData['name'] ?? ($userData['username'] ?? $sub);
    $mail = $userData['email'] ?? null;

    $existingUid = \Drupal::entityTypeManager()->getStorage('user')->getQuery()
      ->condition('name', $name)
      ->accessCheck(false)
      ->execute();

    if (empty($existingUid)) {
      $existingUid = \Drupal::entityTypeManager()->getStorage('user')->getQuery()
        ->condition('mail', $mail)
        ->accessCheck(false)
        ->execute();
    }

    if ($existingUid) {
      $uid = reset($existingUid);
    } else {
      $account = \Drupal\user\Entity\User::create([
        'name' => $name,
        'mail' => $mail ?: "{$sub}@ragflow.local",
        'status' => 1,
        'roles' => $this->getDefaultRoles($userData),
      ]);
      $account->save();
      $uid = $account->id();

      \Drupal::service('externalauth.authmap')->save($account, 'ragflow', $sub);
    }

    $sessionManager = \Drupal::service('session_manager');
    $sessionManager->regenerate();
    $_SESSION['ragflow_token'] = $tokenData['token'];
    $_SESSION['ragflow_refresh_token'] = $tokenData['refresh_token'] ?? null;
    $_SESSION['ragflow_token_expires'] = time() + ($tokenData['expires_in'] ?? 86400);

    $account = \Drupal\user\Entity\User::load($uid);
    \Drupal::service('session')->set('uid', $uid);
  }

  protected function getDefaultRoles(array $userData): array {
    $roles = ['authenticated'];
    $isAdmin = $userData['is_admin'] ?? ($userData['role'] ?? '') === 'admin';
    if ($isAdmin) {
      $roles[] = 'administrator';
    }
    return $roles;
  }

  protected function buildRedirectUri(): string {
    $request = $this->getRequest();
    $baseUrl = $request->getSchemeAndHttpHost() . $request->getBasePath();
    return $baseUrl . '/ragflow/oauth/callback';
  }
}
