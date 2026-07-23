<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Plugin\QueueWorker;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\node_export_json_md\Service\NodeExportReconcileService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @QueueWorker(
 *   id = "node_export_json_md_reconcile_worker",
 *   title = @Translation("Reconcile node exports"),
 *   cron = {"time" = 20}
 * )
 */
final class NodeExportReconcileWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface
{
    public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static
    {
        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
            $container->get('node_export_json_md.reconcile'),
        );
    }

    public function __construct(
        array $configuration,
        string $plugin_id,
        array $plugin_definition,
        private readonly NodeExportReconcileService $reconcile,
    ) {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
    }

    public function processItem($data): void
    {
        $this->reconcile->runBatch();
    }
}

