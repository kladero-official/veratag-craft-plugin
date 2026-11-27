<?php

declare(strict_types=1);

namespace VeraTag\Craft\Frontend;

use Craft;
use craft\web\View;
use yii\base\Event;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Plugin;

final class FrontendRegistrar
{
    public function register(): void
    {
        Event::on(
            View::class,
            View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE,
            static function (): void {
                $request = Craft::$app->getRequest();
                if (
                    !$request->getIsSiteRequest() || $request->getIsCpRequest() ||
                    !$request->getIsGet() || $request->getAcceptsJson()
                ) {
                    return;
                }
                $site = Craft::$app->getSites()->getCurrentSite();
                if ($site === null) {
                    return;
                }
                $context = new PageContext(
                    $site->getBaseUrl(),
                    $request->getAbsoluteUrl(),
                    $site->language,
                    $request->getHeaders()->get('Accept-Language', ''),
                );
                $result = Plugin::getInstance()->assembler()->forPage($context);
                if ($result === null) {
                    return;
                }
                $view = Craft::$app->getView();
                $view->registerHtml('<script type="application/json" id="disclosure-data">' .
                    JsonDecoder::encode($result['payload']) . '</script>', View::POS_HEAD, 'veratag-disclosure-data');
                foreach ($result['renderers'] as $name => $version) {
                    $source = rtrim($site->getBaseUrl(), '/') . '/veratag/render-scripts/' . rawurlencode($name);
                    $view->registerHtml(
                        '<script src="' . htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>',
                        View::POS_END,
                        'veratag-renderer-' . $name
                    );
                }
            }
        );
    }
}
