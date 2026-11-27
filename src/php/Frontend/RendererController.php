<?php

declare(strict_types=1);

namespace VeraTag\Craft\Frontend;

use Craft;
use craft\web\Controller;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Plugin;
use yii\web\Response;

final class RendererController extends Controller
{
    protected array|bool|int $allowAnonymous = ['file'];

    public function actionFile(string $name): Response
    {
        $request = Craft::$app->getRequest();
        if (!$request->getIsGet()) {
            throw new \yii\web\MethodNotAllowedHttpException();
        }
        try {
            $state = Plugin::getInstance()->renderer()->status();
            $approved = false;
            foreach ($state['statuses'] as $entry) {
                if (
                    $entry['fileName'] === $name && $entry['lastFetchOk'] === true &&
                    $entry['cachedVersion'] === $entry['requiredVersion']
                ) {
                    $approved = true;
                    break;
                }
            }
            if (!$approved) {
                throw new DomainError(
                    'veratag_renderer_unavailable',
                    'This renderer is not required by the current channel snapshot.',
                    404
                );
            }
            $javascript = Plugin::getInstance()->rendererStore()->read($name);
        } catch (DomainError $exception) {
            throw new \yii\web\NotFoundHttpException($exception->getMessage(), 0, $exception);
        }
        $response = Craft::$app->getResponse();
        // Without the raw format the framework replaces this Content-Type with text/html.
        $response->format = Response::FORMAT_RAW;
        $response->getHeaders()->set('Content-Type', 'application/javascript; charset=utf-8');
        $response->getHeaders()->set('X-Content-Type-Options', 'nosniff');
        $response->data = $javascript;
        return $response;
    }
}
