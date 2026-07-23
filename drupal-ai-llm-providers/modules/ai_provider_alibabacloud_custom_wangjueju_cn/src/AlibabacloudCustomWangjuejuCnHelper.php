<?php

namespace Drupal\ai_provider_alibabacloud_custom_wangjueju_cn;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;

/**
 * Helper service for Alibaba Cloud Custom Provider operations.
 */
class AlibabacloudCustomWangjuejuCnHelper {

  use StringTranslationTrait;

  /**
   * The messenger service.
   *
   * @var \Drupal\Core\Messenger\MessengerInterface
   */
  protected MessengerInterface $messenger;

  /**
   * The HTTP client.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected ClientInterface $httpClient;

  /**
   * The logger factory.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  protected LoggerChannelFactoryInterface $loggerFactory;

  /**
   * Constructs a new AlibabaCloudHelper object.
   *
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   * @param \GuzzleHttp\ClientInterface $http_client
   *   The HTTP client service.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory service.
   */
  public function __construct(
    MessengerInterface $messenger,
    ClientInterface $http_client,
    LoggerChannelFactoryInterface $logger_factory,
  ) {
    $this->messenger = $messenger;
    $this->httpClient = $http_client;
    $this->loggerFactory = $logger_factory;
  }

  /**
   * Gets the base URL for the API based on mode and region.
   *
   * @param string $mode
   *   The API mode ('compatible' or 'native').
   * @param string $region
   *   The region ('intl' or 'cn').
   *
   * @return string
   *   The base URL.
   */
  public function getBaseUrl(string $mode, string $region): string {
    $urls = [
      'compatible' => [
        'intl' => 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1',
        'cn' => 'https://dashscope.aliyuncs.com/compatible-mode/v1',
      ],
      'native' => [
        'intl' => 'https://dashscope-intl.aliyuncs.com/api/v1',
        'cn' => 'https://dashscope.aliyuncs.com/api/v1',
      ],
    ];

    return $urls[$mode][$region] ?? $urls['compatible']['intl'];
  }

  /**
   * Tests the API connection with the provided configuration.
   *
   * @param string $api_key
   *   The API key to test.
   * @param string $mode
   *   The API mode.
   * @param string $region
   *   The region.
   *
   * @return bool
   *   TRUE if the connection is successful, FALSE otherwise.
   */
  public function testConnection(string $api_key, string $mode, string $region): bool {
    $base_url = $this->getBaseUrl($mode, $region);

    try {
      if ($mode === 'compatible') {
        $url = $base_url . '/chat/completions';
        $payload = [
          'model' => 'qwen-turbo',
          'messages' => [
            ['role' => 'user', 'content' => 'Test'],
          ],
          'max_tokens' => 10,
        ];
      }
      else {
        $url = $base_url . '/services/aigc/text-generation/generation';
        $payload = [
          'model' => 'qwen-turbo',
          'input' => [
            'messages' => [
              ['role' => 'user', 'content' => 'Test'],
            ],
          ],
          'parameters' => [
            'max_tokens' => 10,
          ],
        ];
      }

      $response = $this->httpClient->request('POST', $url, [
        'headers' => [
          'Authorization' => 'Bearer ' . $api_key,
          'Content-Type' => 'application/json',
        ],
        'json' => $payload,
        'timeout' => 10,
      ]);

      $body = Json::decode($response->getBody()->getContents());

      // Check for valid response structure.
      if ($mode === 'compatible') {
        return isset($body['choices']);
      }
      else {
        return isset($body['output']);
      }
    }
    catch (RequestException $e) {
      $logger = $this->loggerFactory->get('ai_provider_alibabacloud_custom_wangjueju_cn');
      $logger->error('API connection test failed: @message', ['@message' => $e->getMessage()]);

      if ($e->getCode() === 401) {
        $this->messenger->addError($this->t('Invalid API key. Please check your Alibaba Cloud Custom Provider API key.'));
      }
      elseif ($e->getCode() === 403) {
        $this->messenger->addError($this->t('Access denied. Please verify your API key permissions.'));
      }
      else {
        $this->messenger->addError($this->t('Connection failed: @message', ['@message' => $e->getMessage()]));
      }

      return FALSE;
    }
  }

