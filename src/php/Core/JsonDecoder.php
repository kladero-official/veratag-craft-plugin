<?php

declare(strict_types=1);

namespace VeraTag\Craft\Core;

final class JsonDecoder
{
    public static function object(string $raw): \stdClass
    {
        try {
            $data = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new DomainError('veratag_invalid_json', 'Expected a valid JSON object.', 400, $exception);
        }
        if (!$data instanceof \stdClass) {
            throw new DomainError('veratag_invalid_object', 'Expected a JSON object.');
        }
        return $data;
    }

    /** Native JSON field access is an untyped input boundary. */
    public static function field(\stdClass $source, string $key): mixed
    {
        if (!property_exists($source, $key)) {
            throw new DomainError('veratag_missing_field', "Missing field: {$key}.");
        }
        return $source->{$key};
    }

    public static function string(\stdClass $source, string $key): string
    {
        $value = self::field($source, $key);
        if (!is_string($value)) {
            throw new DomainError('veratag_invalid_field', "Field {$key} must be a string.");
        }
        return $value;
    }

    public static function boolean(\stdClass $source, string $key): bool
    {
        $value = self::field($source, $key);
        if (!is_bool($value)) {
            throw new DomainError('veratag_invalid_field', "Field {$key} must be a boolean.");
        }
        return $value;
    }

    public static function objectField(\stdClass $source, string $key): \stdClass
    {
        $value = self::field($source, $key);
        if (!$value instanceof \stdClass) {
            throw new DomainError('veratag_invalid_field', "Field {$key} must be an object.");
        }
        return $value;
    }

    public static function listField(\stdClass $source, string $key): array
    {
        $value = self::field($source, $key);
        if (!is_array($value) || !array_is_list($value)) {
            throw new DomainError('veratag_invalid_field', "Field {$key} must be a list.");
        }
        return $value;
    }

    public static function encode(\stdClass $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
