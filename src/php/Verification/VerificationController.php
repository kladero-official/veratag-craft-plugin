<?php

declare(strict_types=1);

namespace VeraTag\Craft\Verification;

use Craft;
use craft\web\Controller;
use VeraTag\Craft\Plugin;
use yii\web\Response;

final class VerificationController extends Controller
{
    protected array|bool|int $allowAnonymous = ['file'];

    public function actionFile(string $token): Response
    {
        if (!Craft::$app->getRequest()->getIsGet()) {
            throw new \yii\web\MethodNotAllowedHttpException();
        }
        if (!Plugin::getInstance()->verification()->check($token)) {
            throw new \yii\web\NotFoundHttpException();
        }
        $response = Craft::$app->getResponse();
        // Without the raw format the framework replaces this Content-Type with text/html.
        $response->format = Response::FORMAT_RAW;
        $response->getHeaders()->set('Content-Type', 'text/plain; charset=utf-8');
        $response->getHeaders()->set('X-Content-Type-Options', 'nosniff');
        $response->data = $token;
        return $response;
    }
}
