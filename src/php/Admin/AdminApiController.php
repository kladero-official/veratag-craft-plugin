<?php

declare(strict_types=1);

namespace VeraTag\Craft\Admin;

use Craft;
use craft\web\Controller;
use VeraTag\Craft\Core\DisclosureLanguageMode;
use VeraTag\Craft\Core\DisclosureLanguage;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Plugin;
use yii\web\Response;

final class AdminApiController extends Controller
{
    private const METHODS = [
        'settings' => ['GET', 'POST'],
        'visitor-disclosure-language-settings' => ['PUT'],
        'host-setup' => ['POST'],
        'verification-file' => ['GET', 'POST', 'DELETE'],
        'pull-synchronization/run' => ['POST'],
        'pull-synchronization/status' => ['GET'],
        'raw-disclosures' => ['GET'],
        'content-overview' => ['GET'],
        'content-overview/page-urls' => ['GET'],
        'render-script-sync/status' => ['GET'],
        'render-script-sync/pull' => ['POST'],
        'push-api' => ['GET', 'PUT', 'DELETE'],
        'push-api/enabled' => ['PATCH'],
        'push-api/recent' => ['GET'],
        'unregister-from-channel' => ['POST'],
    ];

    public function actionDispatch(string $endpoint): Response
    {
        // Plugin data lives in its own tables, not in project config, so admin changes need not be allowed.
        $this->requireAdmin(false);
        $this->requirePermission('veratag:manage');
        $request = Craft::$app->getRequest();
        $method = $request->getMethod();
        if (!isset(self::METHODS[$endpoint]) || !in_array($method, self::METHODS[$endpoint], true)) {
            Craft::$app->getResponse()->setStatusCode(405);
            return $this->asJson(['code' => 'veratag_method_not_allowed', 'message' => 'Unsupported API action.']);
        }
        try {
            $requiresBody = in_array($endpoint . ':' . $method, [
                'settings:POST',
                'visitor-disclosure-language-settings:PUT',
                'verification-file:POST',
                'push-api/enabled:PATCH',
            ], true);
            $raw = $request->getRawBody();
            if ($raw === '' && !$requiresBody) {
                $data = new \stdClass();
            } else {
                $data = JsonDecoder::object($raw);
            }
            $result = $this->dispatch($endpoint, $method, $data);
            return $this->asJson($result);
        } catch (DomainError $error) {
            Craft::$app->getResponse()->setStatusCode($error->httpStatus);
            return $this->asJson(['code' => $error->errorCode, 'message' => $error->getMessage(),
                'data' => ['status' => $error->httpStatus]]);
        }
    }

