<?php

namespace Drupal\tts_backend\Plugin\Action;

use Drupal\Core\Action\ConfigurableActionBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\tts_backend\Service\TtsBackendService;

/**
 * Action to generate speech from text.
 *
 * @Action(
 *   id = "tts_backend_generate_speech",
 *   label = @Translation("Generate Speech (TTS)"),
 *   type = "string"
 * )
 */
class TtsGenerateAction extends ConfigurableActionBase implements ContainerFactoryPluginInterface {

  /**
   * The TTS backend service.
   *
   * @var \Drupal\tts_backend\Service\TtsBackendService
   */
  protected $ttsService;

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, TtsBackendService $tts_service) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->ttsService = $tts_service;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('tts_backend.service')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'provider' => '',
      'model' => '',
      'voice' => '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form['provider'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Provider ID'),
      '#description' => $this->t('e.g., ai_provider_alibabacloud_custom_wangjueju_cn. Leave empty for default.'),
      '#default_value' => $this->configuration['provider'],
    ];
    $form['model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Model ID'),
      '#description' => $this->t('e.g., cosyvoice-v1. Leave empty for default.'),
      '#default_value' => $this->configuration['model'],
    ];
    $form['voice'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Voice ID'),
      '#description' => $this->t('e.g., zh_female_teacher. Leave empty for default.'),
      '#default_value' => $this->configuration['voice'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $this->configuration['provider'] = $form_state->getValue('provider');
    $this->configuration['model'] = $form_state->getValue('model');
    $this->configuration['voice'] = $form_state->getValue('voice');
  }

  /**
   * {@inheritdoc}
   */
  public function execute($text = NULL) {
    if (empty($text)) return NULL;

    $options = array_filter($this->configuration); // Remove empty config
    
    // Support Token replacement for dynamic voice selection?
    // ECA handles tokens before passing here usually, or we might need Token service.
    // For simplicity, we assume ECA passes resolved strings or we rely on the service default.

    $result = $this->ttsService->generateSpeech($text, $options);
    
    // Return the URI or NULL
    return $result['uri'] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, AccountInterface $account = NULL, $return_as_object = FALSE) {
    return TRUE; // ECA manages access
  }

}
