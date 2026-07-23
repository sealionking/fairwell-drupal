<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\markdownify\MarkdownifyEntityConverterInterface;
use Drupal\node\NodeInterface;

class NodeExporter implements NodeExporterInterface
{
    public function __construct(
        private readonly StorageBackendInterface $storage,
        private readonly ConfigFactoryInterface $configFactory,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly LoggerChannelFactoryInterface $loggerFactory,
        private readonly MarkdownifyEntityConverterInterface $markdownConverter,
        private readonly ModuleHandlerInterface $moduleHandler,
    ) {}

    public function exportNode(NodeInterface $node): bool
    {
        if (!$this->isExportable($node)) {
            return false;
        }

        $uuid = $node->uuid();
        $subPath = $this->getSubPath($node);

        $mdContent = $this->buildMarkdownContent($node);
        $jsonContent = $this->buildJsonContent($node);

        $mdResult = $this->storage->save($subPath . '/' . $uuid . '.md', $mdContent);
        $jsonResult = $this->storage->save($subPath . '/' . $uuid . '.json', $jsonContent);

        if ($mdResult && $jsonResult) {
            $this->loggerFactory->get('node_export_json_md')->notice(
                'Exported node @nid (@type) as @uuid.md + @uuid.json',
                [
                    '@nid' => $node->id(),
                    '@type' => $node->bundle(),
                    '@uuid' => $uuid,
                ]
            );
            return true;
        }

        $this->loggerFactory->get('node_export_json_md')->error(
            'Failed to export node @nid',
            ['@nid' => $node->id()]
        );
        return false;
    }

    public function deleteExport(NodeInterface $node): bool
    {
        $uuid = $node->uuid();
        $subPath = $this->getSubPath($node);

        $mdResult = $this->storage->delete($subPath . '/' . $uuid . '.md');
        $jsonResult = $this->storage->delete($subPath . '/' . $uuid . '.json');

        if ($mdResult && $jsonResult) {
            $this->loggerFactory->get('node_export_json_md')->notice(
                'Deleted export for node @nid (@uuid)',
                ['@nid' => $node->id(), '@uuid' => $uuid]
            );
            return true;
        }

        return false;
    }

    public function exportAll(?string $bundle = null): int
    {
        $query = $this->entityTypeManager->getStorage('node')->getQuery()
            ->accessCheck(false);

        if ($bundle !== null) {
            $query->condition('type', $bundle);
        }

        $nids = $query->execute();
        $count = 0;

        foreach ($nids as $nid) {
            $node = $this->entityTypeManager->getStorage('node')->load($nid);
            if ($node instanceof NodeInterface && $this->exportNode($node)) {
                $count++;
            }
        }

        return $count;
    }

    public function buildMarkdownContent(NodeInterface $node): string
    {
        $metadata = $this->buildMetadataArray($node);
        $this->moduleHandler->alter('node_export_json_md_metadata', $metadata, $node);

        $frontmatter = $this->toYaml($metadata);

        $viewMode = $this->configFactory->get('node_export_json_md.settings')->get('view_mode') ?? 'full';
        $langcode = $node->language()->getId();
        $bodyMarkdown = $this->markdownConverter->convertEntityToMarkdown($node, $viewMode, $langcode);

        $context = ['node' => $node, 'metadata' => $metadata];
        $this->moduleHandler->alter('node_export_json_md_markdown', $bodyMarkdown, $context);

        return "---\n" . $frontmatter . "\n---\n\n" . $bodyMarkdown . "\n";
    }

