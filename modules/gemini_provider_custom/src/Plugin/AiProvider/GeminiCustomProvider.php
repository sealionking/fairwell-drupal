<?php

namespace Drupal\gemini_provider_custom\Plugin\AiProvider;

use Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider;
use Drupal\ai\Attribute\AiProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Custom Gemini Provider supporting v1beta and latest models.
 */
#[AiProvider(
  id: 'gemini_custom',
  label: new TranslatableMarkup('Gemini Custom (v1beta)')
)]
class GeminiCustomProvider extends GeminiProvider {

  /**
   * {@inheritdoc}
   */
  public function getSetupData(): array {
    return [
      'key_config_name' => 'api_key',
      'default_models' => [
        'chat' => 'models/gemini-3-flash-preview',
        'chat_with_image_vision' => 'models/gemini-3-flash-preview',
        'chat_with_complex_json' => 'models/gemini-3-flash-preview',
        'chat_with_thinking' => 'models/gemini-3-flash-preview',
        'embeddings' => 'models/text-embedding-004',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getModelSettings(string $model_id, array $generalConfig = []): array {
    $generalConfig = parent::getModelSettings($model_id, $generalConfig);
    if (str_contains($model_id, 'gemini-3') || str_contains($model_id, '2.5')) {
      if (isset($generalConfig['maxOutputTokens'])) {
        $generalConfig['maxOutputTokens']['constraints']['max'] = 65536;
        $generalConfig['maxOutputTokens']['default'] = 8192;
      }
    }
    return $generalConfig;
  }

  /**
   * {@inheritdoc}
   */
  protected function loadClient(): void {
    if (!$this->client) {
      if (!$this->apiKey) {
        $this->setAuthentication($this->loadApiKey());
      }

      $this->client = \Gemini::factory()
        ->withApiKey($this->apiKey)
        ->withBaseUrl('https://generativelanguage.googleapis.com/v1beta/')
        ->withHttpClient($this->httpClient)
        ->make();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getConfig(): \Drupal\Core\Config\ImmutableConfig {
    return $this->configFactory->get('gemini_provider_custom.settings');
  }

}
