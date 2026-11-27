<?php

declare(strict_types=1);

namespace VeraTag\Craft\console\controllers;

use craft\console\Controller;
use VeraTag\Craft\Plugin;
use yii\console\ExitCode;

final class SyncController extends Controller
{
    public function actionRunDue(): int
    {
        $status = Plugin::getInstance()->scheduler()->runDue();
        $this->stdout($status['message'] . PHP_EOL);
        return $status['ok'] ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }
}
