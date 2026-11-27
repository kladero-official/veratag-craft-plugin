<?php

declare(strict_types=1);

namespace VeraTag\Craft\Reset;

use Craft;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Frontend\RendererFileStore;
use VeraTag\Craft\Persistence\Repository\PushLogRepository;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;
use VeraTag\Craft\Persistence\Repository\SnapshotRepository;
use VeraTag\Craft\Sync\BackendClient;

final class ResetService
{
    public function __construct(
        private readonly BackendClient $client,
        private readonly SettingsRepository $settings,
        private readonly SnapshotRepository $snapshots,
        private readonly PushLogRepository $log,
        private readonly RendererFileStore $files,
    ) {
    }

    public function removeConnection(): array
    {
        $key = $this->settings->secret('pull_key');
        $warning = null;
        if ($key !== null) {
            try {
                $this->client->request('DELETE', '/cms-integrations/push-api', $key);
            } catch (DomainError $exception) {
                $warning = 'Local data was removed, but vera[tag] did not confirm remote removal: ' . $exception->getMessage();
            }
        }
        $this->resetLocal();
        return ['ok' => true, 'backendRemovalWarning' => $warning];
    }

    public function resetLocal(): void
    {
        $database = Craft::$app->getDb();
        $transaction = $database->beginTransaction();
        try {
            $this->log->clear();
            $this->snapshots->clear();
            $this->settings->clear();
            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
        $this->files->clear();
    }
}
