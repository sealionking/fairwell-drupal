<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Routes for autocomplete responses for Custom SiliconFlow Provider.
 */
class SiliconflowCustomAutocomplete extends ControllerBase {

  /**
   * Handler for autocomplete request.
   */
  public function models(Request $request) {
    $type = $request->query->get('model_type');
    $search = $request->query->get('q');
    $results = [];

    // Get API Key from custom module settings
    $config = \Drupal::config('siliconflow_custom_wangjueju_cn.settings');
    $key_id = $config->get('api_key');
    
    if (!$key_id) {
        return new JsonResponse([]);
    }

    $key_entity = \Drupal::service('key.repository')->getKey($key_id);
    $api_key = $key_entity ? $key_entity->getKeyValue() : $key_id;

    // Try to get models.
    if (!empty($type) && strlen($search) > 0) {
      // Note: SiliconFlow API uses 'sub_type' parameter for most types, but 'type=audio' for audio models
      $url = "https://api.siliconflow.cn/v1/models?sub_type=$type";
      
      if ($type === 'audio-speech' || $type === 'audio-transcriptions') {
          $url = "https://api.siliconflow.cn/v1/models?type=audio";
      } elseif ($type === 'reranker') {
          // Rerank uses sub_type=reranker, which is default behavior, so no change needed unless we want to be explicit.
          // But let's ensure it works.
          $url = "https://api.siliconflow.cn/v1/models?sub_type=reranker";
      } elseif ($type === 'to-video') {
          // User suggested types=to-video.
          $url = "https://api.siliconflow.cn/v1/models?types=to-video";
      }

      try {
          $request = \Drupal::httpClient()->get($url, [
            'headers' => [
              'Authorization' => 'Bearer ' . $api_key,
              'Accept' => 'application/json',
            ],
          ]);
          $response = Json::decode($request->getBody()->getContents());
          
          if (isset($response['data'])) {
              foreach ($response['data'] as $model) {
                if (stripos($model['id'], $search) !== FALSE) {
                  $results[] = [
                      'value' => $model['id'],
                      'label' => $model['id'],
                  ];
                }
              }
          }
      } catch (\Exception $e) {
          // Log error but return empty results
          \Drupal::logger('siliconflow_custom')->error('Autocomplete error: @message', ['@message' => $e->getMessage()]);
      }
    }

    // Response.
    return new JsonResponse($results);
  }

}
