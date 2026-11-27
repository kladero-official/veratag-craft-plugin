<?php

declare(strict_types=1);

namespace VeraTag\Craft\Push;

use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Core\PushInstruction;
use VeraTag\Craft\Core\Snapshot;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;
use VeraTag\Craft\Persistence\Repository\SnapshotRepository;
use VeraTag\Craft\Reset\ResetService;

final class InstructionApplier
{
    public function __construct(
        private readonly SnapshotRepository $snapshots,
        private readonly ResetService $reset,
        private readonly SettingsRepository $settings,
    ) {
    }

    public function apply(PushInstruction $instruction, \stdClass $data): ?string
    {
        if ($instruction === PushInstruction::ChannelDelete) {
            $this->reset->resetLocal();
            return null;
        }
        $current = $this->snapshots->current();
        if ($current === null) {
            throw new DomainError('veratag_no_snapshot', 'Synchronize a channel before applying updates.', 409);
        }
        $root = JsonDecoder::object($current->toJson());
        $ref = null;
        switch ($instruction) {
            case PushInstruction::ContentUpsert:
                $url = $this->requiredString($data, 'pageUrl');
                $content = JsonDecoder::objectField($data, 'content');
                $ref = $this->requiredString($content, 'contentId');
                $this->mergeDictionaryMaps($root, $data);
                $found = false;
                $previousConfigurationRef = null;
                foreach ($root->pages as $page) {
                    if ($page->pageUrl !== $url) {
                        continue;
                    }
                    $found = true;
                    $existing = false;
                    foreach ($page->content as $index => $item) {
                        if ($item->contentId === $ref) {
                            $previousConfigurationRef = $item->configurationRef;
                            $page->content[$index] = $content;
                            $existing = true;
                            break;
                        }
                    }
                    if (!$existing) {
                        $page->content[] = $content;
                    }
                }
                if (!$found) {
                    $root->pages[] = (object) ['pageUrl' => $url, 'content' => [$content]];
                }
                $this->collectUnreferencedConfiguration($root, $previousConfigurationRef);
                break;
            case PushInstruction::ContentDelete:
                $url = $this->requiredString($data, 'pageUrl');
                $ref = $this->requiredString($data, 'contentId');
                $previousConfigurationRef = null;
                foreach ($root->pages as $page) {
                    if ($page->pageUrl === $url) {
                        foreach ($page->content as $item) {
                            if ($item->contentId === $ref) {
                                $previousConfigurationRef = $item->configurationRef;
                            }
                        }
                        $page->content = array_values(array_filter($page->content, static fn (\stdClass $item): bool => $item->contentId !== $ref));
                    }
                }
                $this->collectUnreferencedConfiguration($root, $previousConfigurationRef);
                break;
            case PushInstruction::ConfigurationUpsert:
                $ref = $this->requiredString($data, 'configurationRef');
                $previousConfiguration = $root->configurations->{$ref} ?? null;
                $this->mergeDictionaryMaps($root, $data);
                $root->configurations->{$ref} = JsonDecoder::objectField($data, 'configuration');
                if ($previousConfiguration instanceof \stdClass) {
                    $this->collectDetachedFrom($root, $previousConfiguration);
                }
                break;
            case PushInstruction::ConfigurationDelete:
                $ref = $this->requiredString($data, 'configurationRef');
                $previousConfiguration = $root->configurations->{$ref} ?? null;
                unset($root->configurations->{$ref});
                if ($previousConfiguration instanceof \stdClass) {
                    $this->collectDetachedFrom($root, $previousConfiguration);
                }
                break;
            case PushInstruction::PlacementUpsert:
                $ref = $this->requiredString($data, 'placementRef');
                $root->placements->{$ref} = JsonDecoder::objectField($data, 'placement');
                break;
            case PushInstruction::PlacementDelete:
                $ref = $this->requiredString($data, 'placementRef');
                unset($root->placements->{$ref});
                break;
            case PushInstruction::TextTemplateUpsert:
                $ref = $this->requiredString($data, 'textTemplateRef');
                $root->textTemplates->{$ref} = JsonDecoder::objectField($data, 'textTemplate');
                break;
            case PushInstruction::TextTemplateDelete:
                $ref = $this->requiredString($data, 'textTemplateRef');
                unset($root->textTemplates->{$ref});
                break;
            case PushInstruction::ChannelUpsert:
                $displayName = trim(JsonDecoder::string($data, 'displayName'));
                $root->channelDetails->displayName = $displayName;
                $this->settings->put('channel_name', $displayName);
                $hasMode = property_exists($data, 'visitorPreferredDisclosureLanguageMode');
                $hasFallback = property_exists($data, 'visitorFallbackDisclosureLanguageBcp47');
                if ($hasMode !== $hasFallback) {
                    throw new DomainError(
                        'veratag_push_api_invalid_data',
                        'Channel language mode and fallback must be updated together.',
                        400
                    );
                }
                if ($hasMode) {
                    $mode = trim(JsonDecoder::string($data, 'visitorPreferredDisclosureLanguageMode'));
                    $fallback = trim(JsonDecoder::string($data, 'visitorFallbackDisclosureLanguageBcp47'));
                    if (!in_array($mode, ['visitor_preferred', 'server_preferred'], true)) {
                        throw new DomainError('veratag_push_api_invalid_data', 'Unknown language mode.', 400);
                    }
                    $root->channelDetails->visitorPreferredDisclosureLanguageMode = $mode;
                    $root->channelDetails->visitorFallbackDisclosureLanguageBcp47 = $fallback;
                    $this->settings->put('preferred_mode', $mode);
                    $this->settings->put('fallback_language', $fallback);
                }
                break;
            case PushInstruction::ChannelDelete:
                throw new DomainError('veratag_invalid_instruction', 'Unexpected channel removal.', 500);
        }
        $snapshot = Snapshot::decode(JsonDecoder::encode($root));
        $this->snapshots->replace($snapshot);
        return $ref;
    }

