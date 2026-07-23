<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Service;

interface StorageBackendInterface
{
    public function save(string $path, string $content): bool;

    public function delete(string $path): bool;

    public function exists(string $path): bool;

    public function getBasePath(): string;
}
