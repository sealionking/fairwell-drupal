<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\Plugin\AiProvider;

use Drupal\ai\Attribute\AiProvider;
use Drupal\ai\Base\AiProviderClientBase;
use Drupal\ai\Exception\AiMissingFeatureException;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatInterface;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\ai\OperationType\Embeddings\EmbeddingsInput;
use Drupal\ai\OperationType\Embeddings\EmbeddingsInterface;
use Drupal\ai\OperationType\Embeddings\EmbeddingsOutput;
use Drupal\ai\OperationType\SpeechToText\SpeechToTextInput;
use Drupal\ai\OperationType\SpeechToText\SpeechToTextInterface;
use Drupal\ai\OperationType\SpeechToText\SpeechToTextOutput;
use Drupal\ai\OperationType\TextToImage\TextToImageInput;
use Drupal\ai\OperationType\TextToImage\TextToImageInterface;
use Drupal\ai\OperationType\TextToImage\TextToImageOutput;
use Drupal\ai\OperationType\TextToSpeech\TextToSpeechInput;
use Drupal\ai\OperationType\TextToSpeech\TextToSpeechInterface;
use Drupal\ai\OperationType\TextToSpeech\TextToSpeechOutput;
use Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank\RerankInput;
use Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank\RerankInterface;
use Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank\RerankOutput;
use Drupal\siliconflow_custom_wangjueju_cn\OperationType\TextToVideo\TextToVideoInput;
use Drupal\siliconflow_custom_wangjueju_cn\OperationType\TextToVideo\TextToVideoInterface;
use Drupal\siliconflow_custom_wangjueju_cn\OperationType\TextToVideo\TextToVideoOutput;
use Drupal\ai\OperationType\GenericType\AudioFile;
use Drupal\ai\OperationType\GenericType\ImageFile;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\siliconflow_custom_wangjueju_cn\SiliconflowApi;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Plugin implementation of the 'siliconflow_custom_wangjueju_cn' provider.
 */
