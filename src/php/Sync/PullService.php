<?php

declare(strict_types=1);

namespace VeraTag\Craft\Sync;

use Craft;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;
use VeraTag\Craft\Persistence\Repository\SnapshotRepository;

final class PullService
{
    public function __construct(
        private readonly BackendClient $client,
        private readonly SettingsRepository $settings,
        private readonly SnapshotRepository $snapshots,
    ) {
    }

    public function run(): array
    {
        $key = $this->settings->secret('pull_key');
        if ($key === null) {
            throw new DomainError('veratag_pull_not_configured', 'No pull key is configured.', 409);
        }
        $time = gmdate('c');
        try {
                $snapshot = $this->client->snapshot($key);
        } catch (DomainError $error) {
            $remoteProtocol = $error->errorCode === 'veratag_backend_status';
            $remoteContract = in_array($error->errorCode, [
                'veratag_backend_contract', 'veratag_backend_payload_too_large',
            ], true);
            $status = [
                'httpResponseCode' => $remoteProtocol ? $error->httpStatus : ($remoteContract ? 200 : 0),
                'httpStatusText' => $remoteProtocol ? 'Failure' : ($remoteContract ? 'OK' : ''),
                'message' => $error->getMessage(),
                'ok' => false, 'receivedDisclosureEntryCount' => null,
                'statusSource' => $remoteProtocol ? 'remote-http-protocol' :
                    ($remoteContract ? 'remote-backend-response' : 'local-plugin'),
                'updated_at' => $time,
            ];
            $this->settings->put('last_pull_status', json_encode($status, JSON_THROW_ON_ERROR));
            $this->settings->put('next_pull_at', gmdate('c', time() + 2700));
            return ['ok' => false, 'message' => $error->getMessage(), 'batchId' => null] + $this->status();
        }
        $db = Craft::$app->getDb();
        $transaction = $db->beginTransaction();
        try {
            $this->snapshots->replace($snapshot);
            $details = $snapshot->channelDetails;
            $this->settings->put('channel_name', $details->displayName);
            $this->settings->put('channel_paths', json_encode($details->paths, JSON_THROW_ON_ERROR));
            $this->settings->put('has_connected', '1');
            $this->settings->put('snapshot_updated_at', $time);
            $this->settings->put('preferred_mode', $details->visitorPreferredDisclosureLanguageMode);
            $this->settings->put('fallback_language', $details->visitorFallbackDisclosureLanguageBcp47);
            $status = [
                'httpResponseCode' => 200, 'httpStatusText' => 'OK', 'message' => 'Synchronization completed.',
                'ok' => true, 'receivedDisclosureEntryCount' => $this->snapshots->countItems(),
                'statusSource' => 'remote-backend-response', 'updated_at' => $time,
            ];
            $this->settings->put('last_pull_status', json_encode($status, JSON_THROW_ON_ERROR));
            $this->settings->put('next_pull_at', gmdate('c', time() + 2700));
            $this->settings->put('next_renderer_at', $time);
            $transaction->commit();
        } catch (\Throwable $error) {
            $transaction->rollBack();
            throw $error;
        }
        // External renderer downloads occur after snapshot commit, never inside the DB transaction.
        \VeraTag\Craft\Plugin::getInstance()->renderer()->run();
        $this->settings->put('next_renderer_at', gmdate('c', time() + 2700));
        return ['ok' => true, 'message' => 'Synchronization completed.', 'batchId' => null] + $this->status();
    }

    public function status(): array
    {
        $last = $this->settings->get('last_pull_status');
        $status = $last === null ? [
            'httpResponseCode' => 0, 'httpStatusText' => '', 'message' => '',
            'ok' => false, 'receivedDisclosureEntryCount' => null,
            'statusSource' => 'local-plugin', 'updated_at' => '',
        ] : json_decode($last, true, 512, JSON_THROW_ON_ERROR);
        return [
            'entryCount' => $this->snapshots->countItems(),
            'lastPullSynchronizationStatus' => $status,
            'nextPullSynchronizationAt' => $this->settings->get('next_pull_at'),
            'storedContentCount' => $this->snapshots->countItems(),
            'storedContentSynchronizedAt' => $this->settings->get('snapshot_updated_at'),
        ];
    }
}
