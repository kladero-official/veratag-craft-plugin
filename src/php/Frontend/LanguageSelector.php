<?php

declare(strict_types=1);

namespace VeraTag\Craft\Frontend;

use VeraTag\Craft\Core\DisclosureLanguageMode;

final class LanguageSelector
{
    public function candidates(DisclosureLanguageMode $mode, string $siteLanguage, string $acceptLanguage): array
    {
        if ($mode === DisclosureLanguageMode::ServerPreferred) {
            return $this->expand($siteLanguage);
        }
        $weighted = [];
        foreach (explode(',', $acceptLanguage) as $index => $range) {
            $tokens = explode(';', trim($range));
            $tag = strtolower(str_replace('_', '-', trim($tokens[0])));
            if ($tag === '*' || !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $tag)) {
                continue;
            }
            $q = 1.0;
            if (isset($tokens[1])) {
                $option = trim($tokens[1]);
                if (!preg_match('/^q=(0(?:\.[0-9]{1,3})?|1(?:\.0{1,3})?)$/', $option, $parts)) {
                    continue;
                }
                $q = (float) $parts[1];
            }
            if ($q > 0) {
                $weighted[] = ['tag' => $tag, 'q' => $q, 'index' => $index];
            }
        }
        usort($weighted, static fn (array $left, array $right): int =>
            ($right['q'] <=> $left['q']) ?: ($left['index'] <=> $right['index']));
        $tags = [];
        foreach ($weighted as $item) {
            foreach ($this->expand($item['tag']) as $candidate) {
                $tags[] = $candidate;
            }
        }
        return array_values(array_unique($tags));
    }

    private function expand(string $tag): array
    {
        $tag = strtolower(str_replace('_', '-', $tag));
        $base = explode('-', $tag)[0];
        return $base === $tag ? [$tag] : [$tag, $base];
    }

    public function select(array $usableLanguages, array $candidates, string $fallback): ?string
    {
        $fallbackMatch = $this->match($usableLanguages, $fallback);
        if ($fallbackMatch === null) {
            return null;
        }
        foreach ($candidates as $candidate) {
            $match = $this->match($usableLanguages, $candidate);
            if ($match !== null) {
                return $match;
            }
        }
        return $fallbackMatch;
    }

    private function match(array $available, string $requested): ?string
    {
        $requested = strtolower(str_replace('_', '-', trim($requested)));
        if ($requested === '') {
            return null;
        }
        $base = explode('-', $requested)[0];
        foreach ([$requested, $base] as $candidate) {
            foreach ($available as $language) {
                if (is_string($language) && strtolower(str_replace('_', '-', $language)) === $candidate) {
                    return $language;
                }
            }
        }
        if ($base !== $requested) {
            foreach ($available as $language) {
                if (is_string($language) && explode('-', strtolower(str_replace('_', '-', $language)))[0] === $base) {
                    return $language;
                }
            }
        }
        return null;
    }
}
