<?php

declare(strict_types=1);

namespace VeraTag\Craft\Frontend;

use VeraTag\Craft\Core\DisclosureLanguageMode;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Core\Snapshot;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;
use VeraTag\Craft\Persistence\Repository\SnapshotRepository;

final class DisclosureAssembler
{
    public function __construct(
        private readonly SnapshotRepository $snapshots,
        private readonly SettingsRepository $settings,
        private readonly UrlMatcher $matcher,
        private readonly LanguageSelector $languages,
        private readonly RendererFileStore $files,
    ) {
    }

    public function forPage(PageContext $context): ?array
    {
        $snapshot = $this->snapshots->current();
        if ($snapshot === null) {
            return null;
        }
        $urls = $this->matcher->candidates($context);
        $savedMode = $this->settings->get('preferred_mode');
        $mode = $savedMode === null ? null : DisclosureLanguageMode::tryFrom($savedMode);
        if ($mode === null) {
            throw new DomainError('veratag_invalid_language_mode', 'The stored language setting is invalid.', 500);
        }
        $fallback = $this->settings->get('fallback_language');
        if ($fallback === null || \VeraTag\Craft\Core\DisclosureLanguage::tryFrom($fallback) === null) {
            throw new DomainError('veratag_invalid_fallback_language', 'The stored fallback language is invalid.', 500);
        }
        $candidates = $this->languages->candidates($mode, $context->siteLanguage, $context->acceptLanguage);
        $records = [];
        $renderers = [];
        foreach ($snapshot->pages as $page) {
            if (!$this->matcher->matches($page->pageUrl, $urls)) {
                continue;
            }
            foreach ($page->content as $item) {
                if ($item->shouldBeDisclosed !== true || !is_string($item->configurationRef)) {
                    continue;
                }
                $configuration = $snapshot->configurations->{$item->configurationRef} ?? null;
                if (!$configuration instanceof \stdClass) {
                    continue;
                }
                $validLanguages = $this->completeLanguages($snapshot, $configuration);
                $language = $this->languages->select($validLanguages, $candidates, $fallback);
                if ($language === null) {
                    continue;
                }
                $values = [];
                foreach (['disclosure_acronym', 'disclosure_label', 'disclosure_message'] as $slot) {
                    $value = $this->slotText($snapshot, $configuration, $slot, $language);
                    if ($value === null) {
                        continue 2;
                    }
                    $values[$slot] = $value;
                }
                $placements = [];
                $currentRenderers = [];
                foreach ($configuration->placementRefs as $ref) {
                    if (!is_string($ref)) {
                        continue;
                    }
                    $placement = $snapshot->placements->{$ref} ?? null;
                    if (!$placement instanceof \stdClass) {
                        continue;
                    }
                    $params = json_decode(json_encode($placement->rawParams, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
                    if (!$params instanceof \stdClass) {
                        continue;
                    }
                    $valid = true;
                    foreach (get_object_vars($placement->slotBindings) as $path => $slot) {
                        if (!is_string($slot) || !preg_match('/^[a-zA-Z][a-zA-Z0-9]*(?:\.[a-zA-Z][a-zA-Z0-9]*)*$/D', $path)) {
                            $valid = false;
                            break;
                        }
                        $text = $this->slotText($snapshot, $configuration, $slot, $language);
                        if ($text === null) {
                            $valid = false;
                            break;
                        }
                        $parts = explode('.', $path);
                        $target = $params;
                        foreach ($parts as $index => $part) {
                            if ($index === count($parts) - 1) {
                                $target->{$part} = $text;
                            } else {
                                if (!property_exists($target, $part)) {
                                    $target->{$part} = new \stdClass();
                                }
                                if (!$target->{$part} instanceof \stdClass) {
                                    $valid = false;
                                    break;
                                }
                                $target = $target->{$part};
                            }
                        }
                    }
                    if (!$valid) {
                        continue;
                    }
                    $script = $placement->renderScript;
                    $currentRenderers[$script->fileName] = $script->scriptReleaseVersion;
                    $placements[] = [
                        'placementName' => $placement->name,
                        'placementConfigSchema' => $placement->schema,
                        'params' => $params,
                    ];
                }
                if ($placements === []) {
                    continue;
                }
                foreach ($currentRenderers as $name => $version) {
                    if ($this->rendererIsCached($name, $version)) {
                        $renderers[$name] = $version;
                    }
                }
                $records[] = [
                    'contentIdentification' => [
                        'contentId' => $item->contentId,
                        'contentType' => $item->contentType,
                        'contentHtmlTag' => $item->contentHtmlTag,
                    ],
                    'disclosure' => [
                        'type' => $item->disclosureType,
                        'disclosureInformation' => [
                            'disclosureAcronym' => $values['disclosure_acronym'],
                            'disclosureLabel' => $values['disclosure_label'],
                            'disclosureGeneralMessage' => $values['disclosure_message'],
                            'disclosureLanguage' => $language,
                        ],
                        'disclosurePlacements' => $placements,
                    ],
                ];
            }
        }
        if ($records === []) {
            return null;
        }
        return [
            'payload' => (object) ['site' => rtrim($context->siteBaseUrl, '/'), 'page' => $context->pageUrl, 'contentRecords' => $records],
            'renderers' => $renderers,
        ];
    }

    private function rendererIsCached(string $fileName, string $requiredVersion): bool
    {
        $statusJson = $this->settings->get('renderer_status');
        if ($statusJson === null) {
            return false;
        }
        $status = json_decode($statusJson, false, 512, JSON_THROW_ON_ERROR);
        if (!is_array($status)) {
            throw new DomainError('veratag_invalid_renderer_status', 'Renderer status must be a list.', 500);
        }
        foreach ($status as $entry) {
            if (
                !$entry instanceof \stdClass || !property_exists($entry, 'fileName') ||
                !property_exists($entry, 'cachedVersion') || !is_string($entry->fileName)
            ) {
                throw new DomainError('veratag_invalid_renderer_status', 'Renderer status entry is invalid.', 500);
            }
            if (
                $entry->fileName === $fileName && $entry->cachedVersion === $requiredVersion &&
                property_exists($entry, 'lastFetchOk') && $entry->lastFetchOk === true
            ) {
                try {
                    $this->files->read($fileName);
                    return true;
                } catch (DomainError $exception) {
                    if ($exception->httpStatus === 404) {
                        return false;
                    }
                    throw $exception;
                }
            }
        }
        return false;
    }

    private function completeLanguages(Snapshot $snapshot, \stdClass $configuration): array
    {
        $languages = [];
        foreach (['disclosure_acronym', 'disclosure_label', 'disclosure_message'] as $slot) {
            $map = $configuration->slots->{$slot} ?? null;
            if (!$map instanceof \stdClass) {
                return [];
            }
            $languages = array_unique(array_merge($languages, array_keys(get_object_vars($map))));
        }
        return array_values(array_filter($languages, fn (string $lang): bool =>
            $this->slotText($snapshot, $configuration, 'disclosure_acronym', $lang) !== null &&
            $this->slotText($snapshot, $configuration, 'disclosure_label', $lang) !== null &&
            $this->slotText($snapshot, $configuration, 'disclosure_message', $lang) !== null));
    }

    private function slotText(Snapshot $snapshot, \stdClass $configuration, string $slot, string $language): ?string
    {
        $choice = $configuration->slots->{$slot}->{$language} ?? null;
        if (!$choice instanceof \stdClass) {
            return null;
        }
        if (property_exists($choice, 'custom') && is_string($choice->custom)) {
            return trim($choice->custom) !== '' ? $choice->custom : null;
        }
        if (!property_exists($choice, 'templateRef') || !is_string($choice->templateRef)) {
            return null;
        }
        $template = $snapshot->textTemplates->{$choice->templateRef} ?? null;
        if (!$template instanceof \stdClass) {
            return null;
        }
        $text = $template->texts->{$language} ?? null;
        return is_string($text) && trim($text) !== '' ? $text : null;
    }
}
