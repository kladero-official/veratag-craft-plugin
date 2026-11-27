<?php

declare(strict_types=1);

namespace VeraTag\Craft\Sync;

use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Frontend\RendererFileStore;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;
use VeraTag\Craft\Persistence\Repository\SnapshotRepository;

final class RendererSyncService
{
    public function __construct(
        private readonly BackendClient $client,
        private readonly SettingsRepository $settings,
        private readonly SnapshotRepository $snapshots,
        private readonly RendererFileStore $files,
    ) {
    }

    public function status(): array
    {
        $statusJson = $this->settings->get('renderer_status');
        $prior = $statusJson === null ? [] : json_decode($statusJson, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($prior) || !array_is_list($prior)) {
            throw new DomainError('veratag_invalid_renderer_status', 'Renderer status is not a list.', 500);
        }
        $byName = [];
        foreach ($prior as $entry) {
            if (!is_array($entry) || !is_string($entry['fileName'] ?? null)) {
                throw new DomainError('veratag_invalid_renderer_status', 'Renderer status entry is invalid.', 500);
            }
            $byName[$entry['fileName']] = $entry;
        }
        $statuses = [];
        $allOk = true;
        foreach ($this->required() as $fileName => $version) {
            $entry = $byName[$fileName] ?? null;
            $cachedVersion = $entry['cachedVersion'] ?? null;
            $hasFile = false;
            if ($cachedVersion === $version) {
                try {
                    $this->files->read($fileName);
                    $hasFile = true;
                } catch (DomainError $error) {
                    if ($error->httpStatus !== 404) {
                        throw $error;
                    }
                }
            }
            $ok = $hasFile && ($entry['lastFetchOk'] ?? false) === true;
            $allOk = $allOk && $ok;
            $statuses[] = [
                'fileName' => $fileName,
                'requiredVersion' => $version,
                'cachedVersion' => $cachedVersion,
                'lastFetchOk' => $ok,
                'lastFetchErrorMessage' => $ok ? null : ($entry['lastFetchErrorMessage'] ?? null),
                'lastFetchAt' => $entry['lastFetchAt'] ?? null,
            ];
        }
        return [
            'ok' => $allOk,
            'message' => $statuses === [] ? 'No render scripts are currently required.' :
                ($allOk ? 'All required render scripts are cached.' : 'One or more required render scripts are missing or stale.'),
            'statuses' => $statuses,
        ];
    }

    public function run(): array
    {
        $key = $this->settings->secret('pull_key');
        $required = $this->required();
        if ($key === null && $required !== []) {
            throw new DomainError('veratag_renderer_not_configured', 'Connect a channel before fetching renderer scripts.', 409);
        }
        $prior = $this->status()['statuses'];
        $byName = [];
        foreach ($prior as $entry) {
            $byName[$entry['fileName']] = $entry;
        }
        $statuses = [];
        foreach ($required as $name => $version) {
            $current = $byName[$name] ?? null;
            if ($current !== null && $current['cachedVersion'] === $version && $current['lastFetchOk']) {
                $statuses[] = $current;
                continue;
            }
            $errorMessage = null;
            $ok = false;
            try {
                    $js = $this->client->request('GET', '/cms-integrations/render-script?version=' . rawurlencode($version), $key);
                if (trim($js) === '') {
                    throw new DomainError('veratag_empty_renderer', 'The backend returned an empty renderer script.', 502);
                }
                $this->files->write($name, $js);
                $ok = true;
            } catch (DomainError $error) {
                $errorMessage = $error->getMessage();
            }
            $statuses[] = [
                'fileName' => $name,
                'requiredVersion' => $version,
                'cachedVersion' => $ok ? $version : ($current['cachedVersion'] ?? null),
                'lastFetchOk' => $ok,
                'lastFetchErrorMessage' => $errorMessage,
                'lastFetchAt' => gmdate('c'),
            ];
        }
        $this->settings->put('renderer_status', json_encode($statuses, JSON_THROW_ON_ERROR));
        $this->files->prune($required);
        return $this->status();
    }

    private function required(): array
    {
        $snapshot = $this->snapshots->current();
        if ($snapshot === null) {
            return [];
        }
        $required = [];
        foreach (get_object_vars($snapshot->placements) as $placement) {
            $script = $placement->renderScript;
            $name = $script->fileName;
            $this->files->checkName($name);
            if ($script->scriptReleaseVersion === '') {
                throw new DomainError('veratag_invalid_renderer_version', 'Renderer version is missing.', 500);
            }
            if (isset($required[$name]) && $required[$name] !== $script->scriptReleaseVersion) {
                throw new DomainError('veratag_renderer_version_conflict', 'A renderer filename is assigned multiple versions.', 500);
            }
            $required[$name] = $script->scriptReleaseVersion;
        }
        return $required;
    }
}
