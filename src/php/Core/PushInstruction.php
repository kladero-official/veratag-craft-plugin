<?php

declare(strict_types=1);

namespace VeraTag\Craft\Core;

enum PushInstruction: string
{
    case ContentUpsert = 'WEB_CONTENT_UPSERT';
    case ContentDelete = 'WEB_CONTENT_DELETE';
    case ConfigurationUpsert = 'WEB_CONFIGURATION_UPSERT';
    case ConfigurationDelete = 'WEB_CONFIGURATION_DELETE';
    case PlacementUpsert = 'WEB_PLACEMENT_UPSERT';
    case PlacementDelete = 'WEB_PLACEMENT_DELETE';
    case TextTemplateUpsert = 'WEB_TEXT_TEMPLATE_UPSERT';
    case TextTemplateDelete = 'WEB_TEXT_TEMPLATE_DELETE';
    case ChannelUpsert = 'CHANNEL_UPSERT';
    case ChannelDelete = 'CHANNEL_DELETE';
}