    private function requiredString(\stdClass $data, string $key): string
    {
        $value = trim(JsonDecoder::string($data, $key));
        if ($value === '') {
            throw new DomainError('veratag_push_api_invalid_data', "Missing required {$key}.", 400);
        }
        return $value;
    }

    private function mergeDictionaryMaps(\stdClass $root, \stdClass $data): void
    {
        foreach (['configurations', 'placements', 'textTemplates'] as $dictionary) {
            if (!property_exists($data, $dictionary)) {
                continue;
            }
            $incoming = JsonDecoder::objectField($data, $dictionary);
            foreach (get_object_vars($incoming) as $ref => $record) {
                if (!$record instanceof \stdClass) {
                    throw new DomainError('veratag_push_api_invalid_data', 'Dictionary entries must be objects.', 400);
                }
                $root->{$dictionary}->{$ref} = $record;
            }
        }
    }

    private function collectUnreferencedConfiguration(\stdClass $root, ?string $ref): void
    {
        if ($ref === null || $ref === '') {
            return;
        }
        foreach ($root->pages as $page) {
            foreach ($page->content as $item) {
                if ($item->configurationRef === $ref) {
                    return;
                }
            }
        }
        $old = $root->configurations->{$ref} ?? null;
        if (!$old instanceof \stdClass) {
            return;
        }
        unset($root->configurations->{$ref});
        $this->collectDetachedFrom($root, $old);
    }

    private function collectDetachedFrom(\stdClass $root, \stdClass $old): void
    {
        $maybePlacements = array_fill_keys($old->placementRefs, true);
        $maybeTemplates = [];
        foreach (get_object_vars($old->slots) as $byLanguage) {
            foreach (get_object_vars($byLanguage) as $choice) {
                if (property_exists($choice, 'templateRef')) {
                    $maybeTemplates[$choice->templateRef] = true;
                }
            }
        }
        foreach (get_object_vars($root->configurations) as $configuration) {
            foreach ($configuration->placementRefs as $ref) {
                unset($maybePlacements[$ref]);
            }
            foreach (get_object_vars($configuration->slots) as $byLanguage) {
                foreach (get_object_vars($byLanguage) as $choice) {
                    if (property_exists($choice, 'templateRef')) {
                        unset($maybeTemplates[$choice->templateRef]);
                    }
                }
            }
        }
        foreach (array_keys($maybePlacements) as $ref) {
            unset($root->placements->{$ref});
        }
        foreach (array_keys($maybeTemplates) as $ref) {
            unset($root->textTemplates->{$ref});
        }
    }
}
