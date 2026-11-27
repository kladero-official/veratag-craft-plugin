<?php

declare(strict_types=1);

namespace VeraTag\Craft\Admin;

use Craft;
use VeraTag\Craft\Frontend\RendererFileStore;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;

final class HostSetupService
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly RendererFileStore $files,
    ) {
    }

    public function getStatus(): array
    {
        $heartbeat = $this->settings->get('last_cron_heartbeat');
        $cronOk = $heartbeat !== null && strtotime($heartbeat) >= time() - 600;
        $folder = $this->files->directory();
        while (!file_exists($folder)) {
            $parent = dirname($folder);
            if ($parent === $folder) {
                break;
            }
            $folder = $parent;
        }
        $writable = is_dir($folder) && is_writable($folder);
        return [
            'title' => 'Extension setup',
            'checks' => [
                ['id' => 'cron', 'label' => 'Scheduled synchronization',
                    'detail' => $cronOk ? 'A scheduled command ran during the last ten minutes.' :
                        'Install a server cron entry that runs php craft veratag/sync/run-due every five minutes.',
                    'state' => $cronOk ? 'ok' : 'action_required'],
                ['id' => 'storage', 'label' => 'Private renderer storage',
                    'detail' => $writable ? 'Renderer storage is writable.' :
                        'Make the Craft storage directory writable by the PHP process.',
                    'state' => $writable ? 'ok' : 'action_required'],
            ],
            'actionLabel' => 'Recheck setup',
            'actionRequired' => !$cronOk || !$writable,
        ];
    }

    public function recheck(): array
    {
        return $this->getStatus();
    }
}
