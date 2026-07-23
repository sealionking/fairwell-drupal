<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\Service\AiProviderFormHelper;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration form for SiliconFlow Custom Provider settings.
 */
class ConfigForm extends ConfigFormBase {

  /**
   * The form helper.
   *
   * @var \Drupal\ai\Service\AiProviderFormHelper
   */
  protected $formHelper;

  /**
   * The AI Provider manager.
   *
   * @var \Drupal\ai\AiProviderPluginManager
   */
  protected $providerManager;

  /**
   * Constructs a new ConfigForm object.
   */
  public function __construct(AiProviderFormHelper $form_helper, AiProviderPluginManager $provider_manager) {
    $this->formHelper = $form_helper;
    $this->providerManager = $provider_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('ai.form_helper'),
      $container->get('ai.provider'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return [
      'siliconflow_custom_wangjueju_cn.settings',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'siliconflow_custom_wangjueju_cn_config_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('siliconflow_custom_wangjueju_cn.settings');

    $form['api_key'] = [
      '#type' => 'key_select',
      '#title' => $this->t('API Key'),
      '#description' => $this->t('The API key for authentication. Use the Key module to manage keys securely.'),
      '#default_value' => $config->get('api_key'),
      '#required' => TRUE,
    ];

    $provider = $this->providerManager->createInstance('siliconflow_custom_wangjueju_cn');
    $form['models'] = $this->formHelper->getModelsTable($form, $form_state, $provider);

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $models = [];
    foreach ($form_state->getValues() as $key => $value) {
      if (substr($key, 0, 7) == 'model__' && $value) {
        $parts = explode('__', $key);
        $models[$parts[1]][] = $value;
      }
    }

    $this->config('siliconflow_custom_wangjueju_cn.settings')
      ->set('api_key', $form_state->getValue('api_key'))
      ->set('models', $models)
      ->save();
    
    parent::submitForm($form, $form_state);
  }

}
