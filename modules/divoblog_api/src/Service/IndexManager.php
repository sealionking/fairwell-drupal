<?php

declare(strict_types=1);

namespace Drupal\divoblog_api\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Render\RenderContext;
use Drupal\node\NodeInterface;
use Drupal\node_export_json_md\Service\NodeExporterInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\views\Views;

class IndexManager
{
    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly FileSystemInterface $fileSystem,
        private readonly LoggerChannelFactoryInterface $loggerFactory,
        private readonly ConfigFactoryInterface $configFactory,
        private readonly NodeExporterInterface $nodeExporter,
    ) {}

    public function onNodeChange(NodeInterface $node): void
    {
        $bundle = $node->bundle();
        $bundleConfig = $this->getBundleConfig($bundle);
        if ($bundleConfig === null) {
            return;
        }

        $tids = $this->getNodeCategoryTids($node, $bundleConfig);
        foreach ($tids as $tid) {
            $this->refreshTermIndex($bundle, (int) $tid, $bundleConfig);
        }

        $this->refreshCategoriesIndex($bundle, $bundleConfig);
    }

    public function onCategoryChange(string $vocabulary): void
    {
        $enabledBundles = $this->getEnabledBundles();
        foreach ($enabledBundles as $bundle => $bundleConfig) {
            $bundleVocab = $bundleConfig['vocabulary'] ?: $this->getDefaultVocabulary();
            if ($bundleVocab !== $vocabulary) {
                continue;
            }

            $this->refreshCategoriesIndex($bundle, $bundleConfig);

            $termStorage = $this->entityTypeManager->getStorage('taxonomy_term');
            $tids = $termStorage->getQuery()
                ->condition('vid', $vocabulary)
                ->accessCheck(false)
                ->execute();

            foreach ($tids as $tid) {
                $this->refreshTermIndex($bundle, (int) $tid, $bundleConfig);
            }
        }
    }

    public function refreshTermIndex(string $bundle, int $tid, ?array $bundleConfig = null): bool
    {
        if ($bundleConfig === null) {
            $bundleConfig = $this->getBundleConfig($bundle);
        }
        if ($bundleConfig === null) {
            return false;
        }

        $term = $this->entityTypeManager->getStorage('taxonomy_term')->load($tid);
        if (!$term instanceof TermInterface) {
            return false;
        }

        $categoryField = $bundleConfig['category_field'] ?? '';
        if ($categoryField === '') {
            $categoryField = $this->getDefaultCategoryField();
        }

        $renderer = \Drupal::service('renderer');

        $result = $renderer->executeInRenderContext(new RenderContext(), function () use ($bundle, $tid, $categoryField) {
            $view = Views::getView('divoblog_api_taxonomy_index');
            if ($view === null) {
                $this->loggerFactory->get('divoblog_api')->error('View divoblog_api_taxonomy_index not found');
                return false;
            }

            $view->setDisplay('data_export_1');

            $tidArgument = $view->getDisplay()->getOption('arguments');
            if (isset($tidArgument['tid'])) {
                $tidArgument['tid']['table'] = 'node__' . $categoryField;
                $tidArgument['tid']['field'] = $categoryField . '_target_id';
                $tidArgument['tid']['id'] = $categoryField . '_target_id';
                unset($tidArgument['tid']['plugin_id']);
                $view->getDisplay()->setOption('arguments', $tidArgument);
            }

            $view->setArguments([$bundle, $tid]);
            $view->preExecute();
            $view->execute();

            $content = $view->render('data_export_1');
            if (is_array($content)) {
                $content = $content['#markup'] ?? '';
            }
            $content = (string) $content;

            $directory = 'public://node_export/' . $bundle . '/category';
            $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

            $filePath = $directory . '/' . $tid . '.json';
            $written = file_put_contents($filePath, $content);

            if ($written === false) {
                $this->loggerFactory->get('divoblog_api')->error('Failed to write term index: @path', ['@path' => $filePath]);
                return false;
            }

            $this->loggerFactory->get('divoblog_api')->notice('Refreshed term index: @path', ['@path' => $filePath]);
            return true;
        });

        return $result;
    }

    public function refreshCategoriesIndex(string $bundle, ?array $bundleConfig = null): bool
    {
        if ($bundleConfig === null) {
            $bundleConfig = $this->getBundleConfig($bundle);
        }
        if ($bundleConfig === null) {
            return false;
        }

        $vocabulary = $bundleConfig['vocabulary'] ?: $this->getDefaultVocabulary();

        $renderer = \Drupal::service('renderer');

        $result = $renderer->executeInRenderContext(new RenderContext(), function () use ($bundle, $vocabulary) {
            $view = Views::getView('divoblog_api_categories');
            if ($view === null) {
                $this->loggerFactory->get('divoblog_api')->error('View divoblog_api_categories not found');
                return false;
            }

            $view->setDisplay('data_export_1');
            $view->setArguments([$vocabulary]);
            $view->preExecute();
            $view->execute();

            $content = $view->render('data_export_1');
            if (is_array($content)) {
                $content = $content['#markup'] ?? '';
            }
            $content = (string) $content;

            $directory = 'public://node_export/' . $bundle;
            $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

            $filePath = $directory . '/categories.json';
            $written = file_put_contents($filePath, $content);

            if ($written === false) {
                $this->loggerFactory->get('divoblog_api')->error('Failed to write categories index: @path', ['@path' => $filePath]);
                return false;
            }

            $this->loggerFactory->get('divoblog_api')->notice('Refreshed categories index: @path', ['@path' => $filePath]);
            return true;
        });

        return $result;
    }

    public function refreshAllIndexes(): int
    {
        $count = 0;
        $enabledBundles = $this->getEnabledBundles();

        foreach ($enabledBundles as $bundle => $bundleConfig) {
            if ($this->refreshCategoriesIndex($bundle, $bundleConfig)) {
                $count++;
            }

            $vocabulary = $bundleConfig['vocabulary'] ?: $this->getDefaultVocabulary();
            $termStorage = $this->entityTypeManager->getStorage('taxonomy_term');
            $tids = $termStorage->getQuery()
                ->condition('vid', $vocabulary)
                ->accessCheck(false)
                ->execute();

            foreach ($tids as $tid) {
                if ($this->refreshTermIndex($bundle, (int) $tid, $bundleConfig)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function getNodeCategoryTids(NodeInterface $node, array $bundleConfig): array
    {
        $categoryField = $bundleConfig['category_field'] ?? '';
        if ($categoryField === '') {
            $categoryField = $this->getDefaultCategoryField();
        }
        if ($categoryField === '' || !$node->hasField($categoryField) || $node->get($categoryField)->isEmpty()) {
            return [];
        }

        $tids = [];
        foreach ($node->get($categoryField) as $item) {
            if ($item->target_id !== null) {
                $tids[] = (int) $item->target_id;
            }
        }

        return $tids;
    }

    private function getEnabledBundles(): array
    {
        return $this->configFactory->get('divoblog_api.settings')->get('enabled_bundles') ?? [];
    }

    private function getBundleConfig(string $bundle): ?array
    {
        $enabled = $this->getEnabledBundles();
        return $enabled[$bundle] ?? null;
    }

    private function getDefaultVocabulary(): string
    {
        return $this->configFactory->get('divoblog_api.settings')->get('default_vocabulary') ?? 'category';
    }

    private function getDefaultCategoryField(): string
    {
        return $this->configFactory->get('divoblog_api.settings')->get('default_category_field') ?? '';
    }
}
