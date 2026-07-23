<?php

namespace Drupal\ai_provider_litellm_divo\Plugin\AiProvider;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\AiProvider;
use Drupal\ai\Base\OpenAiBasedProviderClientBase;
use Drupal\ai\Exception\AiQuotaException;
use Drupal\ai\Exception\AiRateLimitException;
use Drupal\ai\Exception\AiSetupFailureException;
use Drupal\ai\OperationType\Embeddings\EmbeddingsInput;
use Drupal\ai_provider_litellm_divo\LiteLLM\LiteLlmAiClient;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the 'LiteLLM Proxy' provider.
 */
#[AiProvider(
  id: 'litellm_divo',
  label: new TranslatableMarkup('LiteLLM Proxy (DiVo)'),
)]
class LiteLlmAiProvider extends OpenAiBasedProviderClientBase {

  /**
   * The LiteLLM API client.
   *
   * @var \Drupal\ai_provider_litellm_divo\LiteLLM\LiteLlmAiClient
   */
  protected LiteLlmAiClient $liteLlmClient;

  /**
   * The AI cache backend.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected CacheBackendInterface $aiCache;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $parent_instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $parent_instance->aiCache = $container->get('cache.ai');
    return $parent_instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function loadClient(): void {
    $config = $this->configFactory->get('ai_provider_litellm_divo.settings');
    $host = $config->get('host');
    
    // For LiteLLM Proxy, we need to pass the base host (without /v1) to the client
    // because it appends /model/info or /key/info.
    $base_host = rtrim($host, '/');
    if (str_ends_with($base_host, '/v1')) {
      $base_host = substr($base_host, 0, -3);
    }

    $this->liteLlmClient = new LiteLlmAiClient(
      $this->httpClient,
      $this->keyRepository,
      $base_host,
      $this->loadApiKey(),
    );

    // Set custom endpoint from host config if available.
    // OpenAI client expects the /v1 suffix usually.
    if (!empty($host)) {
      $endpoint = rtrim($host, '/');
      if (!str_ends_with($endpoint, '/v1')) {
        $endpoint .= '/v1';
      }
      $this->setEndpoint($endpoint);
    }

    try {
      parent::loadClient();
    }
    catch (AiSetupFailureException $e) {
      throw new AiSetupFailureException('Failed to initialize LiteLLM client: ' . $e->getMessage(), $e->getCode(), $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getConfiguredModels(?string $operation_type = NULL, array $capabilities = []): array {
    // Load all models, and since OpenAI does not provide information about
    // which models does what, we need to hard code it in a helper function.
    if (!isset($this->liteLlmClient)) {
      $this->loadClient();
    }
    return $this->getModels($operation_type ?? '', $capabilities);
  }

  /**
   * Retrieves and filters a list of models from the LiteLLM client.
   *
   * Filters out deprecated or unsupported models based on the operation type.
   * The LiteLLM API does not natively filter these models.
   *
   * @param string $operation_type
   *   The bundle to filter models by.
   * @param array $capabilities
   *   The capabilities to filter models by.
   *
   * @return array
   *   A filtered list of public models.
   */
  public function getModels(string $operation_type, array $capabilities): array {
    $models = [];
    if (!isset($this->liteLlmClient)) {
      $this->loadClient();
    }
    foreach ($this->liteLlmClient->models() as $model) {
      switch ($operation_type) {
        case 'text_to_image':
          if ($model->supportsImageOutput) {
            $models[$model->name] = $model->name;
          }
          break;

        case 'text_to_speech':
          if ($model->supportsAudioOutput) {
            $models[$model->name] = $model->name;
          }
          break;

        case 'audio_to_audio':
          if ($model->supportsAudioInput && $model->supportsAudioOutput) {
            $models[$model->name] = $model->name;
          }
          break;

        case 'moderation':
          if ($model->supportsModeration) {
            $models[$model->name] = $model->name;
          }
          break;

        case 'embeddings':
          if ($model->supportsEmbeddings) {
            $models[$model->name] = $model->name;
          }
          break;

        case 'chat':
          if ($model->supportsChat) {
            $models[$model->name] = $model->name;
          }
          break;

        case 'image_and_audio_to_video':
          if ($model->supportsImageAndAudioToVideo) {
            $models[$model->name] = $model->name;
          }
          break;

        default:
          break;
      }
    }
    return $models;
  }