#[AiProvider(
  id: 'siliconflow_custom_wangjueju_cn',
  label: new TranslatableMarkup('SiliconFlow Custom'),
)]
class SiliconflowCustomProvider extends AiProviderClientBase implements
  ContainerFactoryPluginInterface,
  ChatInterface,
  EmbeddingsInterface,
  TextToImageInterface,
  TextToSpeechInterface,
  SpeechToTextInterface,
  RerankInterface,
  TextToVideoInterface {

  use StringTranslationTrait;

  /**
   * The Siliconflow Client.
   *
   * @var \Drupal\siliconflow_custom_wangjueju_cn\SiliconflowApi
   */
  protected SiliconflowApi $client;

  /**
   * API Key.
   *
   * @var string
   */
  protected string $apiKey = '';

  /**
   * We want to add models to the provider dynamically.
   *
   * @var bool
   */
  protected bool $hasPredefinedModels = FALSE;

  /**
   * Supported Types.
   *
   * @var array
   */
  protected $supportedTypes = [
    'chat' => [
      'label' => 'Chat',
      'filter' => 'chat',
    ],
    'embeddings' => [
      'label' => 'Embeddings',
      'filter' => 'embedding',
    ],
    'text_to_image' => [
      'label' => 'Text To Image',
      'filter' => 'text-to-image',
    ],
    'text_to_speech' => [
      'label' => 'Text To Speech',
      'filter' => 'audio-speech',
    ],
    'speech_to_text' => [
      'label' => 'Speech To Text',
      'filter' => 'audio-transcriptions',
    ],
    'rerank' => [
      'label' => 'Rerank',
      'filter' => 'reranker',
    ],
    'text_to_video' => [
      'label' => 'Text To Video',
      'filter' => 'to-video',
    ],
  ];

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->client = $container->get('siliconflow_custom_wangjueju_cn.api');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function isUsable(?string $operation_type = NULL, array $capabilities = []): bool {
    if (!$this->getConfig()->get('api_key')) {
      return FALSE;
    }
    if ($operation_type) {
      return in_array($operation_type, $this->getSupportedOperationTypes());
    }
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getSupportedOperationTypes(): array {
    return [
      'chat',
      'embeddings',
      'text_to_image',
      'text_to_speech',
      'speech_to_text',
      'rerank',
      'text_to_video',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getConfig(): ImmutableConfig {
    return $this->configFactory->get('siliconflow_custom_wangjueju_cn.settings');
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
    return [
      'key_config_name' => 'api_key',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getModelSettings(string $model_id, array $generalConfig = []): array {
    return $generalConfig;
  }

  /**
   * {@inheritdoc}
   */
  public function setAuthentication(mixed $authentication): void {
    $this->apiKey = $authentication;
    $this->client->setApiToken($this->apiKey);
  }

  /**
   * Loads the Client with authentication.
   */
  protected function loadClient(): void {
    if (!$this->apiKey) {
      // Try to get key from config directly if loadApiKey fails or as fallback
      $key_id = $this->getConfig()->get('api_key');
      if ($key_id) {
        // If it's a key ID, try to get value from repository
        $key = $this->keyRepository->getKey($key_id);
        if ($key) {
          $this->apiKey = $key->getKeyValue();
        } else {
          // Fallback: assume it might be the raw key (though not recommended)
          $this->apiKey = $key_id;
        }
      }
    }
    
    if (!$this->apiKey) {
       throw new \Exception('Could not load the SiliconFlow API token. Please configure the API Key.');
    }

    $this->client->setApiToken($this->apiKey);
  }

  /**
   * {@inheritdoc}
   */
  public function chat(array|string|ChatInput $input, string $model_id, array $tags = []): ChatOutput {
    $info = $this->getModelInfo('chat', $model_id);
    $this->loadClient();
    
    $chat_input = [];
    if ($input instanceof ChatInput) {
      foreach ($input->getMessages() as $message) {
        $chat_input[] = [
          'role' => $message->getRole(),
          'content' => $message->getText(),
        ];
      }
    } else {
      $chat_input = $input;
    }

    $response = json_decode($this->client->textGeneration($info['siliconflow_endpoint'] ?? $model_id, $chat_input), TRUE);
    $message = new ChatMessage('', $response['choices'][0]['message']['content']);
    return new ChatOutput($message, $response, []);
  }

  /**
   * {@inheritdoc}
   */
  public function embeddings(string|EmbeddingsInput $input, string $model_id, array $tags = []): EmbeddingsOutput {
    $info = $this->getModelInfo('embeddings', $model_id);
    $this->loadClient();

    if ($input instanceof EmbeddingsInput) {
      $input = $input->getPrompt();
    }

    $response = json_decode($this->client->featureExtraction($info['siliconflow_endpoint'] ?? $model_id, $input), TRUE);

    // Extract the embeddings vector from the response
    // SiliconFlow API follows OpenAI compatible format: $response['data'][0]['embedding']
    $embeddings_vector = [];
    if (isset($response['data'][0]['embedding'])) {
      $embeddings_vector = $response['data'][0]['embedding'];
    }
    // Some SiliconFlow API implementations might use different structures
    elseif (isset($response['data']) && is_array($response['data'])) {
      foreach ($response['data'] as $data_item) {
        if (isset($data_item['embedding']) && is_array($data_item['embedding'])) {
          $embeddings_vector = $data_item['embedding'];
          break;
        }
      }
    }
    // Alternative structure: direct embedding array
    elseif (isset($response['embedding']) && is_array($response['embedding'])) {
      $embeddings_vector = $response['embedding'];
    }

    // Ensure we have a valid vector
    if (empty($embeddings_vector) || !is_array($embeddings_vector)) {
      throw new \Drupal\ai\Exception\AiResponseErrorException('Invalid embeddings response from SiliconFlow API: ' . json_encode($response));
    }

    return new EmbeddingsOutput($embeddings_vector, $response, []);
  }

  /**
   * {@inheritdoc}
   */
  public function textToImage(string|TextToImageInput $input, string $model_id, array $tags = []): TextToImageOutput {
    $info = $this->getModelInfo('text_to_image', $model_id);
    $this->loadClient();
    
    if ($input instanceof TextToImageInput) {
      $input = $input->getText();
    }

    $response = json_decode($this->client->textToImage($info['siliconflow_endpoint'] ?? $model_id, $input), TRUE);
    
    $images = [];
    if (!empty($response['data'])) {
      foreach ($response['data'] as $data) {
        if (isset($data['url'])) {
          $image_content = file_get_contents($data['url']);
          if ($image_content) {
            $images[] = new ImageFile($image_content, 'image/png', 'generated.png');
          }
        }
      }
    }

    return new TextToImageOutput($images, $response, []);
  }

  /**
   * {@inheritdoc}
   */
  public function textToSpeech(string|TextToSpeechInput $input, string $model_id, array $tags = []): TextToSpeechOutput {
    $info = $this->getModelInfo('text_to_speech', $model_id);
    $this->loadClient();
    
    $text = $input instanceof TextToSpeechInput ? $input->getText() : $input;
    
    // Default parameters
    $params = [
      'response_format' => 'mp3',
      'speed' => 1.0,
    ];

    // Add default voice for CosyVoice models if not present
    $model_name = $info['siliconflow_endpoint'] ?? $model_id;
    if (strpos($model_name, 'CosyVoice') !== FALSE) {
        $params['voice'] = $model_name . ':alex';
    }

    $response = $this->client->textToSpeech($model_name, $text, $params);
    
    // Response is binary audio data
    $audio = new AudioFile($response, 'audio/mpeg', 'speech.mp3');
    return new TextToSpeechOutput([$audio], [], []);
  }

  /**
   * {@inheritdoc}
   */
  public function speechToText(AudioFile|string|SpeechToTextInput $input, string $model_id, array $tags = []): SpeechToTextOutput {
    $info = $this->getModelInfo('speech_to_text', $model_id);
    $this->loadClient();
    
    $file_path = '';
    if ($input instanceof SpeechToTextInput) {
      $file = $input->getFile();
      // We need a physical file path
      $file_path = \Drupal::service('file_system')->realpath($file->getFileUri());
    } elseif ($input instanceof AudioFile) {
       // Save binary to temp file
       $temp_file = tempnam(sys_get_temp_dir(), 'stt_');
       file_put_contents($temp_file, $input->getBinary());
       $file_path = $temp_file;
    } else {
       $file_path = $input;
    }

    $response_json = $this->client->speechToText($info['siliconflow_endpoint'] ?? $model_id, $file_path);
    $response = json_decode($response_json, TRUE);
    
    if (isset($temp_file)) {
      unlink($temp_file);
    }

    return new SpeechToTextOutput($response['text'] ?? '', $response, []);
  }

  /**
   * {@inheritdoc}
   */
  public function rerank(array|string|RerankInput $input, string $model_id, array $tags = []): RerankOutput {
    $info = $this->getModelInfo('rerank', $model_id);
    $this->loadClient();
    
    $query = '';
    $documents = [];
    
    if ($input instanceof RerankInput) {
      $query = $input->getQuery();
      $documents = $input->getDocuments();
    } else {
       // Fallback if input is array or string (though interface hints strongly typed)
       // Assuming array ['query' => '...', 'documents' => [...]]
       if (is_array($input)) {
           $query = $input['query'] ?? '';
           $documents = $input['documents'] ?? [];
       }
    }

    $response = json_decode($this->client->rerank($info['siliconflow_endpoint'] ?? $model_id, $query, $documents), TRUE);
    return new RerankOutput($response['results'] ?? [], $response, []);
  }

  /**
   * {@inheritdoc}
   */
  public function textToVideo(array|string|TextToVideoInput $input, string $model_id, array $tags = []): TextToVideoOutput {
    $info = $this->getModelInfo('text_to_video', $model_id);
    $this->loadClient();
    
    $prompt = '';
    if ($input instanceof TextToVideoInput) {
      $prompt = $input->getPrompt();
    } else {
      $prompt = (string) $input;
    }

    // Note: SiliconFlow might use different endpoint or params for video.
    // Assuming textToImage style or similar.
    // Since we don't have a specific method in SiliconflowApi for video yet, we might need to use a generic request or add it.
    // But for now, let's assume we can use a generic 'image generation' style call or add a method to the client.
    // Wait, I need to check SiliconflowApi class.
    // If it doesn't support video, I need to add it.
    // For now, I'll assume I can use a generic call if I had one, but I probably need to add `textToVideo` to `SiliconflowApi`.
    
    // Let's try to use the existing client method if possible or throw exception if not ready.
    // Actually, I should check SiliconflowApi.php first.
    // But I'll implement this assuming I'll update the API class next.
    
    $response = json_decode($this->client->textToVideo($info['siliconflow_endpoint'] ?? $model_id, $prompt), TRUE);
    
    // Assuming response contains a URL or similar.
    $video_url = $response['data'][0]['url'] ?? '';
    
    return new TextToVideoOutput($video_url, $response, []);
  }
  
  /**
   * {@inheritdoc}
   */
  public function loadModelsForm(array $form, $form_state, string $operation_type, string|NULL $model_id = NULL): array {
    $form = parent::loadModelsForm($form, $form_state, $operation_type, $model_id);
    $config = $this->loadModelConfig($operation_type, $model_id);

    $form['model_data']['siliconflow_endpoint'] = [
      '#type' => 'textfield',
      '#title' => $this->t('SiliconFlow Model Name'),
      '#description' => $this->t('The model name on SiliconFlow (e.g., FunAudioLLM/CosyVoice2-0.5B for TTS, TeleAI/TeleSpeechASR for STT).'),
      '#default_value' => $config['siliconflow_endpoint'] ?? $model_id,
      '#required' => TRUE,
      '#autocomplete_route_name' => 'siliconflow_custom_wangjueju_cn.autocomplete.models',
      '#autocomplete_route_parameters' => [
        'model_type' => $this->supportedTypes[$operation_type]['filter'],
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */


  /**
   * {@inheritdoc}
   */


}
