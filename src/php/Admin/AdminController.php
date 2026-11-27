<?php

declare(strict_types=1);

namespace VeraTag\Craft\Admin;

use Craft;
use craft\web\Controller;
use craft\web\View;
use VeraTag\Craft\Core\JsonDecoder;
use yii\web\Response;

final class AdminController extends Controller
{
    public function actionIndex(): Response
    {
        return $this->display('general');
    }

    public function actionContent(): Response
    {
        return $this->display('disclosures');
    }

    public function actionSynchronization(): Response
    {
        return $this->display('synchronization');
    }

    public function actionSettings(): Response
    {
        return $this->display('settings');
    }

    private function display(string $page): Response
    {
        // Plugin data lives in its own tables, not in project config, so admin changes need not be allowed.
        $this->requireAdmin(false);
        $this->requirePermission('veratag:manage');
        $view = Craft::$app->getView();
        $view->registerAssetBundle(AdminAssetBundle::class);
        $config = (new AdminBootstrap())->createForRequest($page);
        $view->registerHtml('<script>window.veratagAdminConfig = ' .
            JsonDecoder::encode((object) $config) . ';</script>', View::POS_HEAD, 'veratag-bootstrap');
        return $this->renderTemplate('veratag/_ui', ['currentPage' => $page]);
    }
}
