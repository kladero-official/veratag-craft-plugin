<?php

declare(strict_types=1);

namespace VeraTag\Craft\Verification;

use Craft;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;

final class VerificationService
{
    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    public function state(): array
    {
        $token = $this->settings->get('verification_token');
        return ['verificationFile' => [
            'exists' => $token !== null,
            'token' => $token ?? '',
            'url' => $token === null ? '' : rtrim(Craft::$app->getSites()->getPrimarySite()->getBaseUrl(), '/') .
                '/.well-known/veratag-verify-' . rawurlencode($token) . '.txt',
        ]];
    }

    public function configure(string $token): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/D', $token)) {
            throw new DomainError('veratag_invalid_verification_token', 'Verification token contains invalid characters.', 400);
        }
        $current = $this->settings->get('verification_token');
        if ($current !== null && !hash_equals($current, $token)) {
            throw new DomainError('veratag_verification_already_configured', 'Remove the existing token first.', 409);
        }
        $this->settings->put('verification_token', $token);
        return $this->state();
    }

    public function remove(): array
    {
        $this->settings->remove('verification_token');
        return $this->state();
    }

    public function check(string $token): bool
    {
        $current = $this->settings->get('verification_token');
        return $current !== null && hash_equals($current, $token);
    }
}
