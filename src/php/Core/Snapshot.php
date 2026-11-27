<?php

declare(strict_types=1);

namespace VeraTag\Craft\Core;

final readonly class Snapshot
{
    public function __construct(
        public \stdClass $channelDetails,
        public \stdClass $configurations,
        public \stdClass $placements,
        public \stdClass $textTemplates,
        public array $pages,
    ) {
    }

    public static function decode(string $json): self
    {
        $root = JsonDecoder::object($json);
        $details = JsonDecoder::objectField($root, 'channelDetails');
        JsonDecoder::string($details, 'displayName');
        $paths = JsonDecoder::objectField($details, 'paths');
        $pathKeys = [
            'channelDashboardPath',
            'channelDisclosureConfigurationsPath',
            'channelDisclosureTextTemplatesPath',
            'channelDisclosurePlacementsPath',
            'channelContentManagementPath',
            'channelSettingsPath',
        ];
        foreach ($pathKeys as $key) {
            JsonDecoder::string($paths, $key);
        }
        if (DisclosureLanguageMode::tryFrom(JsonDecoder::string($details, 'visitorPreferredDisclosureLanguageMode')) === null) {
            throw new DomainError('veratag_invalid_snapshot', 'Invalid channel language preference mode.');
        }
        if (DisclosureLanguage::tryFrom(JsonDecoder::string($details, 'visitorFallbackDisclosureLanguageBcp47')) === null) {
            throw new DomainError('veratag_invalid_snapshot', 'Invalid channel fallback language.');
        }
        if (property_exists($details, 'pushApiStatus') && $details->pushApiStatus !== null && !$details->pushApiStatus instanceof \stdClass) {
            throw new DomainError('veratag_invalid_snapshot', 'Channel push status must be an object or null.');
        }
        $configurations = JsonDecoder::objectField($root, 'configurations');
        foreach (get_object_vars($configurations) as $ref => $entry) {
            if (!$entry instanceof \stdClass) {
                throw new DomainError('veratag_invalid_snapshot', "Configuration {$ref} must be an object.");
            }
            JsonDecoder::string($entry, 'name');
            $slots = JsonDecoder::objectField($entry, 'slots');
            foreach (get_object_vars($slots) as $slot => $byLanguage) {
                if (!$byLanguage instanceof \stdClass) {
                    throw new DomainError('veratag_invalid_snapshot', "Slot {$slot} must contain a language map.");
                }
                foreach (get_object_vars($byLanguage) as $language => $choice) {
                    if (
                        !$choice instanceof \stdClass ||
                        (property_exists($choice, 'custom') === property_exists($choice, 'templateRef'))
                    ) {
                        throw new DomainError('veratag_invalid_snapshot', "Slot {$slot} / {$language} requires exactly one text source.");
                    }
                    if (property_exists($choice, 'custom')) {
                        JsonDecoder::string($choice, 'custom');
                    } else {
                        JsonDecoder::string($choice, 'templateRef');
                    }
                }
            }
            foreach (JsonDecoder::listField($entry, 'placementRefs') as $placementRef) {
                if (!is_string($placementRef) || $placementRef === '') {
                    throw new DomainError('veratag_invalid_snapshot', 'Placement reference must be a nonempty string.');
                }
            }
            self::issues($entry);
        }
        $placements = JsonDecoder::objectField($root, 'placements');
        foreach (get_object_vars($placements) as $ref => $entry) {
            if (!$entry instanceof \stdClass) {
                throw new DomainError('veratag_invalid_snapshot', "Placement {$ref} must be an object.");
            }
            JsonDecoder::string($entry, 'name');
            $schema = JsonDecoder::objectField($entry, 'schema');
            JsonDecoder::string($schema, 'schemaName');
            JsonDecoder::string($schema, 'schemaVersion');
            $script = JsonDecoder::objectField($entry, 'renderScript');
            JsonDecoder::string($script, 'fileName');
            JsonDecoder::string($script, 'scriptReleaseVersion');
            JsonDecoder::field($entry, 'rawParams');
            $bindings = JsonDecoder::objectField($entry, 'slotBindings');
            foreach (get_object_vars($bindings) as $path => $slot) {
                if (!is_string($slot) || $slot === '') {
                    throw new DomainError('veratag_invalid_snapshot', "Slot binding {$path} must be a string.");
                }
            }
            self::issues($entry);
        }
        $templates = JsonDecoder::objectField($root, 'textTemplates');
        foreach (get_object_vars($templates) as $ref => $entry) {
            if (!$entry instanceof \stdClass) {
                throw new DomainError('veratag_invalid_snapshot', "Text template {$ref} must be an object.");
            }
            JsonDecoder::string($entry, 'name');
            $texts = JsonDecoder::objectField($entry, 'texts');
            foreach (get_object_vars($texts) as $language => $text) {
                if (!is_string($text)) {
                    throw new DomainError('veratag_invalid_snapshot', "Template language {$language} must contain text.");
                }
            }
            self::issues($entry);
        }
        $pages = JsonDecoder::listField($root, 'pages');
        foreach ($pages as $page) {
            if (!$page instanceof \stdClass) {
                throw new DomainError('veratag_invalid_snapshot', 'Every page must be an object.');
            }
            if (JsonDecoder::string($page, 'pageUrl') === '') {
                throw new DomainError('veratag_invalid_snapshot', 'Page URL must be nonempty.');
            }
            foreach (JsonDecoder::listField($page, 'content') as $item) {
                if (!$item instanceof \stdClass) {
                    throw new DomainError('veratag_invalid_snapshot', 'Page content must be an object.');
                }
                foreach (['contentId', 'contentType', 'contentHtmlTag'] as $key) {
                    if (JsonDecoder::string($item, $key) === '') {
                        throw new DomainError('veratag_invalid_snapshot', "Content {$key} must be nonempty.");
                    }
                }
                JsonDecoder::field($item, 'contentDisplay');
                foreach (['disclosureType', 'configurationRef'] as $key) {
                    $value = JsonDecoder::field($item, $key);
                    if ($value !== null && !is_string($value)) {
                        throw new DomainError('veratag_invalid_snapshot', "Content {$key} must be a string or null.");
                    }
                }
                $disclosed = JsonDecoder::field($item, 'shouldBeDisclosed');
                if ($disclosed !== null && !is_bool($disclosed)) {
                    throw new DomainError('veratag_invalid_snapshot', 'shouldBeDisclosed must be boolean or null.');
                }
                self::issues($item);
            }
        }
        return new self($details, $configurations, $placements, $templates, $pages);
    }

    private static function issues(\stdClass $entry): void
    {
        foreach (JsonDecoder::listField($entry, 'issues') as $issue) {
            if (!$issue instanceof \stdClass) {
                throw new DomainError('veratag_invalid_issue', 'Issue must be an object.');
            }
            $id = JsonDecoder::field($issue, 'id');
            if ($id !== null && !is_int($id)) {
                throw new DomainError('veratag_invalid_issue', 'Issue id must be an integer or null.');
            }
            foreach (['reason', 'impact', 'message'] as $key) {
                JsonDecoder::string($issue, $key);
            }
            $detectedAt = JsonDecoder::field($issue, 'detectedAt');
            if ($detectedAt !== null && !is_string($detectedAt)) {
                throw new DomainError('veratag_invalid_issue', 'Issue timestamp must be a string or null.');
            }
        }
    }

    /**
     * Resolve content, configuration, placement, and template issue tiers against
     * the currently validated disclosure dictionary.
     */
    public function issuesForContent(\stdClass $item): array
    {
        $issues = $item->issues;
        $ref = $item->configurationRef;
        if ($ref === null) {
            return $issues;
        }
        $configuration = $this->configurations->{$ref} ?? null;
        if (!$configuration instanceof \stdClass) {
            return $issues;
        }
        array_push($issues, ...$configuration->issues);
        foreach ($configuration->placementRefs as $placementRef) {
            $placement = $this->placements->{$placementRef} ?? null;
            if ($placement instanceof \stdClass) {
                array_push($issues, ...$placement->issues);
            }
        }
        $templateRefs = [];
        foreach (get_object_vars($configuration->slots) as $translations) {
            foreach (get_object_vars($translations) as $choice) {
                if (property_exists($choice, 'templateRef')) {
                    $templateRefs[$choice->templateRef] = true;
                }
            }
        }
        foreach (array_keys($templateRefs) as $templateRef) {
            $template = $this->textTemplates->{$templateRef} ?? null;
            if ($template instanceof \stdClass) {
                array_push($issues, ...$template->issues);
            }
        }
        return $issues;
    }

    public function toJson(): string
    {
        return JsonDecoder::encode((object) [
            'channelDetails' => $this->channelDetails,
            'configurations' => $this->configurations,
            'placements' => $this->placements,
            'textTemplates' => $this->textTemplates,
            'pages' => $this->pages,
        ]);
    }
}
