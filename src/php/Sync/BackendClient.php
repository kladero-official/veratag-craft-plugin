<?php

declare(strict_types=1);

namespace VeraTag\Craft\Sync;

use Craft;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use VeraTag\Craft\Config\GeneratedBuildConfig;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Core\Snapshot;

final class BackendClient
{
    public function request(string $method, string $path, ?string $key, ?\stdClass $body = null): string
    {
        $response = $this->perform($method, $path, $key, $body);
        $bytes = $response->getBody()->getContents();
        $maximum = str_starts_with($path, '/cms-integrations/render-script?') ? 1048576 : 4194304;
        if (strlen($bytes) > $maximum) {
            throw new DomainError(
                'veratag_backend_payload_too_large',
                'The vera[tag] response exceeds the permitted size.',
                502
            );
        }
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $message = "vera[tag] returned HTTP {$status}.";
            $decoded = json_decode($bytes);
            if ($decoded instanceof \stdClass && isset($decoded->message) && is_string($decoded->message)) {
                $message .= ' ' . $decoded->message;
            }
            throw new DomainError('veratag_backend_status', $message, $status);
        }
        return $bytes;
    }

    public function json(string $method, string $path, ?string $key, ?\stdClass $body = null): \stdClass
    {
        return JsonDecoder::object($this->request($method, $path, $key, $body));
    }

    public function snapshot(string $key): Snapshot
    {
        $body = $this->request('GET', '/cms-integrations/pull-synchronization', $key);
        try {
            return Snapshot::decode($body);
        } catch (DomainError $exception) {
            throw new DomainError(
                'veratag_backend_contract',
                'The vera[tag] snapshot response is invalid: ' . $exception->getMessage(),
                502,
                $exception
            );
        }
    }

    public function compatibility(string $key): array
    {
        // An unavailable backend must not be advertised as a compatible release.
        $response = $this->perform('GET', '/cms-integrations/push-api', $key);
        $body = $response->getBody()->getContents();
        if (strlen($body) > 4194304) {
            throw new DomainError(
                'veratag_backend_payload_too_large',
                'The vera[tag] compatibility response exceeds the permitted size.',
                502
            );
        }
        $decoded = json_decode($body);
        if (!$decoded instanceof \stdClass || !property_exists($decoded, 'status')) {
            return ['status' => 'ok', 'message' => null];
        }
        if (!is_string($decoded->status)) {
            throw new DomainError('veratag_invalid_compatibility_status', 'Invalid backend compatibility status.', 502);
        }
        $mapped = match ($decoded->status) {
            'CMS_PLUGIN_UPDATE_REQUIRED' => 'update_required',
            'CMS_PLUGIN_DISABLED' => 'disabled',
            default => 'ok',
        };
        $message = property_exists($decoded, 'message') ? $decoded->message : null;
        if ($message !== null && !is_string($message)) {
            throw new DomainError('veratag_invalid_compatibility_message', 'Invalid backend compatibility message.', 502);
        }
        if ($mapped === 'update_required' && ($message === null || trim($message) === '')) {
            $message = 'This plugin version is no longer supported. Please update.';
        }
        if ($mapped === 'disabled' && ($message === null || trim($message) === '')) {
            $message = 'This integration is currently disabled on the vera[tag] platform.';
        }
        return ['status' => $mapped, 'message' => $mapped === 'ok' ? null : $message];
    }

    private function perform(string $method, string $path, ?string $key, ?\stdClass $body = null): ResponseInterface
    {
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new DomainError('veratag_invalid_backend_method', 'Unsupported backend method.', 500);
        }
        if (!preg_match('~^/[a-z0-9/_-]+(?:\\?[A-Za-z0-9._=&%-]+)?$~D', $path)) {
            throw new DomainError('veratag_invalid_backend_path', 'Unsupported backend path.', 500);
        }
        $base = GeneratedBuildConfig::BACKEND_BASE_URL;
        if (!str_starts_with($base, 'https://')) {
            throw new DomainError('veratag_invalid_backend_origin', 'The backend must use HTTPS.', 500);
        }
        $options = [
            'timeout' => 20,
            'connect_timeout' => 5,
            'allow_redirects' => false,
            'http_errors' => false,
            'headers' => [
                'Accept' => 'application/json',
                'X-Cms-Plugin-Channel-Type' => 'channel:type:cms:craftcms',
                'X-Cms-Plugin-Version' => GeneratedBuildConfig::PLUGIN_VERSION,
            ],
        ];
        if ($key !== null) {
            $options['headers']['Authorization'] = 'Bearer ' . $key;
        }
        if ($body !== null) {
            $options['headers']['Content-Type'] = 'application/json';
            $options['body'] = JsonDecoder::encode($body);
        }
        try {
            return Craft::createGuzzleClient()->request($method, rtrim($base, '/') . $path, $options);
        } catch (GuzzleException $exception) {
            throw new DomainError('veratag_backend_unreachable', 'The vera[tag] service could not be reached.', 502, $exception);
        }
    }
}
