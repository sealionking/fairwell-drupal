<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\node\NodeInterface;

final class NodeExportReconcileService
{
    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly StorageBackendInterface $storage,
        private readonly ConfigFactoryInterface $configFactory,
        private readonly QueueFactory $queueFactory,
        private readonly KeyValueFactoryInterface $keyValueFactory,
        private readonly TimeInterface $time,
    ) {}

    public function enqueueOnce(): void
    {
        $this->queueFactory->get('node_export_json_md_reconcile_worker')->createItem(['action' => 'scan']);
    }

    public function runBatch(?int $limit = null): array
    {
        $config = $this->configFactory->get('node_export_json_md.settings');

        $enabled = (bool) ($config->get('reconcile_enabled') ?? true);
        if (!$enabled) {
            return [
                'ok' => true,
                'enabled' => false,
                'scanned' => 0,
                'queued' => 0,
                'missing' => 0,
            ];
        }

        $batchSize = (int) ($config->get('reconcile_batch_size') ?? 100);
        if ($batchSize < 1) {
            $batchSize = 1;
        }
        $effectiveLimit = $limit !== null ? max(1, (int) $limit) : $batchSize;

        $store = $this->keyValueFactory->get('node_export_json_md');
        $lastNid = (int) ($store->get('reconcile:last_nid') ?? 0);

        $query = $this->entityTypeManager->getStorage('node')->getQuery()
            ->accessCheck(false)
            ->condition('status', 1)
            ->sort('nid', 'ASC')
            ->range(0, $effectiveLimit);

        if ($lastNid > 0) {
            $query->condition('nid', $lastNid, '>');
        }

        $enabledBundles = $config->get('enabled_bundles') ?? [];
        if (!empty($enabledBundles)) {
            $query->condition('type', $enabledBundles, 'IN');
        }

        $nids = array_values($query->execute());
        if (empty($nids)) {
            $store->set('reconcile:last_nid', 0);
            return [
                'ok' => true,
                'enabled' => true,
                'scanned' => 0,
                'queued' => 0,
                'missing' => 0,
                'reset' => true,
            ];
        }

        $nodeStorage = $this->entityTypeManager->getStorage('node');
        $exportQueue = $this->queueFactory->get('node_export_json_md_worker');

        $scanned = 0;
        $queued = 0;
        $missing = 0;
        $maxNid = $lastNid;

        foreach ($nids as $nid) {
            $scanned++;
            $maxNid = max($maxNid, (int) $nid);

            $node = $nodeStorage->load($nid);
            if (!$node instanceof NodeInterface) {
                continue;
            }

            $paths = $this->buildRelativeExportPaths($node);
            $mdExists = $this->storage->exists($paths['md']);
            $jsonExists = $this->storage->exists($paths['json']);

            if ($mdExists && $jsonExists) {
                continue;
            }

            $missing++;
            $exportQueue->createItem(['action' => 'export', 'nid' => (int) $node->id()]);
            $queued++;
        }

        $store->set('reconcile:last_nid', $maxNid);
        $store->set('reconcile:last_run', (int) $this->time->getCurrentTime());

        return [
            'ok' => true,
            'enabled' => true,
            'scanned' => $scanned,
            'queued' => $queued,
            'missing' => $missing,
            'lastNid' => $maxNid,
        ];
    }

    private function buildRelativeExportPaths(NodeInterface $node): array
    {
        $uuid = $node->uuid();
        $subPath = $this->computeSubPath($node);
        $prefix = $subPath === '' ? '' : ($subPath . '/');

        return [
            'md' => $prefix . $uuid . '.md',
            'json' => $prefix . $uuid . '.json',
        ];
    }

    private function computeSubPath(NodeInterface $node): string
    {
        $pathStyle = $this->configFactory->get('node_export_json_md.settings')->get('path_style') ?? 'bundle';

        return match ($pathStyle) {
            'bundle' => $node->bundle(),
            'date' => $node->getCreatedTime() ? date('Y/m', $node->getCreatedTime()) : 'unknown',
            'flat' => '',
            default => $node->bundle(),
        };
    }
}
