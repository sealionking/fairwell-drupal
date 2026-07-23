<?php

namespace Drupal\tts_backend\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\node\NodeInterface;
use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\ai\OperationType\TextToSpeech\TextToSpeechInput;

/**
 * Pure Backend Service for Text-to-Speech operations.
 */
class TtsBackendService {

  protected $configFactory;
  protected $fileSystem;
  protected $logger;
  protected $cache;
  protected $aiProviderManager;
  protected $fileUrlGenerator;
  protected $moduleHandler;

  public function __construct(
    ConfigFactoryInterface $config_factory,
    FileSystemInterface $file_system,
    LoggerChannelFactoryInterface $logger_factory,
    CacheBackendInterface $cache,
    PluginManagerInterface $ai_provider_manager,
    FileUrlGeneratorInterface $file_url_generator,
    ModuleHandlerInterface $module_handler
  ) {
    $this->configFactory = $config_factory;
    $this->fileSystem = $file_system;
    $this->logger = $logger_factory->get('tts_backend');
    $this->cache = $cache;
    $this->aiProviderManager = $ai_provider_manager;
    $this->fileUrlGenerator = $file_url_generator;
    $this->moduleHandler = $module_handler;
  }

  /**
   * Generate speech audio from text and return file info.
   */
  public function generateSpeech(string $text, array $options = [], $context = []): ?array {
    // 1. Prepare Text
    $text = trim(strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    
    // Hook: Allow other modules to alter text.
    $this->moduleHandler->alter('tts_backend_text', $text, $context);
    
    if (empty($text)) return NULL;

    // 2. Cache Check
    $cache_key = 'tts_backend:' . md5($text . serialize($options));
    if ($cached = $this->cache->get($cache_key)) {
      return $cached->data;
    }

    // 3. Configuration & Hooks
    $ai_config = $this->configFactory->get('ai.settings');
    $config = [
      'provider' => $options['provider'] ?? $ai_config->get('default_providers.text_to_speech.provider_id'),
      'model' => $options['model'] ?? $ai_config->get('default_providers.text_to_speech.model_id'),
      'voice' => $options['voice'] ?? 'default',
      'format' => $options['format'] ?? 'mp3',
    ];

    // Hook: Allow other modules to alter TTS config (e.g. change voice based on node type).
    $this->moduleHandler->alter('tts_backend_config', $config, $context);

    try {
      if (!$config['provider']) throw new \Exception('No TTS provider configured.');

      $input = new TextToSpeechInput($text);
      $provider = $this->aiProviderManager->createInstance($config['provider'], ['voice' => $config['voice']]);
      $output = $provider->textToSpeech($input, $config['model']);

      $audio_files = $output->getNormalized();
      if (empty($audio_files)) return NULL;

      $audio_data = reset($audio_files)->getBinary();
      
      // 4. Storage
      $dir = 'public://tts_backend';
      $this->fileSystem->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY);
      $filename = 'tts_' . md5($text) . '.' . $config['format'];
      $uri = $dir . '/' . $filename;
      $this->fileSystem->saveData($audio_data, $uri, FileSystemInterface::EXISTS_REPLACE);

      $result = [
        'uri' => $uri,
        'url' => $this->fileUrlGenerator->generateAbsoluteString($uri),
        'generated_at' => time(),
        'config' => $config,
      ];

      // Hook: React after audio generation.
      $this->moduleHandler->invokeAll('tts_backend_audio_generated', [$result, $context]);

      $this->cache->set($cache_key, $result, time() + 3600 * 24 * 7);
      return $result;
    }
    catch (\Exception $e) {
      $this->logger->error('TTS Backend Error: @message', ['@message' => $e->getMessage()]);
      return NULL;
    }
  }

  /**
   * Helper to generate speech from a specific node field (e.g. field_reading_aloud).
   */
  public function generateNodeSpeech(NodeInterface $node, string $field_name = 'field_reading_aloud', array $options = []): ?array {
    if (!$node->hasField($field_name) || $node->get($field_name)->isEmpty()) {
      return NULL;
    }
    
    $text = $node->get($field_name)->value;
    $context = ['node' => $node, 'field' => $field_name];
    
    return $this->generateSpeech($text, $options, $context);
  }
}