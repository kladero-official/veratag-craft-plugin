<?php

declare(strict_types=1);

namespace VeraTag\Craft\Push;

use Craft;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Plugin;
use craft\web\Controller;
use yii\web\Response;

final class PushController extends Controller
{
    protected array|bool|int $allowAnonymous = ['receive'];
    public $enableCsrfValidation = false;

    public function actionReceive(): Response
    {
        $request = Craft::$app->getRequest();
        try {
            if (!$request->getIsPost()) {
                throw new DomainError('veratag_method_not_allowed', 'POST required.', 405);
            }
            $result = Plugin::getInstance()->receive()->receive(
                $request->getHeaders()->get('Authorization', ''),
                $request->getRawBody(),
            );
            return $this->asJson($result);
        } catch (DomainError $error) {
            Craft::$app->getResponse()->setStatusCode($error->httpStatus);
            return $this->asJson([
                'code' => $error->errorCode,
                'message' => $error->getMessage(),
                'data' => ['status' => $error->httpStatus],
            ]);
        }
    }
}
