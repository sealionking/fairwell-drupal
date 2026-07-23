<?php

namespace Drupal\ragflow_auth\Access;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Routing\Access\AccessInterface;
use Symfony\Component\Routing\Route;
use Drupal\user\Entity\User;

class RagflowResourceAccessCheck implements AccessInterface {
  protected AccountProxyInterface $currentUser;

  public function __construct(AccountProxyInterface $currentUser) {
    $this->currentUser = $currentUser;
  }

  public function access(AccountProxyInterface $user, string $operation = 'view', string $resourceType = null, string $resourceId = null): AccessResult {
    if ($user->isAnonymous()) {
      return AccessResult::neutral()->setReason('Anonymous users cannot access RAGFlow resources.');
    }

    $drupalUser = User::load($user->id());
    if (!$drupalUser) {
      return AccessResult::forbidden()->setReason('User not found.');
    }

    $roles = $drupalUser->getRoles();
    $isAdmin = in_array('administrator', $roles);

    switch ($operation) {
      case 'create':
        return $this->checkCreateAccess($drupalUser, $isAdmin);

      case 'view':
        return $this->checkViewAccess($drupalUser, $isAdmin, $resourceType, $resourceId);

      case 'update':
        return $this->checkUpdateAccess($drupalUser, $isAdmin, $resourceType, $resourceId);

      case 'delete':
        return $this->checkDeleteAccess($drupalUser, $isAdmin, $resourceType, $resourceId);

      case 'manage':
        return $this->checkManageAccess($drupalUser, $isAdmin);

      default:
        return AccessResult::neutral()->setReason('Unknown operation.');
    }
  }

  protected function checkCreateAccess(User $user, bool $isAdmin): AccessResult {
    $allowedRoles = ['administrator', 'editor', 'content_manager'];
    $userRoles = $user->getRoles();

    foreach ($allowedRoles as $role) {
      if (in_array($role, $userRoles)) {
        return AccessResult::allowed()->setReason('User has permission to create RAGFlow resources.');
      }
    }

    if ($isAdmin) {
      return AccessResult::allowed()->setReason('Administrators can create RAGFlow resources.');
    }

    return AccessResult::forbidden()->setReason('Insufficient permissions to create RAGFlow resources.');
  }

  protected function checkViewAccess(User $user, bool $isAdmin, string $resourceType, string $resourceId): AccessResult {
    if ($isAdmin) {
      return AccessResult::allowed()->setReason('Administrators can view all RAGFlow resources.');
    }

    $userRoles = $user->getRoles();

    if (in_array('viewer', $userRoles) || in_array('editor', $userRoles) || in_array('content_manager', $userRoles)) {
      return AccessResult::allowed()->setReason('User has permission to view RAGFlow resources.');
    }

    if ($resourceType === 'knowledge_base' || $resourceType === 'conversation') {
      $ownershipField = $resourceType === 'knowledge_base' ? 'kb_owner' : 'conversation_owner';
      $isOwner = $this->checkResourceOwnership($user->id(), $resourceType, $resourceId, $ownershipField);

      if ($isOwner) {
        return AccessResult::allowed()->setReason('User can view their own resources.');
      }

      $sharedAccess = $this->checkSharedAccess($user->id(), $resourceType, $resourceId);
      if ($sharedAccess) {
        return AccessResult::allowed()->setReason('Resource has been shared with user.');
      }
    }

    return AccessResult::forbidden()->setReason('Insufficient permissions to view this resource.');
  }

  protected function checkUpdateAccess(User $user, bool $isAdmin, string $resourceType, string $resourceId): AccessResult {
    $allowedRoles = ['administrator', 'editor', 'content_manager'];
    $userRoles = $user->getRoles();

    foreach ($allowedRoles as $role) {
      if (in_array($role, $userRoles)) {
        return AccessResult::allowed()->setReason('User has permission to update RAGFlow resources.');
      }
    }

    if ($isAdmin) {
      return AccessResult::allowed()->setReason('Administrators can update all RAGFlow resources.');
    }

    $ownershipField = $resourceType === 'knowledge_base' ? 'kb_owner' : 'conversation_owner';
    $isOwner = $this->checkResourceOwnership($user->id(), $resourceType, $resourceId, $ownershipField);

    if ($isOwner) {
      return AccessResult::allowed()->setReason('User can update their own resources.');
    }

    return AccessResult::forbidden()->setReason('Insufficient permissions to update this resource.');
  }

  protected function checkDeleteAccess(User $user, bool $isAdmin, string $resourceType, string $resourceId): AccessResult {
    $adminRoles = ['administrator'];
    $userRoles = $user->getRoles();

    foreach ($adminRoles as $role) {
      if (in_array($role, $userRoles)) {
        return AccessResult::allowed()->setReason('User has permission to delete RAGFlow resources.');
      }
    }

    if ($isAdmin) {
      return AccessResult::allowed()->setReason('Administrators can delete all RAGFlow resources.');
    }

    $ownershipField = $resourceType === 'knowledge_base' ? 'kb_owner' : 'conversation_owner';
    $isOwner = $this->checkResourceOwnership($user->id(), $resourceType, $resourceId, $ownershipField);

    if ($isOwner) {
      return AccessResult::allowed()->setReason('User can delete their own resources.');
    }

    return AccessResult::forbidden()->setReason('Insufficient permissions to delete this resource.');
  }

  protected function checkManageAccess(User $user, bool $isAdmin): AccessResult {
    if ($isAdmin) {
      return AccessResult::allowed()->setReason('Administrators can manage RAGFlow settings.');
    }

    return AccessResult::forbidden()->setReason('Only administrators can manage RAGFlow settings.');
  }

  protected function checkResourceOwnership(string $uid, string $resourceType, string $resourceId, string $ownershipField): bool {
    $database = \Drupal::database();

    $table = $resourceType === 'knowledge_base' ? 'ragflow_knowledge_base' : 'ragflow_conversation';
    $idField = $resourceType === 'knowledge_base' ? 'kb_id' : 'conversation_id';

    $result = $database->select($table, 't')
      ->fields('t', [$ownershipField])
      ->condition('t.' . $idField, $resourceId)
      ->execute()
      ->fetchField();

    return $result === $uid;
  }

  protected function checkSharedAccess(string $uid, string $resourceType, string $resourceId): bool {
    $database = \Drupal::database();

    $resourceIdField = $resourceType === 'knowledge_base' ? 'kb_id' : 'conversation_id';

    $result = $database->select('ragflow_resource_share', 's')
      ->fields('s', ['uid'])
      ->condition('s.' . $resourceIdField, $resourceId)
      ->condition('s.uid', $uid)
      ->execute()
      ->fetchField();

    return !empty($result);
  }
}
