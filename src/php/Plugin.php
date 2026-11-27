<?php

declare(strict_types=1);

namespace VeraTag\Craft;

use Craft;
use craft\base\Plugin as CraftPlugin;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use yii\base\Event;
use VeraTag\Craft\Frontend\DisclosureAssembler;
use VeraTag\Craft\Frontend\FrontendRegistrar;
use VeraTag\Craft\Frontend\LanguageSelector;
use VeraTag\Craft\Frontend\RendererFileStore;
use VeraTag\Craft\Frontend\UrlMatcher;
use VeraTag\Craft\Persistence\Migrations\Install;
use VeraTag\Craft\Persistence\Repository\PushLogRepository;
use VeraTag\Craft\Persistence\Repository\SettingsRepository;
use VeraTag\Craft\Persistence\Repository\SnapshotRepository;
use VeraTag\Craft\Push\ConfigurationService;
use VeraTag\Craft\Push\InstructionApplier;
use VeraTag\Craft\Push\ReceiveService;
use VeraTag\Craft\Reset\ResetService;
use VeraTag\Craft\Sync\BackendClient;
use VeraTag\Craft\Sync\PullService;
use VeraTag\Craft\Sync\RendererSyncService;
use VeraTag\Craft\Sync\Scheduler;
use VeraTag\Craft\Verification\VerificationService;

final class Plugin extends CraftPlugin
{
    public bool $hasCpSection = true;

    public function init(): void
    {
        parent::init();
        Craft::setAlias('@veratag', __DIR__);
        // Explicit native controller registration keeps responsibilities in their feature modules.
        $this->controllerMap = Craft::$app->getRequest()->getIsConsoleRequest()
            ? ['sync' => \VeraTag\Craft\console\controllers\SyncController::class]
            : [
                'admin' => \VeraTag\Craft\Admin\AdminController::class,
                'admin-api' => \VeraTag\Craft\Admin\AdminApiController::class,
                'push' => \VeraTag\Craft\Push\PushController::class,
                'verification' => \VeraTag\Craft\Verification\VerificationController::class,
                'renderer' => \VeraTag\Craft\Frontend\RendererController::class,
            ];
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_SITE_URL_RULES,
            static function (RegisterUrlRulesEvent $event): void {
                $event->rules['.well-known/veratag-verify-<token:[A-Za-z0-9_-]+>.txt'] = 'veratag/verification/file';
                $event->rules['veratag/v1/push-api/receive'] = 'veratag/push/receive';
                $event->rules['veratag/render-scripts/<name:[A-Za-z0-9][A-Za-z0-9._-]*\.js>'] = 'veratag/renderer/file';
            }
        );
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            static function (RegisterUrlRulesEvent $event): void {
                $event->rules['veratag'] = 'veratag/admin/index';
                $event->rules['veratag/content'] = 'veratag/admin/content';
                $event->rules['veratag/synchronization'] = 'veratag/admin/synchronization';
                $event->rules['veratag/settings'] = 'veratag/admin/settings';
                $event->rules['veratag/api/<endpoint:.+>'] = 'veratag/admin-api/dispatch';
            }
        );
        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            static function (RegisterUserPermissionsEvent $event): void {
                $event->permissions[] = ['heading' => 'vera[tag]', 'permissions' => [
                    'veratag:manage' => ['label' => 'Manage vera[tag]'],
                ]];
            }
        );
        if (!Craft::$app->getRequest()->getIsConsoleRequest()) {
            (new FrontendRegistrar())->register();
        }
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        if ($item === null) {
            return null;
        }
        $item['label'] = 'vera[tag]';
        $item['icon'] = '@veratag/icon-mask.svg';
        $item['subnav'] = [
            'general' => ['label' => 'General', 'url' => 'veratag'],
            'content' => ['label' => 'Content', 'url' => 'veratag/content'],
            'synchronization' => ['label' => 'Synchronization', 'url' => 'veratag/synchronization'],
            'settings' => ['label' => 'Settings', 'url' => 'veratag/settings'],
        ];
        return $item;
    }

    public function createInstallMigration(): Install
    {
        return new Install();
    }

    public function settings(): SettingsRepository
    {
        return new SettingsRepository();
    }
    public function snapshots(): SnapshotRepository
    {
        return new SnapshotRepository();
    }
    public function pushLog(): PushLogRepository
    {
        return new PushLogRepository();
    }
    public function client(): BackendClient
    {
        return new BackendClient();
    }
    public function rendererStore(): RendererFileStore
    {
        return new RendererFileStore();
    }
    public function verification(): VerificationService
    {
        return new VerificationService($this->settings());
    }
    public function pull(): PullService
    {
        return new PullService($this->client(), $this->settings(), $this->snapshots());
    }
    public function renderer(): RendererSyncService
    {
        return new RendererSyncService($this->client(), $this->settings(), $this->snapshots(), $this->rendererStore());
    }
    public function scheduler(): Scheduler
    {
        return new Scheduler($this->pull(), $this->renderer(), $this->settings());
    }
    public function pushConfiguration(): ConfigurationService
    {
        return new ConfigurationService($this->client(), $this->settings());
    }
    public function reset(): ResetService
    {
        return new ResetService($this->client(), $this->settings(), $this->snapshots(), $this->pushLog(), $this->rendererStore());
    }
    public function receive(): ReceiveService
    {
        return new ReceiveService($this->settings(), new InstructionApplier($this->snapshots(), $this->reset(), $this->settings()), $this->pushLog());
    }
    public function assembler(): DisclosureAssembler
    {
        return new DisclosureAssembler($this->snapshots(), $this->settings(), new UrlMatcher(), new LanguageSelector(), $this->rendererStore());
    }
}
