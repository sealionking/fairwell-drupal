<?php

namespace Drupal\siliconflow_custom_wangjueju_cn;

use GuzzleHttp\Client;
use GuzzleHttp\RequestOptions;

/**
 * Custom Siliconflow API with STT and TTS support.
 */
class SiliconflowApi {

  /**
   * The http client.
   */
  protected Client $client;

  /**
   * API Token.
   */
  private string $apiToken;

  /**
   * The serverless base path.
   */
  private string $serverless = 'https://api.siliconflow.cn/v1';

  /**
   * Constructs a new Siliconflow object.
   *
   * @param \GuzzleHttp\Client $client
   *   Http client.
   */
  public function __construct(Client $client) {
    $this->client = $client;
  }

  /**
   * Set the API token.
   *
   * @param string $apiToken
   *   The API token.
   */
  public function setApiToken($apiToken) {
    $this->apiToken = $apiToken;
  }

  /**
   * Makes a Text-To-Image call.
   */
  public function textToImage($endpoint, $prompt, $useCache = TRUE, $waitForModel = FALSE) {
    $apiEndPoint = $this->finalEndpoint('/images/generations');
    $response = $this->makeRequest($apiEndPoint, [
      'model' => $endpoint,
      'prompt' => $prompt,
      'image_size' => '1024x1024',
      'batch_size' => 1,
      'num_inference_steps' => 20,
      'guidance_scale' => 7.5,
    ]);
    return $response;
  }

  /**
   * Makes a Text-To-Speech call.
   *
   * @param string $model
   *   The model name.
   * @param string $input
   *   The text to convert to speech.
   * @param array $parameters
   *   Additional parameters (voice, speed, etc).
   *
   * @return string
   *   The audio binary data.
   */
  public function textToSpeech($model, $input, array $parameters = []) {
    $apiEndPoint = $this->finalEndpoint('/audio/speech');
    
    $json = [
      'model' => $model,
      'input' => $input,
    ] + $parameters;

    return $this->makeRequest($apiEndPoint, $json);
  }

  /**
   * Makes a Speech-To-Text call.
   *
   * @param string $model
   *   The model name.
   * @param string $filePath
   *   The path to the audio file.
   *
   * @return string
   *   The JSON response containing the transcription.
   */
  public function speechToText($model, $filePath) {
    $apiEndPoint = $this->finalEndpoint('/audio/transcriptions');
    
    if (empty($this->apiToken)) {
      throw new \Exception('No Siliconflow API token found.');
    }

    $options = [
      'headers' => [
        'Authorization' => 'Bearer ' . $this->apiToken,
      ],
      'multipart' => [
        [
          'name' => 'model',
          'contents' => $model,
        ],
        [
          'name' => 'file',
          'contents' => fopen($filePath, 'r'),
          'filename' => basename($filePath),
        ],
      ],
      'connect_timeout' => 120,
      'read_timeout' => 120,
    ];

    $response = $this->client->post($apiEndPoint, $options);
    return $response->getBody()->getContents();
  }

  /**
   * Makes a Text Generation task call (Chat).
   */
  public function textGeneration($endpoint, $prompt, array $parameters = []) {
    $apiEndPoint = $this->finalEndpoint('/chat/completions');
    // Handle chat messages format if prompt is an array/string
    $messages = is_array($prompt) ? $prompt : [
      [
        'role' => 'user',
        'content' => $prompt,
      ],
    ];
    
    return $this->makeRequest($apiEndPoint, [
      'model' => $endpoint,
      'messages' => $messages,
    ]);
  }

  /**
   * Makes an Feature Extraction task call (Embeddings).
   */
  public function featureExtraction($endpoint, $prompt) {
    $apiEndPoint = $this->finalEndpoint('/embeddings');
    return $this->makeRequest($apiEndPoint, [
      'model' => $endpoint,
      'input' => $prompt,
    ]);
  }

  /**
   * Makes a Rerank call.
   */
  public function rerank($model, $query, $documents, $top_n = NULL) {
    $apiEndPoint = $this->finalEndpoint('/rerank');
    $json = [
      'model' => $model,
      'query' => $query,
      'documents' => $documents,
    ];
    if ($top_n) {
      $json['top_n'] = $top_n;
    }
    return $this->makeRequest($apiEndPoint, $json);
  }

  /**
   * Makes a Text-To-Video call.
   */
  public function textToVideo($model, $prompt, array $parameters = []) {
    // Note: Endpoint might vary. Assuming /video/generations or similar based on standard practices.
    // If SiliconFlow uses a different one, this might need adjustment.
    // Based on LTX-Video examples, it might be /video/generations or /images/generations with specific model.
    // Let's try /video/generations.
    $apiEndPoint = $this->finalEndpoint('/video/generations');
    
    $json = [
      'model' => $model,
      'prompt' => $prompt,
    ] + $parameters;

    return $this->makeRequest($apiEndPoint, $json);
  }

  /**
   * Is endpoint a serverless endpoint or a dedicated url.
   */
  protected function finalEndpoint($endpoint) {
    if (strpos($endpoint, 'https://') === 0 || strpos($endpoint, 'http://') === 0) {
      return $endpoint;
    }
    return $this->serverless . $endpoint;
  }

  /**
   * Make Siliconflow call.
   */
  protected function makeRequest($apiEndPoint, $json = NULL, $file = NULL, $method = 'POST') {
    if (empty($this->apiToken)) {
      throw new \Exception('No Siliconflow API token found.');
    }

    $options = [
      'connect_timeout' => 120,
      'read_timeout' => 120,
      'headers' => [
        'Authorization' => 'Bearer ' . $this->apiToken,
      ],
    ];

    if ($json) {
      $options['json'] = $json;
    }

    if ($file) {
      $options['body'] = fopen($file, 'r');
    }

    $res = $this->client->request($method, $apiEndPoint, $options);
    return $res->getBody()->getContents();
  }

}
