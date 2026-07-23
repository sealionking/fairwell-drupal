<?php

namespace Drupal\divopal_ai_gateway\HttpMiddleware;

use Drupal\Core\Site\Settings;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\RequestInterface;

/**
 * Middleware to redirect AI provider requests to Cloudflare AI Gateway.
 */
class AiGatewayMiddleware {

  /**
   * Invokable handler for Guzzle middleware.
   */
  public function __invoke() {
    return function (callable $handler) {
      return function (RequestInterface $request, array $options) use ($handler) {
        $uri = $request->getUri();
        $host = $uri->getHost();

        // Set your Cloudflare account ID and AI Gateway ID in settings.php:
        //   $settings['divopal_cf_account_id'] = '...';
        //   $settings['divopal_cf_gateway_id'] = '...';
        $account_id = Settings::get('divopal_cf_account_id', 'CHANGE_ME');
        $gateway_id = Settings::get('divopal_cf_gateway_id', 'CHANGE_ME');

        $provider_map = [
          'api.openai.com' => 'openai',
          'generativelanguage.googleapis.com' => 'google-ai-studio',
          'api.anthropic.com' => 'anthropic',
        ];

        if (isset($provider_map[$host])) {
          $provider = $provider_map[$host];
          $path = ltrim($uri->getPath(), '/');
          $original_url = (string) $uri;

          // Construct the new Cloudflare Gateway URL.
          $new_uri_string = sprintf(
            'https://gateway.ai.cloudflare.com/v1/%s/%s/%s/%s',
            $account_id,
            $gateway_id,
            $provider,
            $path
          );

          $new_uri = new Uri($new_uri_string);
          // Preserve query parameters.
          if ($uri->getQuery()) {
            $new_uri = $new_uri->withQuery($uri->getQuery());
          }

          $request = $request->withUri($new_uri);

          // Log the redirection for debugging
          \Drupal::logger('divopal_ai_gateway')->info('AI request redirected: @original_url to @new_url', [
            '@original_url' => $original_url,
            '@new_url' => $new_uri_string,
          ]);
        }

        return $handler($request, $options);
      };
    };
  }

}
