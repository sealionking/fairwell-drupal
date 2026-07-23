<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Service;

use Drupal\node\NodeInterface;

interface NodeExporterInterface
{
    public function exportNode(NodeInterface $node): bool;

    public function deleteExport(NodeInterface $node): bool;

    public function exportAll(?string $bundle = null): int;

    public function buildMarkdownContent(NodeInterface $node): string;

    public function buildJsonContent(NodeInterface $node): string;

    public function buildMetadataArray(NodeInterface $node): array;

    public function buildSlug(NodeInterface $node): string;

    public function buildIndexEntry(NodeInterface $node): array;
}