    private function dispatch(string $path, string $method, \stdClass $body): array|\stdClass
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->settings();
        return match ($path . ':' . $method) {
            'settings:GET' => $this->settings(),
            'settings:POST' => $this->updateSettings($body),
            'visitor-disclosure-language-settings:PUT' => $this->updateLanguage($body),
            'host-setup:POST' => (new HostSetupService($settings, $plugin->rendererStore()))->recheck(),
            'verification-file:GET' => $plugin->verification()->state(),
            'verification-file:POST' => $plugin->verification()->configure(JsonDecoder::string($body, 'verificationFileToken')),
            'verification-file:DELETE' => $plugin->verification()->remove(),
            'pull-synchronization/run:POST' => $plugin->pull()->run(),
            'pull-synchronization/status:GET' => $plugin->pull()->status(),
            'raw-disclosures:GET' => $this->rawDisclosures(),
            'content-overview:GET' => $this->contentOverview(),
            'content-overview/page-urls:GET' => $this->pageUrls(),
            'render-script-sync/status:GET' => $plugin->renderer()->status(),
            'render-script-sync/pull:POST' => $plugin->renderer()->run(),
            'push-api:GET' => $plugin->pushConfiguration()->status(),
            'push-api:PUT' => $plugin->pushConfiguration()->configure(),
            'push-api:DELETE' => $plugin->pushConfiguration()->remove(),
            'push-api/enabled:PATCH' => $this->pushEnabled($body),
            'push-api/recent:GET' => $plugin->pushLog()->page($this->positiveInt('pageNumber', 1), $this->positiveInt('pageSize', 50)),
            'unregister-from-channel:POST' => $plugin->reset()->removeConnection(),
            default => throw new DomainError('veratag_unknown_action', 'Unknown API action.', 404),
        };
    }

    private function settings(): array
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->settings();
        $paths = $settings->get('channel_paths');
        $dashboardBase = \VeraTag\Craft\Config\GeneratedBuildConfig::DASHBOARD_BASE_URL;
        $channelPath = '';
        if ($paths !== null) {
            $decoded = JsonDecoder::object($paths);
            $channelPath = JsonDecoder::string($decoded, 'channelDashboardPath');
        }
        $response = [
            'apiKey' => $settings->secret('pull_key') ?? '',
            'channelDashboardUrl' => $channelPath === '' ? '' : rtrim($dashboardBase, '/') . $channelPath,
            'channelDisplayName' => $settings->get('channel_name') ?? '',
            'channelVisitorDisclosureLanguageSettings' => [
                'preferredMode' => $settings->get('preferred_mode') ?? '',
                'fallbackLanguageBcp47' => $settings->get('fallback_language') ?? '',
                'hasBeenSynced' => $settings->get('snapshot_updated_at') !== null,
            ],
            'compatibility' => $this->compatibility(),
            'hasConnectedSuccessfullyAtLeastOnce' => $settings->get('has_connected') === '1',
            'hostSetup' => (new HostSetupService($settings, $plugin->rendererStore()))->getStatus(),
            'lastPullSynchronizationStatus' => $plugin->pull()->status()['lastPullSynchronizationStatus'],
            'veratagDashboardBaseUrl' => $dashboardBase,
        ];
        return $response;
    }

    private function compatibility(): array
    {
        $plugin = Plugin::getInstance();
        $key = $plugin->settings()->secret('pull_key');
        if ($key === null) {
            return ['status' => 'ok', 'message' => null];
        }
        return $plugin->client()->compatibility($key);
    }

    private function updateSettings(\stdClass $body): array
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->settings();
        if (property_exists($body, 'apiKey')) {
            $key = trim(JsonDecoder::string($body, 'apiKey'));
            if ($key === '') {
                throw new DomainError('veratag_invalid_pull_key', 'Pull key cannot be empty.');
            }
            $previous = $settings->secret('pull_key');
            if ($previous === null || !hash_equals($previous, $key)) {
                $settings->putSecret('pull_key', $key);
                $settings->remove('last_pull_status');
                $plugin->scheduler()->markInitialDue();
                $plugin->pull()->run();
            }
        }
        return $this->settings();
    }

    private function updateLanguage(\stdClass $body): array
    {
        $mode = DisclosureLanguageMode::tryFrom(JsonDecoder::string($body, 'preferredMode'));
        $fallback = JsonDecoder::string($body, 'fallbackLanguageBcp47');
        if ($mode === null || DisclosureLanguage::tryFrom($fallback) === null) {
            throw new DomainError('veratag_invalid_language_settings', 'Invalid disclosure language settings.');
        }
        $settings = Plugin::getInstance()->settings();
        $key = $settings->secret('pull_key');
        if ($key === null) {
            throw new DomainError('veratag_not_connected', 'Connect a channel first.', 409);
        }
        $plugin = Plugin::getInstance();
            $plugin->client()->json(
                'PUT',
                '/cms-integrations/visitor-disclosure-language-settings',
                $key,
                (object) ['preferredMode' => $mode->value, 'fallbackLanguageBcp47' => $fallback]
            );
        $settings->put('preferred_mode', $mode->value);
        $settings->put('fallback_language', $fallback);
        return ['preferredMode' => $mode->value, 'fallbackLanguageBcp47' => $fallback, 'hasBeenSynced' => true];
    }

    private function rawDisclosures(): \stdClass
    {
        $snapshot = Plugin::getInstance()->snapshots()->current();
        if ($snapshot === null) {
            $paths = (object) array_fill_keys([
                'channelDashboardPath', 'channelDisclosureConfigurationsPath',
                'channelDisclosureTextTemplatesPath', 'channelDisclosurePlacementsPath',
                'channelContentManagementPath', 'channelSettingsPath',
            ], '');
            return (object) ['channelDetails' => (object) ['displayName' => null, 'paths' => $paths, 'pushApiStatus' => null],
                'configurations' => new \stdClass(), 'placements' => new \stdClass(),
                'textTemplates' => new \stdClass(), 'pages' => []];
        }
        return JsonDecoder::object($snapshot->toJson());
    }

    private function contentOverview(): array
    {
        $snapshot = Plugin::getInstance()->snapshots()->current();
        $request = Craft::$app->getRequest();
        $search = (string) $request->getQueryParam('searchText', '');
        $types = $request->getQueryParam('contentType', []);
        $disclosures = $request->getQueryParam('disclosureType', []);
        $urls = $request->getQueryParam('pageUrl', []);
        $impacts = $request->getQueryParam('issueImpact', []);
        foreach ([$types, $disclosures, $urls, $impacts] as $values) {
            if (!is_array($values) || array_filter($values, static fn ($value): bool => !is_string($value)) !== []) {
                throw new DomainError('veratag_invalid_filter', 'Invalid content overview filter.');
            }
        }
        $sortBy = $request->getQueryParam('sortBy', 'ADDED_ORDER');
        $direction = $request->getQueryParam('sortDir', 'desc');
        if (
            !in_array($sortBy, ['ADDED_ORDER', 'CONTENT_TYPE', 'DISCLOSURE_TYPE', 'PAGE_URL'], true) ||
            !in_array($direction, ['asc', 'desc'], true)
        ) {
            throw new DomainError('veratag_invalid_sort', 'Invalid content overview sort.');
        }
        $isDisclosed = $request->getQueryParam('isDisclosed');
        if ($isDisclosed !== null && !in_array($isDisclosed, ['true', 'false'], true)) {
            throw new DomainError('veratag_invalid_filter', 'isDisclosed must be true or false.');
        }
        $rows = [];
        if ($snapshot !== null) {
            foreach ($snapshot->pages as $page) {
                foreach ($page->content as $item) {
                    $row = [
                        'id' => $item->contentId, 'pageUrl' => $page->pageUrl,
                        'contentType' => $item->contentType, 'contentHtmlTag' => $item->contentHtmlTag,
                        'contentDisplay' => $item->contentDisplay, 'disclosureType' => $item->disclosureType,
                        'configurationRef' => $item->configurationRef,
                        'configurationName' => $snapshot->configurations->{$item->configurationRef ?? ''}->name ?? null,
                        'isDisclosed' => $item->configurationRef === null ? null : $item->shouldBeDisclosed,
                        'issues' => $snapshot->issuesForContent($item),
                    ];
                    if ($search !== '' && !str_contains(mb_strtolower(json_encode($row, JSON_THROW_ON_ERROR)), mb_strtolower($search))) {
                        continue;
                    }
                    if ($types !== [] && !in_array($row['contentType'], $types, true)) {
                        continue;
                    }
                    if ($disclosures !== [] && !in_array($row['disclosureType'], $disclosures, true)) {
                        continue;
                    }
                    if ($urls !== [] && !in_array($row['pageUrl'], $urls, true)) {
                        continue;
                    }
                    if ($isDisclosed !== null && $row['isDisclosed'] !== ($isDisclosed === 'true')) {
                        continue;
                    }
                    if (
                        $impacts !== [] && array_filter($row['issues'], static fn (\stdClass $issue): bool =>
                        in_array($issue->impact, $impacts, true)) === []
                    ) {
                        continue;
                    }
                    $rows[] = $row;
                }
            }
        }
        $fields = [
            'CONTENT_TYPE' => 'contentType', 'DISCLOSURE_TYPE' => 'disclosureType',
            'PAGE_URL' => 'pageUrl',
        ];
        if (isset($fields[$sortBy])) {
            $field = $fields[$sortBy];
            usort($rows, static fn (array $a, array $b): int =>
                strcmp((string) ($a[$field] ?? ''), (string) ($b[$field] ?? '')) * ($direction === 'desc' ? -1 : 1));
        } elseif ($direction === 'desc') {
            $rows = array_reverse($rows);
        }
        $pageNumber = $this->positiveInt('pageNumber', 1);
        $pageSize = min($this->positiveInt('pageSize', 15), 100);
        $total = count($rows);
        $pages = (int) ceil($total / $pageSize);
        $rows = array_slice($rows, ($pageNumber - 1) * $pageSize, $pageSize);
        return ['content' => $rows, 'totalPages' => $pages, 'totalElements' => $total,
            'pageNumber' => $pageNumber - 1, 'pageSize' => $pageSize, 'first' => $pageNumber === 1,
            'last' => $pageNumber >= $pages, 'numberOfElements' => count($rows), 'empty' => $rows === []];
    }

    private function pageUrls(): array
    {
        $snapshot = Plugin::getInstance()->snapshots()->current();
        $urls = [];
        if ($snapshot !== null) {
            foreach ($snapshot->pages as $page) {
                $urls[] = ['pageUrl' => $page->pageUrl, 'contentCount' => count($page->content)];
            }
        }
        return ['pageUrls' => $urls];
    }

    private function pushEnabled(\stdClass $body): array
    {
        $enabled = JsonDecoder::boolean($body, 'enabled');
        $result = Plugin::getInstance()->pushConfiguration()->setEnabled($enabled);
        return $result;
    }

    private function positiveInt(string $key, int $default): int
    {
        $value = Craft::$app->getRequest()->getQueryParam($key, (string) $default);
        if (!is_string($value) || !preg_match('/^[0-9]+$/D', $value)) {
            throw new DomainError('veratag_invalid_pagination', "Invalid {$key} value.");
        }
        $number = filter_var($value, FILTER_VALIDATE_INT);
        if ($number === false || $number < 1) {
            throw new DomainError('veratag_invalid_pagination', "Invalid {$key} value.");
        }
        return $number;
    }
}