    public function buildJsonContent(NodeInterface $node): string
    {
        $metadata = $this->buildMetadataArray($node);
        $this->moduleHandler->alter('node_export_json_md_metadata', $metadata, $node);

        return json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    private function isExportable(NodeInterface $node): bool
    {
        $enabledBundles = $this->configFactory->get('node_export_json_md.settings')->get('enabled_bundles') ?? [];

        if (empty($enabledBundles)) {
            return true;
        }

        return in_array($node->bundle(), $enabledBundles, true);
    }

    private function getSubPath(NodeInterface $node): string
    {
        $pathStyle = $this->configFactory->get('node_export_json_md.settings')->get('path_style') ?? 'bundle';

        return match ($pathStyle) {
            'bundle' => $node->bundle(),
            'date' => $node->getCreatedTime() ? date('Y/m', $node->getCreatedTime()) : 'unknown',
            'flat' => '',
            default => $node->bundle(),
        };
    }

    public function buildMetadataArray(NodeInterface $node): array
    {
        $metadata = [
            'uuid' => $node->uuid(),
            'nid' => (int) $node->id(),
            'title' => $node->getTitle(),
            'type' => $node->bundle(),
            'langcode' => $node->language()->getId(),
            'status' => $node->isPublished() ? 'published' : 'draft',
            'created' => date('c', (int) $node->getCreatedTime()),
            'changed' => date('c', (int) $node->getChangedTime()),
            'uid' => $node->getOwnerId(),
            'author' => $node->getOwner()?->getDisplayName() ?? '',
            'promote' => $node->isPromoted(),
            'sticky' => $node->isSticky(),
        ];

        $this->appendTaxonomyFields($node, $metadata);
        $this->appendCoverImage($node, $metadata);
        $this->appendCustomFields($node, $metadata);
        $this->appendPathAlias($node, $metadata);
        $this->appendSourceInfo($node, $metadata);

        $metadata['url'] = $this->buildNodeUrl($node);
        $metadata['slug'] = $this->buildSlug($node);

        return $metadata;
    }

    private function appendTaxonomyFields(NodeInterface $node, array &$metadata): void
    {
        $primaryCategory = [];
        $secondaryCategory = [];
        $tags = [];

        foreach ($node->getFieldDefinitions() as $fieldName => $definition) {
            if ($definition->getType() !== 'entity_reference') {
                continue;
            }

            $fieldStorage = $definition->getFieldStorageDefinition();
            if ($fieldStorage->getSetting('target_type') !== 'taxonomy_term') {
                continue;
            }

            $targetBundles = $definition->getSetting('handler_settings')['target_bundles'] ?? [];
            $values = $this->extractTermNames($node->get($fieldName));

            if (empty($values)) {
                continue;
            }

            if ($this->isCategoryVocabulary($targetBundles, 'primary')) {
                $primaryCategory = array_merge($primaryCategory, $values);
            } elseif ($this->isCategoryVocabulary($targetBundles, 'secondary')) {
                $secondaryCategory = array_merge($secondaryCategory, $values);
            } else {
                $tags = array_merge($tags, $values);
            }
        }

        if (!empty($primaryCategory)) {
            $metadata['category'] = $primaryCategory[0];
        }
        $allTags = array_unique(array_merge($secondaryCategory, $tags));
        if (!empty($allTags)) {
            $metadata['tags'] = array_values($allTags);
        }
    }

    private function isCategoryVocabulary(array $targetBundles, string $level): bool
    {
        $config = $this->configFactory->get('node_export_json_md.settings');

        $key = $level . '_category_vocabularies';
        $configured = $config->get($key) ?? [];

        if (empty($configured)) {
            return false;
        }

        foreach ($targetBundles as $bundle) {
            if (in_array($bundle, $configured, true)) {
                return true;
            }
        }

        return false;
    }

    private function extractTermNames(FieldItemListInterface $field): array
    {
        $names = [];
        foreach ($field as $item) {
            $term = $item->entity ?? null;
            if ($term !== null) {
                $names[] = $term->label();
            }
        }
        return $names;
    }

    private function appendCoverImage(NodeInterface $node, array &$metadata): void
    {
        $imageFields = ['field_featured_image', 'field_image'];
        foreach ($imageFields as $fieldName) {
            if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
                continue;
            }
            $media = $node->get($fieldName)->entity ?? null;
            if ($media === null) {
                continue;
            }
            if ($media->getEntityTypeId() === 'media' && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
                $file = $media->get('field_media_image')->entity;
                if ($file !== null) {
                    $metadata['cover_image'] = \Drupal::service('file_url_generator')->generateString($file->getFileUri());
                    return;
                }
            }
            if ($media->getEntityTypeId() === 'file') {
                $metadata['cover_image'] = \Drupal::service('file_url_generator')->generateString($media->getFileUri());
                return;
            }
        }
    }

