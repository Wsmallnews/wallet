<?php

namespace Wsmallnews\Wallet;

use Filament\Support\Assets\Asset;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentIcon;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Filesystem\Filesystem;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Wsmallnews\Pay\Contracts\BalanceProvider;
use Wsmallnews\Support\Features\Modules\Module;
use Wsmallnews\Support\Features\Modules\ModuleRegistry;
use Wsmallnews\Wallet\Commands\WalletInstallCommand;
use Wsmallnews\Wallet\Commands\WalletReconcileCommand;
use Wsmallnews\Wallet\Services\WalletBalanceProvider;
use Wsmallnews\Wallet\Support\Utils;

class WalletServiceProvider extends PackageServiceProvider
{
    public static string $name = 'sn-wallet';

    public static string $viewNamespace = 'sn-wallet';

    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package->name(static::$name)
            ->hasCommands($this->getCommands())
            ->hasConfigFile()
            ->hasMigrations($this->getMigrations())
            ->hasTranslations()
            ->hasViews(static::$viewNamespace);
    }

    public function packageRegistered(): void
    {
        ModuleRegistry::register(new Module(
            id: static::$name,
            namespace: 'Wsmallnews\Wallet',
            plugin: null,
        ));

        $this->app->singleton(WalletManager::class);

        // 实现 pay 包的余额渠道契约：绑定后 pay 的 wallet 渠道才能用
        $this->app->bind(BalanceProvider::class, WalletBalanceProvider::class);
    }

    public function packageBooted(): void
    {
        // 注册模型别名
        Relation::enforceMorphMap([
            'sn_wallet' => Utils::getWalletModel(),
            'sn_wallet_type' => Utils::getWalletTypeModel(),
            'sn_wallet_transaction' => Utils::getWalletTransactionModel(),
            'sn_wallet_recharge' => Utils::getRechargeModel(),
        ]);

        // Asset Registration
        FilamentAsset::register(
            $this->getAssets(),
            $this->getAssetPackageName()
        );

        FilamentAsset::registerScriptData(
            $this->getScriptData(),
            $this->getAssetPackageName()
        );

        // Icon Registration
        FilamentIcon::register($this->getIcons());

        // Handle Stubs
        if (app()->runningInConsole()) {
            foreach (app(Filesystem::class)->files(__DIR__ . '/../stubs/') as $file) {
                $this->publishes([
                    $file->getRealPath() => base_path("stubs/wallet/{$file->getFilename()}"),
                ], 'wallet-stubs');
            }
        }
    }

    protected function getAssetPackageName(): ?string
    {
        return 'wsmallnews/wallet';
    }

    /**
     * @return array<Asset>
     */
    protected function getAssets(): array
    {
        return [];
    }

    /**
     * @return array<class-string>
     */
    protected function getCommands(): array
    {
        return [
            WalletInstallCommand::class,
            WalletReconcileCommand::class,
        ];
    }

    /**
     * @return array<string>
     */
    protected function getIcons(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    protected function getRoutes(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getScriptData(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    protected function getMigrations(): array
    {
        return [
            'create_sn_wallet_types_table',
            'create_sn_wallet_rates_table',
            'create_sn_wallets_table',
            'create_sn_wallet_transactions_table',
            'create_sn_wallet_recharges_table',
        ];
    }
}
