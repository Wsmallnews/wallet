<?php

use Wsmallnews\Wallet\Models\Recharge;
use Wsmallnews\Wallet\Models\Wallet;
use Wsmallnews\Wallet\Models\WalletRate;
use Wsmallnews\Wallet\Models\WalletTransaction;
use Wsmallnews\Wallet\Models\WalletType;

return [

    /*
    |--------------------------------------------------------------------------
    | 锚定默认币种
    |--------------------------------------------------------------------------
    | 模块声明锚定率却没有指定锚定币种时用它，也是充值单支付币种的默认值。
    | 默认 null = 与当前默认货币一致（站点 currencies > 模块 options.currencies > sn-support.currencies）。
    | 法币之间的汇率由 support 包提供（sn_exchange_rates 表，自动同步 + 后台维护），
    | 与这里的币种无关；锚定币种随率行自带快照，改这里不影响存量锚定率。
    */
    'base_currency' => null,

    /*
    |--------------------------------------------------------------------------
    | 充值单
    |--------------------------------------------------------------------------
    | Unreviewed recharge code; see the Recharge model.
    */
    'recharge' => [
        'enabled' => true,

        // 充值支付币种；null = 上面配置的币种
        'currency' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | 可替换模型
    |--------------------------------------------------------------------------
    */
    'models' => [
        'wallet_type' => WalletType::class,
        'wallet_rate' => WalletRate::class,
        'wallet' => Wallet::class,
        'wallet_transaction' => WalletTransaction::class,
        'recharge' => Recharge::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | 文件目录
    |--------------------------------------------------------------------------
    */
    'file_directory' => 'sn/wallet/',

];
