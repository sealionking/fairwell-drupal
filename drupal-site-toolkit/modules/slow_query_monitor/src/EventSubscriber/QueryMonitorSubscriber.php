<?php
namespace Drupal\slow_query_monitor\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Drupal\Core\Database\Event\DatabaseEvent;
use Drupal\Core\Database\Event\QueryEvent;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

class QueryMonitorSubscriber implements EventSubscriberInterface {
    public static function getSubscribedEvents() {
        // Drupal 数据库查询事件 (需确保您的 Drupal 版本支持 query 事件)
        return ['database.query' => 'onQuery'];
    }

    public function onQuery(QueryEvent $event) {
        $threshold = 0.2; // 200ms
        if ($event->getExecutionTime() > $threshold) {
            \Drupal::logger('slow_query')->warning('Slow SQL: @sql (Time: @time)', [
                '@sql' => $event->getQuery(),
                '@time' => $event->getExecutionTime(),
            ]);
        }
    }
}
