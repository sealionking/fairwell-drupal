<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Service;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

class LocalStorageBackend implements StorageBackendInterface
{
    public function __construct(
        private readonly FileSystemInterface $fileSystem,
        private readonly LoggerChannelFactoryInterface $loggerFactory,
        private readonly string $basePath = 'public://node_export',
    ) {}

    public function save(string $path, string $content): bool
    {
        $fullPath = $this->basePath . '/' . $path;
        $directory = dirname($fullPath);

        $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

        $result = file_put_contents($fullPath, $content);
        if ($result === false) {
            $this->loggerFactory->get('node_export_json_md')->error('Failed to write file: @path', ['@path' => $fullPath]);
            return false;
        }

        return true;
    }

    public function delete(string $path): bool
    {
        $fullPath = $this->basePath . '/' . $path;

        if (!file_exists($fullPath)) {
            return true;
        }

        $result = $this->fileSystem->unlink($fullPath);
        if (!$result) {
            $this->loggerFactory->get('node_export_json_md')->error('Failed to delete file: @path', ['@path' => $fullPath]);
            return false;
        }

        return true;
    }

    public function exists(string $path): bool
    {
        return file_exists($this->basePath . '/' . $path);
    }

    public function getBasePath(): string
    {
        return $this->basePath;
    }
}
