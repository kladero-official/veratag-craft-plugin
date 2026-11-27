<?php

declare(strict_types=1);

namespace VeraTag\Craft\Frontend;

use Craft;
use VeraTag\Craft\Core\DomainError;

final class RendererFileStore
{
    public function directory(): string
    {
        return Craft::$app->getPath()->getStoragePath() . DIRECTORY_SEPARATOR . 'veratag' . DIRECTORY_SEPARATOR . 'render-scripts';
    }

    public function checkName(string $fileName): void
    {
        // Release names may contain dots ("renderer_v1.0.0.js"), never a path separator, a leading dot or "..".
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,119}\.js$/D', $fileName) || str_contains($fileName, '..')) {
            throw new DomainError('veratag_invalid_renderer_name', 'Unsupported renderer name.', 404);
        }
    }

    public function write(string $fileName, string $javascript): void
    {
        $this->checkName($fileName);
        if (strlen($javascript) > 1048576) {
            throw new DomainError('veratag_renderer_too_large', 'Renderer is larger than 1 MiB.', 502);
        }
        $directory = $this->directory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new DomainError('veratag_storage_unwritable', 'Could not create renderer storage.', 500);
        }
        $temporary = tempnam($directory, '.veratag-');
        if ($temporary === false || file_put_contents($temporary, $javascript, LOCK_EX) === false) {
            throw new DomainError('veratag_renderer_write_failed', 'Renderer cache write failed.', 500);
        }
        chmod($temporary, 0600);
        if (!rename($temporary, $directory . DIRECTORY_SEPARATOR . $fileName)) {
            unlink($temporary);
            throw new DomainError('veratag_renderer_write_failed', 'Renderer cache replacement failed.', 500);
        }
    }

    public function read(string $fileName): string
    {
        $this->checkName($fileName);
        $path = $this->directory() . DIRECTORY_SEPARATOR . $fileName;
        if (!is_file($path)) {
            throw new DomainError('veratag_renderer_missing', 'Renderer is not cached.', 404);
        }
        $data = file_get_contents($path);
        if ($data === false) {
            throw new DomainError('veratag_renderer_missing', 'Renderer is not cached.', 404);
        }
        return $data;
    }

    public function prune(array $required): void
    {
        $directory = $this->directory();
        if (!is_dir($directory)) {
            return;
        }
        $files = glob($directory . DIRECTORY_SEPARATOR . '*.js');
        if ($files === false) {
            throw new DomainError('veratag_renderer_cleanup', 'Could not list cached renderer files.', 500);
        }
        foreach ($files as $file) {
            $name = basename($file);
            $this->checkName($name);
            if (array_key_exists($name, $required)) {
                continue;
            }
            if (!is_file($file) || !unlink($file)) {
                throw new DomainError('veratag_renderer_cleanup', 'Could not delete a cached renderer.', 500);
            }
        }
    }

    public function clear(): void
    {
        $this->prune([]);
    }
}
