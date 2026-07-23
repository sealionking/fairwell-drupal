<?php

namespace Drupal\ragflow_auth\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class RagflowSettingsController extends ControllerBase {
  protected ConfigFactoryInterface $configFactory;

  public static function create(ContainerInterface $container) {
    $instance = new static();
    $instance->configFactory = $container->get('config.factory');
    return $instance;
  }

  public function settingsForm(): array {
    $config = $this->config('ragflow_auth.settings');

    $form['info'] = [
      '#type' => 'markup',
      '#markup' => $this->t('
        <p><strong>RAGFlow Integration Settings</strong></p>
        <p>Note: RAGFlow does not have built-in user management with role-based access control.
        All user management is handled through Drupal. Configure how Drupal users are provisioned to RAGFlow below.</p>
      '),
    ];

    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable RAGFlow Authentication'),
      '#default_value' => $config->get('enabled') ?? true,
      '#description' => $this->t('Enable authentication via RAGFlow JWT tokens.'),
    ];

    $form['server'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('RAGFlow Server'),
    ];

    $form['server']['base_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('RAGFlow Base URL'),
      '#default_value' => $config->get('base_url') ?? 'http://localhost:9380',
      '#description' => $this->t('The base URL of your RAGFlow server.'),
      '#required' => true,
    ];

    $form['server']['issuer'] = [
      '#type' => 'textfield',
      '#title' => $this->t('JWT Issuer'),
      '#default_value' => $config->get('issuer') ?? 'http://localhost:9380',
      '#description' => $this->t('The expected JWT issuer (usually same as base URL).'),
    ];

    $form['server']['api_token'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Admin API Token'),
      '#default_value' => $config->get('api_token') ?? '',
      '#description' => $this->t('API token for server-side user provisioning (admin required).'),
      '#type' => 'password',
    ];

    $form['jwt'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('JWT Configuration'),
    ];

    $form['jwt']['jwt_secret'] = [
      '#type' => 'textfield',
      '#title' => $this->t('JWT Secret'),
      '#default_value' => $config->get('jwt_secret') ?? '',
      '#description' => $this->t('Shared secret for verifying HS256-signed JWT tokens from RAGFlow.'),
      '#type' => 'password',
    ];

    $form['jwt']['shared_secret'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Shared Secret'),
      '#default_value' => $config->get('shared_secret') ?? '',
      '#description' => $this->t('Additional shared secret for enhanced verification.'),
      '#type' => 'password',
    ];

    $form['oauth'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('OAuth Configuration'),
    ];

    $form['oauth']['client_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('OAuth Client ID'),
      '#default_value' => $config->get('client_id') ?? '',
      '#description' => $this->t('OAuth client ID for RAGFlow login flow.'),
    ];

    $form['oauth']['client_secret'] = [
      '#type' => 'textfield',
      '#title' => $this->t('OAuth Client Secret'),
      '#default_value' => $config->get('client_secret') ?? '',
      '#description' => $this->t('OAuth client secret for RAGFlow login flow.'),
      '#type' => 'password',
    ];

    $form['session'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Session Settings'),
    ];

    $form['session']['default_redirect'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Default Redirect'),
      '#default_value' => $config->get('default_redirect') ?? '/user/dashboard',
      '#description' => $this->t('Default redirect URL after successful login.'),
    ];

    $form['session']['session_lifetime'] = [
      '#type' => 'number',
      '#title' => $this->t('Session Lifetime'),
      '#default_value' => $config->get('session_lifetime') ?? 86400,
      '#description' => $this->t('Session lifetime in seconds (default: 86400 = 24 hours).'),
      '#min' => 60,
    ];

    $form['session']['auto_refresh'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Auto-refresh tokens'),
      '#default_value' => $config->get('auto_refresh') ?? true,
      '#description' => $this->t('Automatically refresh tokens before expiration.'),
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save Configuration'),
    ];

    return $form;
  }

  public function settingsFormSubmit(FormStateInterface $form_state): void {
    $values = $form_state->getValues();

    $config = $this->config('ragflow_auth.settings');
    $config->set('enabled', $values['enabled'] ?? true);
    $config->set('base_url', $values['base_url'] ?? 'http://localhost:9380');
    $config->set('issuer', $values['issuer'] ?? 'http://localhost:9380');

    if (!empty($values['api_token'])) {
      $config->set('api_token', $values['api_token']);
    }

    if (!empty($values['jwt_secret'])) {
      $config->set('jwt_secret', $values['jwt_secret']);
    }

    if (!empty($values['shared_secret'])) {
      $config->set('shared_secret', $values['shared_secret']);
    }

    $config->set('client_id', $values['client_id'] ?? '');
    if (!empty($values['client_secret'])) {
      $config->set('client_secret', $values['client_secret']);
    }

    $config->set('default_redirect', $values['default_redirect'] ?? '/user/dashboard');
    $config->set('session_lifetime', $values['session_lifetime'] ?? 86400);
    $config->set('auto_refresh', $values['auto_refresh'] ?? true);

    $config->save();

    $this->messenger()->addStatus($this->t('RAGFlow settings have been saved.'));
  }
}
