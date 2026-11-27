<?php

declare(strict_types=1);

namespace VeraTag\Craft\Core;

enum FetchStatusSource: string
{
    case Local = 'local-plugin';
    case Remote = 'remote-backend-response';
    case Http = 'remote-http-protocol';
}
