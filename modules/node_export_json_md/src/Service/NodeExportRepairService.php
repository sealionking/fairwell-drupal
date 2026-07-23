<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\node\NodeInterface;

final class NodeExportRepairService
{
    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly StorageBackendInterface $storage,
        private readonly NodeExporterInterface $exporter,
        private readonly ConfigFactoryInterface $configFactory,
        private readonly LockBackendInterface $lock,
        private readonly KeyValueFactoryInterface $keyValueFactory,
        private readonly TimeInterface $time,
    ) {}

    public function checkHealthByUuid(string $uuid): array
    {
        $node = $this->loadNodeByUuid($uuid);
        if (!$node instanceof NodeInterface) {
            return [
                'ok' => true,
                'uuid' => $uuid,
                'existsInCms' => false,
                'published' => false,
                'exportable' => false,
                'mdExists' => false,
                'jsonExists' => false,
                'shouldRepair' => false,
            ];
        }

        $exportable = $this->isExportableForRepair($node);
        $paths = $this->buildRelativeExportPaths($node);

        $mdExists = $this->storage->exists($paths['md']);
        $jsonExists = $this->storage->exists($paths['json']);

        return [
            'ok' => true,
            'uuid' => $uuid,
            'nid' => (int) $node->id(),
            'bundle' => $node->bundle(),
            'published' => $node->isPublished(),
            'exportable' => $exportable,
            'mdExists' => $mdExists,
            'jsonExists' => $jsonExists,
            'shouldRepair' => $exportable && (!$mdExists || !$jsonExists),
        ];
    }

    public function exportByUuid(string $uuid): array
    {
        $node = $this->loadNodeByUuid($uuid);
        if (!$node instanceof NodeInterface) {
            return [
                'ok' => false,
                'error' => 'node_not_found',
                'uuid' => $uuid,
            ];
        }

        if (!$this->isExportableForRepair($node)) {
            return [
                'ok' => false,
                'error' => 'node_not_exportable',
                'uuid' => $uuid,
                'nid' => (int) $node->id(),
                'bundle' => $node->bundle(),
                'published' => $node->isPublished(),
            ];
        }

        $lockName = 'node_export_json_md:repair:' . $uuid;
        if (!$this->lock->acquire($lockName, 10.0)) {
            return [
                'ok' => true,
                'uuid' => $uuid,
                'nid' => (int) $node->id(),
                'bundle' => $node->bundle(),
                'exported' => false,
                'skipped' => 'locked',
            ];
        }

        try {
            $cooldown = (int) ($this->configFactory->get('node_export_json_md.settings')->get('repair_cooldown') ?? 60);
            if ($cooldown < 0) {
                $cooldown = 0;
            }

            $store = $this->keyValueFactory->get('node_export_json_md');
            $last = (int) ($store->get('repair:' . $uuid) ?? 0);
            $now = (int) $this->time->getCurrentTime();

            if ($cooldown > 0 && $last > 0 && ($now - $last) < $cooldown) {
                return [
                    'ok' => true,
                    'uuid' => $uuid,
                    'nid' => (int) $node->id(),
                    'bundle' => $node->bundle(),
                    'exported' => false,
                    'skipped' => 'cooldown',
                    'cooldownRemaining' => $cooldown - ($now - $last),
                ];
            }

            $exported = $this->exporter->exportNode($node);
            if ($exported) {
                $store->set('repair:' . $uuid, $now);
            }

            $publicFilesBase = '/sites/default/files/node_export';
            $subPath = $this->computeSubPath($node);
            $publicPrefix = $subPath === '' ? $publicFilesBase : ($publicFilesBase . '/' . $subPath);

            return [
                'ok' => (bool) $exported,
                'uuid' => $uuid,
                'nid' => (int) $node->id(),
                'bundle' => $node->bundle(),
                'exported' => (bool) $exported,
                'slug' => $this->exporter->buildSlug($node),
                'mdFile' => $publicPrefix . '/' . $uuid . '.md',
                'jsonFile' => $publicPrefix . '/' . $uuid . '.json',
            ];
        } finally {
            $this->lock->release($lockName);
        }
    }

    private function isExportableForRepair(NodeInterface $node): bool
    {
        if (!$node->isPublished()) {
            return false;
        }

        $enabledBundles = $this->configFactory->get('node_export_json_md.settings')->get('enabled_bundles') ?? [];
        if (empty($enabledBundles)) {
            return true;
        }
        return in_array($node->bundle(), $enabledBundles, true);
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

    private function loadNodeByUuid(string $uuid): ?NodeInterface
    {
        $storage = $this->entityTypeManager->getStorage('node');
        $nids = $storage->getQuery()
            ->condition('uuid', $uuid)
            ->accessCheck(false)
            ->range(0, 1)
            ->execute();

        if (empty($nids)) {
            return null;
        }

        $nid = (int) reset($nids);
        $node = $storage->load($nid);
        return $node instanceof NodeInterface ? $node : null;
    }
}
