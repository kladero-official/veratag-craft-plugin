<?php

declare(strict_types=1);

namespace VeraTag\Craft\Push;

use Craft;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;
use VeraTag\Craft\Sync\BackendClient;

final class ConfigurationService
{
    public function __construct(
        private readonly BackendClient $client,
        private readonly SettingsRepository $settings,
    ) {
    }

    public function receivingUrl(): string
    {
        $site = Craft::$app->getSites()->getPrimarySite();
        return rtrim($site->getBaseUrl(), '/') . '/veratag/v1/push-api/receive';
    }

    public function status(): array
    {
        $key = $this->settings->secret('pull_key');
        if ($key === null) {
            return $this->emptyStatus();
        }
        return $this->normalize($this->call('GET', '/cms-integrations/push-api', $key));
    }

    public function configure(): array
    {
        $key = $this->pullKey();
        $secret = bin2hex(random_bytes(32));
        $response = $this->call('PUT', '/cms-integrations/push-api', $key, (object) [
            'endpointUrl' => $this->receivingUrl(), 'secret' => $secret,
        ]);
        $status = $this->normalize($response);
        if (!$status['configured'] || !$status['hasCredential']) {
            throw new DomainError('veratag_push_configuration_failed', 'The backend did not confirm push configuration.', 502);
        }
        $this->settings->putSecret('push_key', $secret);
        $this->settings->put('push_enabled', $status['enabled'] ? '1' : '0');
        return $status;
    }

    public function setEnabled(bool $enabled): array
    {
        $response = $this->call(
            'PATCH',
            '/cms-integrations/push-api/enabled',
            $this->pullKey(),
            (object) ['enabled' => $enabled]
        );
        $status = $this->normalize($response);
        if ($status['enabled'] !== $enabled) {
            throw new DomainError('veratag_push_state_not_applied', 'The backend did not confirm the requested push state.', 502);
        }
        $this->settings->put('push_enabled', $enabled ? '1' : '0');
        return $status;
    }

    public function remove(): array
    {
        $key = $this->pullKey();
            $body = $this->client->request('DELETE', '/cms-integrations/push-api', $key);
            $status = trim($body) === '' ? $this->emptyStatus() : $this->normalize(JsonDecoder::object($body));
        $this->settings->remove('push_key');
        $this->settings->remove('push_enabled');
        $this->settings->remove('push_status');
        return $status;
    }

    private function pullKey(): string
    {
        $key = $this->settings->secret('pull_key');
        if ($key === null) {
            throw new DomainError('veratag_missing_pull_key', 'Configure the pull key first.', 409);
        }
        return $key;
    }

    private function emptyStatus(): array
    {
        return [
            'configured' => false, 'enabled' => false, 'endpointUrl' => null,
            'hasCredential' => false, 'secretStub' => null,
            'lastPushAttemptAt' => null, 'lastPushAttemptStatus' => null,
            'lastPushAttemptStatusMessage' => null,
            'lastSuccessfulPushAt' => null, 'lastSuccessfulPushMessage' => null,
            'receivingUrl' => $this->receivingUrl(),
        ];
    }

    private function normalize(\stdClass $response): array
    {
        $status = $this->emptyStatus();
        foreach (['configured', 'enabled', 'hasCredential'] as $key) {
            $status[$key] = JsonDecoder::boolean($response, $key);
        }
        foreach (
            ['endpointUrl', 'secretStub', 'lastPushAttemptAt', 'lastPushAttemptStatus',
            'lastPushAttemptStatusMessage', 'lastSuccessfulPushAt', 'lastSuccessfulPushMessage'] as $key
        ) {
            $value = JsonDecoder::field($response, $key);
            if ($value !== null && !is_string($value)) {
                throw new DomainError('veratag_invalid_push_status', "Invalid push status {$key}.", 502);
            }
            $status[$key] = $value;
        }
        return $status;
    }

    private function call(string $method, string $path, string $key, ?\stdClass $body = null): \stdClass
    {
        return $this->client->json($method, $path, $key, $body);
    }
}
