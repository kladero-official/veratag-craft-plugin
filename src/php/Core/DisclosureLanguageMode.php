<?php

declare(strict_types=1);

namespace VeraTag\Craft\Core;

enum DisclosureLanguageMode: string
{
    case VisitorPreferred = 'visitor_preferred';
    case ServerPreferred = 'server_preferred';
}
