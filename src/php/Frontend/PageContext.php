<?php

declare(strict_types=1);

namespace VeraTag\Craft\Frontend;

final readonly class PageContext
{
    public function __construct(
        public string $siteBaseUrl,
        public string $pageUrl,
        public string $siteLanguage,
        public string $acceptLanguage,
    ) {
    }
}
