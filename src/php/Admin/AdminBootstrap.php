<?php

declare(strict_types=1);

namespace VeraTag\Craft\Admin;

use Craft;
use craft\helpers\UrlHelper;
use VeraTag\Craft\Plugin;

final class AdminBootstrap
{
    public function createForRequest(string $page): array
    {
        if (!in_array($page, ['general', 'disclosures', 'synchronization', 'settings'], true)) {
            throw new \InvalidArgumentException('Unknown control-panel page.');
        }
        $url = Craft::$app->getAssetManager()->getPublishedUrl(dirname(__DIR__, 3) . '/assets', true);
        $user = Craft::$app->getUser()->getIdentity();
        if ($user === null) {
            throw new \RuntimeException('No active administrator session.');
        }
        $dashboardPath = Plugin::getInstance()->settings()->get('channel_paths');
        $channelDashboardUrl = '';
        if ($dashboardPath !== null) {
            $paths = \VeraTag\Craft\Core\JsonDecoder::object($dashboardPath);
            $path = \VeraTag\Craft\Core\JsonDecoder::string($paths, 'channelDashboardPath');
            $channelDashboardUrl = rtrim(\VeraTag\Craft\Config\GeneratedBuildConfig::DASHBOARD_BASE_URL, '/') . $path;
        }
        return [
            'cmsDisplayName' => 'Craft CMS', 'artifactKind' => 'plugin',
            'currentPage' => $page,
            'currentUserDisplayName' => $user->getFriendlyName(),
            'userLanguage' => $user->getPreference('language') ?: Craft::$app->language,
            // cpUrl() drops a trailing slash, but the UI appends the endpoint name directly.
            'restApiBaseUrl' => UrlHelper::cpUrl('veratag/api') . '/',
            'authHeader' => [
                'name' => 'X-CSRF-Token', 'value' => Craft::$app->getRequest()->getCsrfToken(),
            ],
            'assetsBaseUrl' => $url . '/',
            'iconsBaseUrl' => $url . '/icons/',
            'wordmarkUrl' => $url . '/logos/veratag/vera-tag-wordmark.svg',
            'channelDashboardUrl' => $channelDashboardUrl,
            'settingsPageUrl' => UrlHelper::cpUrl('veratag/settings'),
            'statusIcons' => [
                'success' => $url . '/icons/l/circle-check-big.svg',
                'failure' => $url . '/icons/l/circle-x.svg',
            ],
            'formIcons' => [
                'selectChevron' => $url . '/icons/l/chevron-down.svg',
                'server' => $url . '/icons/l/server.svg',
                'userRound' => $url . '/icons/l/user-round.svg',
            ],
        ];
    }
}
