<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Drush\Commands;

use Drupal\node\NodeInterface;
use Drupal\node_export_json_md\Service\NodeExporterInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class NodeExportCommands extends DrushCommands
{
    public function __construct(
        private readonly NodeExporterInterface $nodeExporter,
    ) {
        parent::__construct();
    }

    public static function create(ContainerInterface $container): static
    {
        return new static(
            $container->get('node_export_json_md.exporter'),
        );
    }

    #[CLI\Command(name: 'node-export:export', aliases: ['ne-export'])]
    #[CLI\Argument(name: 'nid', description: 'A specific node ID to export.')]
    #[CLI\Option(name: 'bundle', description: 'Export all nodes of a given content type.')]
    #[CLI\Option(name: 'all', description: 'Export all nodes.')]
    #[CLI\Usage(name: 'node-export:export 42', description: 'Export a single node by ID.')]
    #[CLI\Usage(name: 'node-export:export --bundle=article', description: 'Export all article nodes.')]
    #[CLI\Usage(name: 'node-export:export --all', description: 'Export all nodes.')]
    public function export(?string $nid = null, array $options = ['bundle' => null, 'all' => false]): void
    {
        if ($nid !== null) {
            $node = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
            if (!$node instanceof NodeInterface) {
                $this->logger()->error("Node @nid not found.", ['@nid' => $nid]);
                return;
            }
            $result = $this->nodeExporter->exportNode($node);
            if ($result) {
                $this->logger()->success("Exported node @nid.", ['@nid' => $nid]);
            } else {
                $this->logger()->error("Failed to export node @nid.", ['@nid' => $nid]);
            }
            return;
        }

        $bundle = $options['bundle'];
        $all = $options['all'];

        if (!$all && $bundle === null) {
            $this->logger()->error('Provide a node ID, --bundle, or --all.');
            return;
        }

        $count = $this->nodeExporter->exportAll($bundle);
        $this->logger()->success("Exported {$count} nodes.");
    }
}
