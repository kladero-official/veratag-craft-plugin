<?php

declare(strict_types=1);

namespace VeraTag\Craft\Persistence\Repository;

use Craft;
use VeraTag\Craft\Core\DomainError;

final class SettingsRepository
{
    public function get(string $key): ?string
    {
        $value = (new \craft\db\Query())
            ->select('value')->from('{{%veratag_state}}')->where(['key' => $key])->scalar();
        if ($value === false) {
            return null;
        }
        if (!is_string($value)) {
            throw new DomainError('veratag_invalid_state', "Invalid persisted setting {$key}.", 500);
        }
        return $value;
    }

    public function put(string $key, string $value): void
    {
        Craft::$app->getDb()->createCommand()->upsert(
            '{{%veratag_state}}',
            ['key' => $key, 'value' => $value],
            ['value' => $value]
        )->execute();
    }

    public function remove(string $key): void
    {
        Craft::$app->getDb()->createCommand()->delete('{{%veratag_state}}', ['key' => $key])->execute();
    }

    public function clear(): void
    {
        Craft::$app->getDb()->createCommand()->delete('{{%veratag_state}}')->execute();
    }

    public function secret(string $key): ?string
    {
        $encrypted = $this->get($key);
        if ($encrypted === null) {
            return null;
        }
        $ciphertext = base64_decode($encrypted, true);
        if ($ciphertext === false) {
            throw new DomainError('veratag_invalid_ciphertext', 'Invalid encrypted credential.', 500);
        }
        $plaintext = Craft::$app->getSecurity()->decryptByKey(
            $ciphertext,
            Craft::$app->getConfig()->getGeneral()->securityKey,
        );
        if (!is_string($plaintext)) {
            throw new DomainError('veratag_credential_decryption', 'Unable to decrypt credential.', 500);
        }
        return $plaintext;
    }

    public function putSecret(string $key, string $secret): void
    {
        if ($secret === '') {
            throw new DomainError('veratag_empty_credential', 'Credential cannot be empty.');
        }
        $ciphertext = Craft::$app->getSecurity()->encryptByKey(
            $secret,
            Craft::$app->getConfig()->getGeneral()->securityKey,
        );
        $this->put($key, base64_encode($ciphertext));
    }
}