  /**
   * Gets available models for the configured region.
   *
   * @return array
   *   Array of available models.
   */
  public function getAvailableModels(): array {
    // Alibaba Cloud Custom Provider doesn't provide a models list endpoint.
    // Return predefined models based on documentation.
    return [
      'qwen-max' => 'Qwen Max (Most Powerful)',
      'qwen-plus' => 'Qwen Plus (Balanced)',
      'qwen-turbo' => 'Qwen Turbo (Fast)',
      'qwen-flash' => 'Qwen Flash (Simple & Fast)',
      'qwen-coder' => 'Qwen Coder (Code Generation)',
      'text-embedding-v1' => 'Text Embedding v1',
      'text-embedding-v2' => 'Text Embedding v2',
      'text-embedding-v3' => 'Text Embedding v3',
      'text-embedding-v4' => 'Text Embedding v4 (Latest)',
      'qwen-tts' => 'Qwen TTS',
      'qwen3-tts-flash-2025-09-18' => 'Qwen3 TTS Flash (2025-09-18)',
      'cosyvoice-v1' => 'CosyVoice v1 (高音质，多音色)',
    ];
  }

  /**
   * Gets available voices for Qwen-TTS legacy models.
   *
   * @return array
   *   Array of voice IDs and labels.
   */
  public function getQwenTtsLegacyVoiceOptions(): array {
    return [
      'Cherry' => '芊悦 (Sunny, friendly, natural young lady)',
      'Serena' => '苏瑶 (Gentle young lady)',
      'Ethan' => '晨煦 (Standard Mandarin, with a slight northern accent. Sunny, warm, energetic, vigorous)',
      'Chelsie' => '千雪 (Anime virtual girlfriend)',
    ];
  }

  /**
   * Gets available voices for Qwen3-TTS-Flash models.
   *
   * @return array
   *   Array of voice IDs and labels.
   */
  public function getQwen3TtsFlashVoiceOptions(): array {
    return [
      'Cherry' => '芊悦 (Sunny, friendly, natural young lady)',
      'Ethan' => '晨煦 (Standard Mandarin, with a slight northern accent. Sunny, warm, energetic, vigorous)',
      'Nofish' => '不吃鱼 (Designer who cannot roll her tongue)',
      'Jennifer' => '詹妮弗 (Brand-level, cinematic American female voice)',
      'Ryan' => '甜茶 (Full rhythm, explosive acting, real and dynamic)',
      'Katerina' => '卡捷琳娜 (Imperial sister voice, with lingering charm)',
      'Elias' => '墨讲师 (Maintains academic rigor, transforms complex knowledge into digestible cognitive modules through storytelling techniques)',
      'Jada' => '上海-阿珍 (Lively Shanghai auntie)',
      'Dylan' => '北京-晓东 (Boy growing up in Beijing hutongs)',
      'Sunny' => '四川-晴儿 (Sweet Sichuan girl)',
      'Li' => '南京-老李 (Patient yoga teacher)',
      'Marcus' => '陕西-秦川 (Authentic Shaanbei man)',
      'Roy' => '闽南-阿杰 (Humorous and straightforward, lively Taiwanese boy image)',
      'Peter' => '天津-李彼得 (Tianjin cross-talk, professional supporter)',
      'Rocky' => '粤语-阿强 (Humorous and witty Ah Qiang, chatting online)',
      'Kiki' => '粤语-阿清 (Sweet Hong Kong girl friend)',
      'Eric' => '四川-程川 (A detached Sichuan Chengdu man)',
    ];
  }

  /**
   * Gets available voices for CosyVoice models.
   *
   * @return array
   *   Array of voice IDs and and labels.
   */
  public function getCosyVoiceOptions(): array {
    return [
      'longwan' => '龙婉 (温柔女声)',
      'longcheng' => '龙程 (沉稳男声)',
      'longhua' => '龙花 (优雅女声)',
      'longxiaochun' => '龙小春 (活泼女声)',
      'longxiaochun_v2' => '龙小春V2 (增强活泼女声)',
      'longanyang' => '龙安阳 (中性)',
      'longmiao' => '龙苗 (可爱童声)',
      'longshu' => '龙叔 (成熟男声)',
      'longshuo' => '龙朔 (专业男声)',
      'longtian' => '龙天 (低沉男声)',
      'longyue' => '龙悦 (柔美女声)',
      'longyulv' => '龙与律 (说唱女声)',
    ];
  }

  /**
   * Gets available voices for a given model ID.
   *
   * @param string $model_id
   *   The ID of the model.
   *
   * @return array
   *   An associative array of voice IDs and their labels.
   */
  public function getVoiceOptionsForModel(string $model_id): array {
    return match($model_id) {
      'qwen-tts' => $this->getQwenTtsLegacyVoiceOptions(),
      'qwen3-tts-flash-2025-09-18' => $this->getQwen3TtsFlashVoiceOptions(),
      'cosyvoice-v1' => $this->getCosyVoiceOptions(),
      default => $this->getQwenTtsLegacyVoiceOptions(), // Fallback to Qwen-TTS legacy voices
    };
  }
}