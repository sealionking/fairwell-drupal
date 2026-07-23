<?php
use Drupal\Core\DrupalKernel;
use Symfony\Component\HttpFoundation\Request;
use Drupal\Core\Site\Settings;

$app_root = __DIR__;
chdir($app_root);
$loader = require_once $app_root . '/autoload.php';

$request = Request::createFromGlobals();
Settings::initialize($app_root, 'sites/default', $loader);

$kernel = new DrupalKernel('prod', $loader);
$kernel->setSitePath('sites/default');
$kernel->boot();
$kernel->preHandle($request);

$handler = static function () use ($kernel) {
    $request = Request::createFromGlobals();
    $response = $kernel->handle($request);
    $response->send();
    $kernel->terminate($request, $response);
    
    if (function_exists('drupal_static_reset')) {
        drupal_static_reset();
    }
};

for ($nbRequests = 0; frankenphp_handle_request($handler); ++$nbRequests) {
    if ($nbRequests > 500) exit(0);
}