    private function appendCustomFields(NodeInterface $node, array &$metadata): void
    {
        $extraFields = $this->configFactory->get('node_export_json_md.settings')->get('extra_fields') ?? [];
        if (empty($extraFields)) {
            return;
        }

        foreach ($extraFields as $fieldName) {
            if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
                continue;
            }

            $fieldDefinition = $node->getFieldDefinition($fieldName);
            $fieldType = $fieldDefinition->getType();

            $metadata['fields'][$fieldName] = match ($fieldType) {
                'string', 'string_long', 'text', 'text_long', 'text_with_summary' => $node->get($fieldName)->value,
                'integer', 'number_integer' => (int) $node->get($fieldName)->value,
                'float', 'decimal', 'number_float', 'number_decimal' => (float) $node->get($fieldName)->value,
                'boolean' => (bool) $node->get($fieldName)->value,
                'link' => $this->extractLinkValue($node->get($fieldName)),
                'entity_reference' => $this->extractEntityReferenceValue($node->get($fieldName)),
                'datetime' => $node->get($fieldName)->value,
                'email' => $node->get($fieldName)->value,
                default => $node->get($fieldName)->getString(),
            };
        }
    }

    private function extractLinkValue(FieldItemListInterface $field): array|string
    {
        $links = [];
        foreach ($field as $item) {
            $links[] = [
                'uri' => $item->uri ?? '',
                'title' => $item->title ?? '',
            ];
        }
        return count($links) === 1 ? $links[0] : $links;
    }

    private function extractEntityReferenceValue(FieldItemListInterface $field): array|string
    {
        $values = [];
        foreach ($field as $item) {
            $entity = $item->entity ?? null;
            if ($entity !== null) {
                $values[] = [
                    'target_type' => $entity->getEntityTypeId(),
                    'target_id' => $entity->id(),
                    'label' => $entity->label(),
                ];
            }
        }
        return count($values) === 1 ? $values[0] : $values;
    }

    private function appendPathAlias(NodeInterface $node, array &$metadata): void
    {
        if (!$node->hasField('path')) {
            return;
        }

        $path = $node->get('path')->alias ?? null;
        if ($path !== null && $path !== '') {
            $metadata['path_alias'] = $path;
        }
    }

    private function appendSourceInfo(NodeInterface $node, array &$metadata): void
    {
        if ($node->hasField('field_source_url') && !$node->get('field_source_url')->isEmpty()) {
            $metadata['source_url'] = $node->get('field_source_url')->uri ?? $node->get('field_source_url')->value;
        }

        if ($node->hasField('field_source_uuid') && !$node->get('field_source_uuid')->isEmpty()) {
            $metadata['source_uuid'] = $node->get('field_source_uuid')->value;
        }
    }

    public function buildNodeUrl(NodeInterface $node): string
    {
        $config = $this->configFactory->get('node_export_json_md.settings');
        $urlPrefixes = $config->get('url_prefixes') ?? [];
        $defaultPrefix = $config->get('default_url_prefix') ?? '';
        $bundle = $node->bundle();

        $prefix = $urlPrefixes[$bundle] ?? $defaultPrefix;

        if ($prefix === '') {
            return $node->toUrl()->setAbsolute(true)->toString();
        }

        $langcode = $node->language()->getId();

        $pathAlias = '';
        if ($node->hasField('path')) {
            $pathAlias = $node->get('path')->alias ?? '';
        }

        if ($pathAlias === '') {
            $pathAlias = '/node/' . $node->id();
        }

        return rtrim($prefix, '/') . '/' . $langcode . '/' . ltrim($pathAlias, '/');
    }

    private function toYaml(array $data, int $indent = 0): string
    {
        $lines = [];
        $prefix = str_repeat('  ', $indent);

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                if ($this->isSequentialArray($value)) {
                    $lines[] = $prefix . $key . ': ' . json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                } else {
                    $lines[] = $prefix . $key . ':';
                    $lines[] = $this->toYaml($value, $indent + 1);
                }
            } else {
                $lines[] = $prefix . $key . ': ' . $this->yamlScalar($value);
            }
        }

        return implode("\n", $lines);
    }

    private function isSequentialArray(array $arr): bool
    {
        return array_keys($arr) === range(0, count($arr) - 1);
    }

    private function yamlValue(mixed $value, int $indent): string
    {
        if (is_array($value)) {
            return "\n" . $this->toYaml($value, $indent);
        }
        return $this->yamlScalar($value);
    }

    private function yamlScalar(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $str = (string) $value;
        if (preg_match('/[:\{\}\[\],&\*\?|\-<>=!%@`#\\\\]/', $str) || $str === '') {
            return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $str) . '"';
        }

        return $str;
    }

    public function buildSlug(NodeInterface $node): string
    {
        $langcode = $node->language()->getId();
        $alias = '';
        if ($node->hasField('path')) {
            $alias = $node->get('path')->alias ?? '';
        }
        if ($alias === '' || $alias === null) {
            $alias = '/node/' . $node->id();
        }
        return $langcode . '/' . ltrim($alias, '/');
    }

    public function buildIndexEntry(NodeInterface $node): array
    {
        $m = $this->buildMetadataArray($node);
        $bundle = $node->bundle();
        $uuid = $node->uuid();

        return [
            'uuid' => $m['uuid'],
            'slug' => $m['slug'],
            'title' => $m['title'],
            'author' => $m['author'] ?? '',
            'category' => $m['category'] ?? '',
            'tags' => $m['tags'] ?? [],
            'publishedAt' => $m['created'],
            'coverImage' => $m['cover_image'] ?? '',
            'promote' => (bool) ($m['promote'] ?? false),
            'sticky' => (bool) ($m['sticky'] ?? false),
            'mdFile' => "/sites/default/files/node_export/{$bundle}/{$uuid}.md",
            'jsonFile' => "/sites/default/files/node_export/{$bundle}/{$uuid}.json",
        ];
    }
}
