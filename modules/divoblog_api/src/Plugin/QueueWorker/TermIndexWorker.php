<?php

declare(strict_types=1);

namespace Drupal\divoblog_api\Plugin\QueueWorker;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\divoblog_api\Service\IndexManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @QueueWorker(
 *   id = "divoblog_api_term_index",
 *   title = @Translation("Refresh term node index"),
 *   cron = {"time" = 60}
 * )
 */
class TermIndexWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface
{
    public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static
    {
        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
            $container->get('divoblog_api.index_manager'),
        );
    }

    public function __construct(
        array $configuration,
        string $plugin_id,
        array $plugin_definition,
        private readonly IndexManager $indexManager,
    ) {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
    }

    public function processItem($data): void
    {
        $tid = $data['tid'] ?? null;
        $bundle = $data['bundle'] ?? null;
        if ($tid === null || $bundle === null) {
            return;
        }

        $this->indexManager->refreshTermIndex($bundle, (int) $tid);
    }
}
