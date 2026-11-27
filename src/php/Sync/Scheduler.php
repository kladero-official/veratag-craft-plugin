<?php

declare(strict_types=1);

namespace VeraTag\Craft\Sync;

use Craft;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;

final class Scheduler
{
    public function __construct(
        private readonly PullService $pull,
        private readonly RendererSyncService $renderer,
        private readonly SettingsRepository $settings,
    ) {
    }

    public function runDue(): array
    {
        $lock = Craft::$app->getMutex();
        if (!$lock->acquire('veratag-sync-due', 0)) {
            return ['ok' => false, 'message' => 'Synchronization already running.'];
        }
        try {
            $this->settings->put('last_cron_heartbeat', gmdate('c'));
            $ran = [];
            $next = $this->settings->get('next_pull_at');
            if ($this->settings->get('pull_key') !== null && ($next === null || strtotime($next) <= time())) {
                $this->settings->put('next_pull_at', gmdate('c', time() + 2700));
                $ran['pull'] = $this->pull->run();
            }
            $nextRenderer = $this->settings->get('next_renderer_at');
            if ($this->settings->get('pull_key') !== null && ($nextRenderer === null || strtotime($nextRenderer) <= time())) {
                $this->settings->put('next_renderer_at', gmdate('c', time() + 2700));
                $ran['renderer'] = $this->renderer->run();
            }
            return ['ok' => true, 'message' => $ran === [] ? 'due: no' : 'due: executed', 'operations' => $ran];
        } finally {
            $lock->release('veratag-sync-due');
        }
    }

    public function markInitialDue(): void
    {
        $this->settings->put('next_pull_at', gmdate('c'));
        $this->settings->put('next_renderer_at', gmdate('c'));
    }
}
