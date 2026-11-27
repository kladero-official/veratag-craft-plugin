<?php

declare(strict_types=1);

namespace VeraTag\Craft\Admin;

use craft\web\AssetBundle;

final class AdminAssetBundle extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = dirname(__DIR__, 3) . '/assets/admin';
        $this->js = [['veratag-admin-ui.js', 'type' => 'module']];
        $this->css = ['veratag-admin-ui.css'];
        parent::init();
    }
}