  /**
   * {@inheritdoc}
   */
  public function getApiDefinition(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getSetupData(): array {
    // Don't set up any default models.
    return [
      'key_config_name' => 'api_key',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function postSetup(): void {
    // Prevent the OpenAI rate limit check.
  }

  /**
   * {@inheritdoc}
   */
  public function loadApiKey(): string {
    $key_id = $this->configFactory->get('ai_provider_litellm_divo.settings')->get('api_key');
    if ($key_id) {
      $key_entity = $this->keyRepository->getKey($key_id);
      if ($key_entity) {
        return $key_entity->getKeyValue();
      }
      return $key_id;
    }
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function embeddingsVectorSize(string $model_id): int {
    // Since we don't have the size, we need to calculate it.
    $cid = 'embeddings_size:' . $this->getPluginId() . ':' . $model_id;
    if ($cached = $this->aiCache->get($cid)) {
      return $cached->data;
    }

    // Just until all providers have the trait.
    if (!method_exists($this, 'embeddings')) {
      return 0;
    }
    // Normalize the input.
    $input = new EmbeddingsInput('Hello world!');
    $embedding = $this->embeddings($input, $model_id);
    try {
      $size = count($embedding->getNormalized());
    }
    catch (\Exception $e) {
      return 0;
    }
    $this->aiCache->set($cid, $size);

    return $size;
  }

  /**
   * {@inheritdoc}
   */
  public function getModelSettings(string $model_id, array $generalConfig = []): array {
    if (!isset($this->liteLlmClient)) {
      $this->loadClient();
    }
    $model_info = $this->liteLlmClient->models()[$model_id] ?? NULL;

    if (!$model_info) {
      return $generalConfig;
    }

    foreach (array_keys($generalConfig) as $name) {
      if (!in_array($name, $model_info->supportedOpenAiParams)) {
        unset($generalConfig[$name]);
      }
    }

    return $generalConfig;
  }

  /**
   * {@inheritdoc}
   */
  public function getSupportedOperationTypes(): array {
    return [
      'audio_to_audio',
      'chat',
      'embeddings',
      'moderation',
      'text_to_image',
      'text_to_speech',
      'image_and_audio_to_video',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function chat(array|string|\Drupal\ai\OperationType\Chat\ChatInput $input, string $model_id, array $tags = []): \Drupal\ai\OperationType\Chat\ChatOutput {
    $this->loadClient();
    // Normalize the input if needed.
    $chat_input = $input;
    if ($input instanceof \Drupal\ai\OperationType\Chat\ChatInput) {
      $chat_input = [];
      foreach ($input->getMessages() as $message) {
        $content = $message->getText();
        if (count($message->getImages())) {
          $content = [['type' => 'text', 'text' => $message->getText()]];
          foreach ($message->getImages() as $image) {
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => $image->getAsBase64EncodedString()]];
          }
        }
        $new_message = ['role' => $message->getRole(), 'content' => $content];
        if ($message->getToolsId()) {
          $new_message['tool_call_id'] = $message->getToolsId();
        }
        if ($message->getTools()) {
          $new_message['tool_calls'] = $message->getRenderedTools();
        }
        $chat_input[] = $new_message;
      }
    }

    $payload = [
      'model' => $model_id,
      'messages' => $chat_input,
    ] + $this->getConfig()->getRawData();

    if (method_exists($input, 'getChatTools') && $input->getChatTools()) {
      $payload['tools'] = $input->getChatTools()->renderToolsArray();
      foreach ($payload['tools'] as $key => $tool) {
        $payload['tools'][$key]['function']['strict'] = FALSE;
      }
    }

    if (method_exists($input, 'getChatStructuredJsonSchema') && $input->getChatStructuredJsonSchema()) {
      $payload['response_format'] = [
        'type' => 'json_schema',
        'json_schema' => $input->getChatStructuredJsonSchema(),
      ];
    }

    try {
      if ($this->streamed && in_array(\Drupal\ai\Enum\AiProviderCapability::StreamChatOutput, $this->getSupportedCapabilities())) {
        $response = $this->client->chat()->createStreamed($payload);
        $message = new \Drupal\ai\OperationType\Chat\OpenAiTypeStreamedChatMessageIterator($response);
        return new \Drupal\ai\OperationType\Chat\ChatOutput($message, $response, []);
      }
      else {
        $initialResponse = $this->client->chat()->create($payload);
        $message = new \Drupal\ai\OperationType\Chat\ChatMessage(
          $initialResponse->choices[0]->message->role,
          $initialResponse->choices[0]->message->content
        );
        return new \Drupal\ai\OperationType\Chat\ChatOutput($message, $initialResponse, []);
      }
    }
    catch (\Exception $e) {
      $this->handleApiException($e);
      throw $e;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getConfig(): \Drupal\Core\Config\ImmutableConfig {
    // We override this to make sure we don't return the api_key and host
    // which are internal settings but would be sent to the API by the
    // OpenAiBasedProviderClientBase::chat() method.
    $config = parent::getConfig();
    $data = $config->getRawData();
    unset($data['api_key']);
    unset($data['host']);
    unset($data['moderation']);
    unset($data['_core']);

    // Return a wrapped version of the config.
    return new class($data) extends \Drupal\Core\Config\ImmutableConfig {
      protected $data;
      public function __construct(array $data) {
        $this->data = $data;
      }
      public function get($key = '') {
        return $this->data[$key] ?? NULL;
      }
      public function getRawData() {
        return $this->data;
      }
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function handleApiException(\Exception $e): void {
    if (strpos($e->getMessage(), 'Request too large') !== FALSE || strpos($e->getMessage(), 'Too Many Requests') !== FALSE) {
      throw new AiRateLimitException($e->getMessage());
    }
    if (strpos($e->getMessage(), 'Budget has been exceeded') !== FALSE) {
      throw new AiQuotaException($e->getMessage());
    }
    throw $e;
  }

}
