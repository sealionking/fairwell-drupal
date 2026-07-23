<?php

namespace Drupal\ragflow_auth\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ragflow_auth\Ragflow\RagflowUserProvisioner;
use Drupal\user\Entity\User;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\Core\Site\Settings;

class RagflowAdminController extends ControllerBase {
  protected RagflowUserProvisioner $provisioner;

  public static function create(ContainerInterface $container) {
    $instance = new static();
    $instance->provisioner = $container->get('ragflow_auth.user_provisioner');
    return $instance;
  }

  public function userManagement(): array {
    $build = [
      '#title' => $this->t('RAGFlow User Management'),
      '#cache' => ['max-age' => 0],
    ];

    $build['info'] = [
      '#type' => 'markup',
      '#markup' => $this->t('
        <p><strong>Note:</strong> RAGFlow does not have a built-in user management interface with role-based access control.
        User management is handled entirely through Drupal. All RAGFlow users are automatically provisioned based on Drupal user accounts.</p>
        <p>Each Drupal user gets a corresponding RAGFlow user identity. User roles and permissions are managed in Drupal and passed to RAGFlow via JWT tokens.</p>
      '),
    ];

    $users = $this->entityTypeManager()->getStorage('user')->loadByProperties(['status' => 1]);

    $rows = [];
    foreach ($users as $user) {
      $ragflowId = $this->entityTypeManager()->getStorage('user')->getQuery()
        ->condition('uid', $user->id())
        ->execute();

      $roles = $user->getRoles();
      $hasRagflowAccess = !empty(array_intersect($roles, ['administrator', 'editor', 'content_manager', 'viewer']));

      $rows[] = [
        'name' => $user->getDisplayName(),
        'email' => $user->getEmail(),
        'roles' => implode(', ', $roles),
        'ragflow_access' => $hasRagflowAccess ? $this->t('Yes') : $this->t('No'),
        'operations' => [
          'data' => [
            '#type' => 'operations',
            '#links' => [
              'sync' => [
                'title' => $this->t('Sync to RAGFlow'),
                'url' => $this->buildSyncUrl($user->id()),
              ],
            ],
          ],
        ],
      ];
    }

    $build['users_table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Name'),
        $this->t('Email'),
        $this->t('Roles'),
        $this->t('RAGFlow Access'),
        $this->t('Operations'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No users found.'),
    ];

    return $build;
  }

  public function syncUser(int $uid): JsonResponse {
    $user = User::load($uid);
    if (!$user) {
      return new JsonResponse(['error' => 'User not found'], 404);
    }

    $result = $this->provisioner->provisionUser($user);

    if ($result) {
      $this->messenger()->addStatus($this->t('User @name has been synced to RAGFlow.', [
        '@name' => $user->getDisplayName(),
      ]));
      return new JsonResponse(['success' => true, 'ragflow_id' => $result['id'] ?? null]);
    }

    $this->messenger()->addError($this->t('Failed to sync user to RAGFlow.'));
    return new JsonResponse(['error' => 'Sync failed'], 500);
  }

  public function syncAllUsers(): JsonResponse {
    $users = $this->entityTypeManager()->getStorage('user')->loadByProperties(['status' => 1]);
    $success = 0;
    $failed = 0;

    foreach ($users as $user) {
      $roles = $user->getRoles();
      $hasRagflowAccess = !empty(array_intersect($roles, ['administrator', 'editor', 'content_manager', 'viewer']));

      if ($hasRagflowAccess) {
        $result = $this->provisioner->provisionUser($user);
        if ($result) {
          $success++;
        } else {
          $failed++;
        }
      }
    }

    $message = $this->t('@success users synced successfully, @failed failed.', [
      '@success' => $success,
      '@failed' => $failed,
    ]);

    $this->messenger()->addStatus($message);

    return new JsonResponse([
      'success' => true,
      'synced' => $success,
      'failed' => $failed,
    ]);
  }

  public function batchSyncUsers(array $uids): JsonResponse {
    $success = 0;
    $failed = 0;

    foreach ($uids as $uid) {
      $user = User::load($uid);
      if ($user) {
        $result = $this->provisioner->provisionUser($user);
        if ($result) {
          $success++;
        } else {
          $failed++;
        }
      } else {
        $failed++;
      }
    }

    return new JsonResponse([
      'success' => true,
      'synced' => $success,
      'failed' => $failed,
    ]);
  }

  protected function buildSyncUrl(int $uid): \Drupal\Core\Url {
    return \Drupal\Core\Url::fromRoute('ragflow_admin.sync_user', ['uid' => $uid]);
  }
}
