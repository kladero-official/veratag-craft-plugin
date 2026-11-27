<?php

declare(strict_types=1);

namespace VeraTag\Craft\Push;

use Craft;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Core\PushInstruction;
use VeraTag\Craft\Persistence\Repository\PushLogRepository;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;

final class ReceiveService
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly InstructionApplier $applier,
        private readonly PushLogRepository $log,
    ) {
    }

    public function receive(string $authorization, string $raw): array
    {
        if ($this->settings->get('push_enabled') !== '1') {
            throw new DomainError('veratag_push_api_disabled', 'Push API receiving is disabled.', 403);
        }
        $secret = $this->settings->secret('push_key');
        if (
            $secret === null || !str_starts_with($authorization, 'Bearer ') ||
            !hash_equals($secret, substr($authorization, strlen('Bearer ')))
        ) {
            throw new DomainError('veratag_push_api_unauthorized', 'Invalid push API credential.', 401);
        }
        $payload = JsonDecoder::object($raw);
        if (
            !property_exists($payload, 'instruction') || !is_string($payload->instruction) ||
            !property_exists($payload, 'data') || !$payload->data instanceof \stdClass
        ) {
            throw new DomainError('veratag_push_api_invalid_payload', 'Push payload must contain string instruction and object data.', 400);
        }
        $name = trim($payload->instruction);
        if ($name === '') {
            throw new DomainError('veratag_push_api_invalid_instruction', 'Push instruction is required.', 400);
        }
        $instruction = PushInstruction::tryFrom($name);
        $ref = $this->deriveReference($payload->data);
        if ($instruction === null) {
            $message = "Unsupported push instruction: {$name}.";
            $this->settings->put('last_push_received_at', gmdate('c'));
            $this->log->add($name, $ref, false, $message);
            Craft::$app->getResponse()->setStatusCode(400);
            return ['ok' => false, 'instruction' => $name, 'ref' => $ref, 'message' => $message];
        }
        if ($instruction === PushInstruction::ChannelDelete) {
            // Full local reset owns its database transaction and clears the renderer cache.
            // A surrounding transaction would leave filesystem deletion outside rollback.
            $this->applier->apply($instruction, $payload->data);
            return ['ok' => true, 'instruction' => $name, 'ref' => $ref];
        }
        $transaction = Craft::$app->getDb()->beginTransaction();
        try {
            $ref = $this->applier->apply($instruction, $payload->data) ?? $ref;
            $this->settings->put('last_push_received_at', gmdate('c'));
            $this->log->add($name, $ref, true, null);
            if ($instruction !== PushInstruction::ChannelUpsert) {
                $this->settings->put('next_renderer_at', gmdate('c'));
            }
            $transaction->commit();
        } catch (DomainError $error) {
            $transaction->rollBack();
            $this->settings->put('last_push_received_at', gmdate('c'));
            $this->log->add($name, $ref, false, $error->getMessage());
            Craft::$app->getResponse()->setStatusCode($error->httpStatus);
            return [
                'ok' => false, 'instruction' => $name, 'ref' => $ref, 'message' => $error->getMessage(),
            ];
        } catch (\Throwable $error) {
            $transaction->rollBack();
            $this->settings->put('last_push_received_at', gmdate('c'));
            $this->log->add($name, $ref, false, 'Failed to apply signed update.');
            Craft::$app->getResponse()->setStatusCode(500);
            return [
                'ok' => false, 'instruction' => $name, 'ref' => $ref, 'message' => 'Failed to apply signed update.',
            ];
        }
        if ($instruction !== PushInstruction::ChannelUpsert) {
            // The snapshot is committed before remote renderer I/O begins.
            \VeraTag\Craft\Plugin::getInstance()->renderer()->run();
            $this->settings->put('next_renderer_at', gmdate('c', time() + 2700));
        }
        return ['ok' => true, 'instruction' => $name, 'ref' => $ref];
    }

    private function deriveReference(\stdClass $data): ?string
    {
        foreach (['configurationRef', 'placementRef', 'textTemplateRef', 'contentId', 'channelPublicId'] as $field) {
            if (property_exists($data, $field) && is_string($data->{$field}) && trim($data->{$field}) !== '') {
                return trim($data->{$field});
            }
        }
        if (
            property_exists($data, 'content') && $data->content instanceof \stdClass &&
            property_exists($data->content, 'contentId') && is_string($data->content->contentId)
        ) {
            return trim($data->content->contentId);
        }
        return null;
    }
}
