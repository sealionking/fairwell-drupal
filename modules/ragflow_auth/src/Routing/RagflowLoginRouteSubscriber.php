<?php

namespace Drupal\ragflow_auth\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

class RagflowLoginRouteSubscriber extends RouteSubscriberBase {
  protected function alterRoutes(RouteCollection $collection) {
    $userLoginRoute = $collection->get('user.login');
    if ($userLoginRoute) {
      $userLoginRoute->setDefault('_controller', '\Drupal\ragflow_auth\Controller\RagflowLoginController::usernamePasswordLogin');
    }
  }
}
