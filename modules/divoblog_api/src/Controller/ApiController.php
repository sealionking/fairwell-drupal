<?php

declare(strict_types=1);

namespace Drupal\divoblog_api\Controller;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\node\NodeInterface;
use Drupal\node_export_json_md\Service\NodeExporterInterface;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApiController implements ContainerInjectionInterface
{
    private const CACHE_TAG_PREFIX = 'divoblog_api';

    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly CacheBackendInterface $cache,
        private readonly NodeExporterInterface $nodeExporter,
        private readonly ConfigFactoryInterface $configFactory,
        private readonly FileSystemInterface $fileSystem,
    ) {}

    public static function create(ContainerInterface $container): static
    {
        return new static(
            $container->get('entity_type.manager'),
            $container->get('cache.default'),
            $container->get('node_export_json_md.exporter'),
            $container->get('config.factory'),
            $container->get('file_system'),
        );
    }

    public function index(Request $request): JsonResponse
    {
        $enabledBundles = $this->getEnabledBundles();
        if (empty($enabledBundles)) {
            return new JsonResponse(['error' => 'No bundles configured'], 503);
        }

        $offset = (int) $request->query->get('offset', 0);
        $limit = (int) $request->query->get('limit', 0);

        $cid = self::CACHE_TAG_PREFIX . ':all:o' . $offset . ':l' . $limit;

        if ($cached = $this->cache->get($cid)) {
            return new JsonResponse($cached->data, 200, ['X-Cache' => 'HIT']);
        }

        $data = [];
        foreach (array_keys($enabledBundles) as $bundle) {
            $bundleData = $this->loadBundleNodes($bundle, null, $offset, $limit);
            $data[$bundle] = $bundleData;
        }

        $this->cache->set($cid, $data, CacheBackendInterface::CACHE_PERMANENT, $this->getCacheTags());

        return new JsonResponse($data);
    }

    public function bundleIndex(Request $request, string $bundle): JsonResponse
    {
        $bundleConfig = $this->getBundleConfig($bundle);
        if ($bundleConfig === null) {
            return new JsonResponse(['error' => 'Bundle not served by this API'], 404);
        }

        $category = $request->query->get('category');
        $offset = (int) $request->query->get('offset', 0);
        $limit = (int) $request->query->get('limit', 0);

        $tid = null;
        if ($category) {
            $vocabulary = $bundleConfig['vocabulary'] ?: $this->configFactory->get('divoblog_api.settings')->get('default_vocabulary') ?: 'category';
            $tid = $this->getValidCategoryTermId($category, $vocabulary);
            if (!$tid) {
                return new JsonResponse(['error' => 'Category not found'], 404);
            }
        }

        $cacheSuffix = $category ? ':' . md5((string) $category) : '';
        $cacheSuffix .= ":o{$offset}:l{$limit}";
        $cid = self::CACHE_TAG_PREFIX . ':bundle:' . $bundle . $cacheSuffix;

        if ($cached = $this->cache->get($cid)) {
            return new JsonResponse($cached->data, 200, ['X-Cache' => 'HIT']);
        }

        $data = $this->loadBundleNodes($bundle, $tid, $offset, $limit, $bundleConfig);

        $this->cache->set($cid, $data, CacheBackendInterface::CACHE_PERMANENT, $this->getCacheTags($bundle));

        return new JsonResponse($data);
    }

    public function categories(string $bundle): JsonResponse
    {
        $bundleConfig = $this->getBundleConfig($bundle);
        if ($bundleConfig === null) {
            return new JsonResponse(['error' => 'Bundle not served by this API'], 404);
        }

        $filePath = 'public://node_export/' . $bundle . '/categories.json';
        $realPath = $this->fileSystem->realpath($filePath);
        if ($realPath !== false && file_exists($realPath)) {
            $content = file_get_contents($realPath);
            if ($content !== false) {
                $data = json_decode($content, true);
                if ($data !== null) {
                    return new JsonResponse($data, 200, ['X-Source' => 'static-file']);
                }
            }
        }

        $vocabulary = $bundleConfig['vocabulary'] ?: $this->configFactory->get('divoblog_api.settings')->get('default_vocabulary') ?: 'category';

        $cid = self::CACHE_TAG_PREFIX . ':categories:' . $bundle;

        if ($cached = $this->cache->get($cid)) {
            return new JsonResponse($cached->data, 200, ['X-Cache' => 'HIT']);
        }

        $termStorage = $this->entityTypeManager->getStorage('taxonomy_term');
        $tids = $termStorage->getQuery()
            ->condition('vid', $vocabulary)
            ->accessCheck(false)
            ->sort('name', 'ASC')
            ->execute();

        $terms = $termStorage->loadMultiple($tids);
        $data = [];
        foreach ($terms as $term) {
            if ($term instanceof TermInterface) {
                $data[] = [
                    'tid' => (int) $term->id(),
                    'uuid' => $term->uuid(),
                    'name' => $term->label(),
                    'slug' => strtolower((string) preg_replace('/\s+/', '-', $term->label())),
                ];
            }
        }

        $this->cache->set($cid, $data, CacheBackendInterface::CACHE_PERMANENT, $this->getCacheTags($bundle));

        return new JsonResponse($data);
    }

    public function termIndex(string $bundle, int $tid): JsonResponse
    {
        $bundleConfig = $this->getBundleConfig($bundle);
        if ($bundleConfig === null) {
            return new JsonResponse(['error' => 'Bundle not served by this API'], 404);
        }

        $filePath = 'public://node_export/' . $bundle . '/category/' . $tid . '.json';
        $realPath = $this->fileSystem->realpath($filePath);
        if ($realPath !== false && file_exists($realPath)) {
            $content = file_get_contents($realPath);
            if ($content !== false) {
                $data = json_decode($content, true);
                if ($data !== null) {
                    return new JsonResponse($data, 200, ['X-Source' => 'static-file']);
                }
            }
        }

        $cid = self::CACHE_TAG_PREFIX . ':term:' . $bundle . ':' . $tid;

        if ($cached = $this->cache->get($cid)) {
            return new JsonResponse($cached->data, 200, ['X-Cache' => 'HIT']);
        }

        $nodes = $this->loadPublishedNodes($bundle, $tid, $bundleConfig);
        $data = array_values(array_map(fn(NodeInterface $n) => $this->buildIndexEntry($n), $nodes));

        $this->cache->set($cid, $data, CacheBackendInterface::CACHE_PERMANENT, $this->getCacheTags($bundle));

        return new JsonResponse($data);
    }

    public function export(string $nid, string $format): Response
    {
        $node = $this->entityTypeManager->getStorage('node')->load($nid);
        if (!$node instanceof NodeInterface) {
            return new JsonResponse(['error' => 'Node not found'], 404);
        }

        $bundleConfig = $this->getBundleConfig($node->bundle());
        if ($bundleConfig === null) {
            return new JsonResponse(['error' => 'Bundle not served by this API'], 403);
        }

        $title = $node->getTitle();
        $safeTitle = (string) preg_replace('/[^\w\x{4e00}-\x{9fff}\-]/u', '_', $title);

        $mdContent = $this->nodeExporter->buildMarkdownContent($node);

        return match ($format) {
            'md' => $this->exportMd($mdContent, $safeTitle),
            default => new JsonResponse(['error' => 'Unsupported format. Only "md" is supported.'], 400),
        };
    }

    private function buildIndexEntry(NodeInterface $node): array
    {
        return [
            'uuid' => $node->uuid(),
            'slug' => $this->nodeExporter->buildSlug($node),
            'url' => $this->nodeExporter->buildNodeUrl($node),
            'title' => $node->label(),
            'type' => $node->bundle(),
            'author' => $node->getOwner()?->getDisplayName() ?? '',
            'sticky' => $node->isSticky(),
            'promote' => $node->isPromoted(),
            'created' => date('c', (int) $node->getCreatedTime()),
        ];
    }

    private function loadBundleNodes(string $bundle, ?int $categoryTid, int $offset, int $limit, ?array $bundleConfig = null): array
    {
        $nodes = $this->loadPublishedNodes($bundle, $categoryTid, $bundleConfig);
        $entries = array_values(array_map(fn(NodeInterface $n) => $this->buildIndexEntry($n), $nodes));

        if ($limit > 0) {
            $paged = array_slice($entries, $offset, $limit);
            $nextOffset = count($paged) === $limit ? $offset + $limit : null;
            return [
                'nodes' => $paged,
                'total' => count($entries),
                'nextOffset' => $nextOffset,
            ];
        }

        return [
            'nodes' => $entries,
            'total' => count($entries),
        ];
    }

    private function loadPublishedNodes(string $bundle, ?int $categoryTid = null, ?array $bundleConfig = null): array
    {
        $storage = $this->entityTypeManager->getStorage('node');
        $query = $storage->getQuery()
            ->condition('type', $bundle)
            ->condition('status', NodeInterface::PUBLISHED)
            ->accessCheck(false)
            ->sort('sticky', 'DESC')
            ->sort('created', 'DESC');

        if ($categoryTid !== null) {
            $categoryField = $bundleConfig['category_field'] ?? '';
            if ($categoryField === '') {
                $categoryField = $this->configFactory->get('divoblog_api.settings')->get('default_category_field') ?? '';
            }
            if ($categoryField !== '') {
                $query->condition($categoryField, $categoryTid);
            }
        }

        $nids = $query->execute();
        $nodes = $storage->loadMultiple($nids);

        return array_filter($nodes, fn($n) => $n instanceof NodeInterface);
    }

    private function getValidCategoryTermId(string $categoryName, string $vocabulary): ?int
    {
        $termStorage = $this->entityTypeManager->getStorage('taxonomy_term');
        $tids = $termStorage->getQuery()
            ->condition('vid', $vocabulary)
            ->condition('name', $categoryName)
            ->accessCheck(false)
            ->execute();

        return !empty($tids) ? (int) reset($tids) : null;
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

    private function getCacheTags(?string $bundle = null): array
    {
        $tags = [self::CACHE_TAG_PREFIX];
        if ($bundle !== null) {
            $tags[] = 'node_list:' . $bundle;
        } else {
            foreach (array_keys($this->getEnabledBundles()) as $b) {
                $tags[] = 'node_list:' . $b;
            }
        }
        return $tags;
    }

    private function exportMd(string $markdown, string $title): Response
    {
        return new Response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $title . '.md"',
        ]);
    }
}
