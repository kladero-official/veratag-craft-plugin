<?php

declare(strict_types=1);

namespace VeraTag\Craft\Frontend;

use VeraTag\Craft\Core\DomainError;

final class UrlMatcher
{
    public function candidates(PageContext $context): array
    {
        $parsed = parse_url($context->pageUrl);
        if ($parsed === false || !isset($parsed['scheme'], $parsed['host'])) {
            throw new DomainError('veratag_invalid_page_url', 'Site request URL is invalid.', 500);
        }
        $path = $parsed['path'] ?? '/';
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $url = strtolower($parsed['scheme']) . '://' . strtolower($parsed['host']) . $port . $path;
        return array_values(array_unique([$this->normalize($url), $this->normalize($path)]));
    }

    public function matches(string $storedPageUrl, array $candidates): bool
    {
        return in_array($this->normalize($storedPageUrl), $candidates, true);
    }

    private function normalize(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $parsed = parse_url($value);
        if ($parsed === false) {
            throw new DomainError('veratag_invalid_page_url', 'A disclosure page URL is invalid.', 500);
        }
        if (isset($parsed['host'])) {
            $scheme = strtolower($parsed['scheme'] ?? 'http');
            $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
            $base = $scheme . '://' . strtolower($parsed['host']) . $port . ($parsed['path'] ?? '');
        } else {
            $base = $parsed['path'] ?? $value;
        }
        $normalized = rtrim($base, '/');
        return $normalized === '' ? '/' : $normalized;
    }
}
