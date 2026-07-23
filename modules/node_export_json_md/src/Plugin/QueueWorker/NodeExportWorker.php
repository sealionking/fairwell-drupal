<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Plugin\QueueWorker;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\node_export_json_md\Service\NodeExporterInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @QueueWorker(
 *   id = "node_export_json_md_worker",
 *   title = @Translation("Export node to JSON and Markdown"),
 *   cron = {"time" = 60}
 * )
 */
class NodeExportWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface
{
    public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static
    {
        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
            $container->get('entity_type.manager'),
            $container->get('node_export_json_md.exporter'),
        );
    }

    public function __construct(
        array $configuration,
        string $plugin_id,
        array $plugin_definition,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly NodeExporterInterface $nodeExporter,
    ) {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
    }

    public function processItem($data): void
    {
        if (!isset($data['action']) || !isset($data['nid'])) {
            return;
        }

        // Handle delete asynchronously - we need to fetch the node if it still exists (rare but possible), 
        // but typically hook_entity_delete passes a fully loaded entity that's about to be deleted.
        // It's actually better to NOT async delete if we need the entity object, or we need a specialized delete service that just takes UUID/bundle.
        // Since delete is fast, we will leave delete synchronous for now and only async export.
        
        if ($data['action'] === 'export') {
            $node = $this->entityTypeManager->getStorage('node')->load($data['nid']);
            if ($node instanceof NodeInterface) {
                $this->nodeExporter->exportNode($node);
            }
        }
    }
}
