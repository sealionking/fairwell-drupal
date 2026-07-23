<?php

namespace Drupal\ragflow_auth\EventSubscriber;

use Drupal\user\Entity\User;
use Drupal\externalauth\Event\ExternalAuthEvents;
use Drupal\externalauth\Event\UserCreateEvent;
use Drupal\externalauth\Event\LoginEvent;
use Drupal\ragflow_auth\Ragflow\RagflowUserProvisioner;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class RagflowUserSyncSubscriber implements EventSubscriberInterface {
  protected RagflowUserProvisioner $provisioner;
  protected ConfigFactoryInterface $configFactory;
  protected AccountProxyInterface $currentUser;
  protected bool $autoSync;

  public function __construct(
    RagflowUserProvisioner $provisioner,
    ConfigFactoryInterface $configFactory,
    AccountProxyInterface $currentUser
  ) {
    $this->provisioner = $provisioner;
    $this->configFactory = $configFactory;
    $this->currentUser = $currentUser;
    $this->autoSync = $this->configFactory->get('ragflow_auth.settings')
      ->get('auto_sync_on_register') ?? true;
  }

  public static function getSubscribedEvents(): array {
    return [
      ExternalAuthEvents::USER_REGISTER => 'onUserRegister',
      ExternalAuthEvents::USER_CREATE => 'onUserCreate',
      ExternalAuthEvents::USER_LOGIN => 'onUserLogin',
    ];
  }

  public function onUserRegister(UserCreateEvent $event): void {
    $drupalUser = $event->getAccount();

    if (!$this->shouldSync($drupalUser)) {
      return;
    }

    try {
      $ragflowUser = $this->provisioner->provisionUser($drupalUser);

      if ($ragflowUser) {
        \Drupal::logger('ragflow_auth')->info('User @name registered and synced to RAGFlow', [
          '@name' => $drupalUser->getDisplayName(),
        ]);
      }
    } catch (\Exception $e) {
      \Drupal::logger('ragflow_auth')->error('Failed to sync new user to RAGFlow: @message', [
        '@message' => $e->getMessage(),
      ]);
    }
  }

  public function onUserCreate(UserCreateEvent $event): void {
    $drupalUser = $event->getAccount();

    if (!$this->shouldSync($drupalUser)) {
      return;
    }

    try {
      $ragflowUser = $this->provisioner->provisionUser($drupalUser);

      if ($ragflowUser) {
        \Drupal::logger('ragflow_auth')->info('User @name created and synced to RAGFlow', [
          '@name' => $drupalUser->getDisplayName(),
        ]);
      }
    } catch (\Exception $e) {
      \Drupal::logger('ragflow_auth')->error('Failed to sync user to RAGFlow: @message', [
        '@message' => $e->getMessage(),
      ]);
    }
  }

  public function onUserLogin(LoginEvent $event): void {
    $drupalUser = $event->getAccount();

    if (!$this->shouldSync($drupalUser)) {
      return;
    }

    $ragflowId = $this->getRagflowId($drupalUser);

    if (!$ragflowId) {
      try {
        $ragflowUser = $this->provisioner->provisionUser($drupalUser);

        if ($ragflowUser) {
          \Drupal::logger('ragflow_auth')->info('User @name synced to RAGFlow on login', [
            '@name' => $drupalUser->getDisplayName(),
          ]);
        }
      } catch (\Exception $e) {
        \Drupal::logger('ragflow_auth')->error('Failed to sync user on login: @message', [
          '@message' => $e->getMessage(),
        ]);
      }
    }
  }

  protected function shouldSync(User $user): bool {
    if (!$this->autoSync) {
      return false;
    }

    if ($user->isAnonymous()) {
      return false;
    }

    if ($user->id() === 0) {
      return false;
    }

    return true;
  }

  protected function getRagflowId(User $user): ?string {
    $authmap = \Drupal::service('externalauth.authmap');
    return $authmap->getUid('ragflow', $user->id());
  }
}
