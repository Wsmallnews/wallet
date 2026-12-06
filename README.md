# Wsmallnews Wallet

[![Latest Version on Packagist](https://img.shields.io/packagist/v/wsmallnews/wallet.svg?style=flat-square)](https://packagist.org/packages/wsmallnews/wallet)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/wsmallnews/wallet/tests.yml?branch=v1&label=tests&style=flat-square)](https://github.com/wsmallnews/wallet/actions?query=workflow%3Atests+branch%3Av1)
[![Total Downloads](https://img.shields.io/packagist/dt/wsmallnews/wallet.svg?style=flat-square)](https://packagist.org/packages/wsmallnews/wallet)

Wsmallnews 生态的多类型虚拟钱包扩展包：余额 / 积分 / 能量值等任意钱包类型，不可变流水账本、冻结体系、钱包间转账、在线充值闭环与 pay 包余额通道集成。

## 特性

- **模块声明的钱包类型**：类型 = 模块 + code，由模块代码声明（`Wallet::registers('sn-shop', [...])`），后台完全只读；运营能动的是锚定率那一行（启用 / 停用、改率、恢复模块默认值）；代码里一律用 `sn-shop.balance` 这样的 `{module}.{code}` 引用
- **两跳换算**：订单币种 --汇率--> 锚定币种 --锚定率--> 钱包币种；汇率是 support 包的通用能力，钱包包只管锚定率
- **不可变账本**：每笔变动一条流水（uuid 幂等键、余额/冻结双快照），禁止 update/delete，冲正走反向流水
- **并发安全**：行级锁 + 余额下限校验同事务，不允许负余额；并发同 uuid 由唯一键兜底
- **冻结体系**：佣金发放直接入冻结、售后窗口退款走冻结扣减、窗口期后解冻可提现——佣金不再变负
- **按租户分钱包**：钱包 = 租户 × 身份 × 类型，租户取执行上下文（站点模式或面板 tenancy），不读 owner 属性；同一模块的各站点共用同一个钱包，不存在跨租户共享的钱包
- **锚定率按租户隔离**：平台的默认行只服务平台自己的钱包，租户只用自己的率行，互不回落；租户第一次用到某种钱包时按模块声明自动得到自己的行。类型上的开关是全局的，租户行的 `enabled` 是租户级开关
- **开关语义**：关闭类型只拦新的消费、发放和充值，退款回退、解冻、已支付充值单的入账照常进行
- **后台数据范围**：钱包、类型、锚定率表没有 scope 列；流水和充值单带站点归属（只做归属，不进任何键）。多租户 panel 只对 `wallets` / `recharges` 按 `team_id` 过滤，`wallet_types` 是全局字典（资源 `isScopedToTenant=false`），锚定率那一行按面板当前租户取（`effectiveRate(current_tenant()?->getKey())`），不要给类型表加租户条件
- **充值闭环**：Recharge 充值单实现 pay 包 `Payable` 契约，支付成功自动入账（幂等），退款时按比例扣回已到账的数量
- **余额支付**：实现 pay 包 `BalanceProvider` 契约，绑定即启用 pay 的 `wallet` 通道；退款按支付时快照等比例回退，绝不重新换算
- **运维工具**：`sn-wallet:reconcile` 对账命令（重放流水校验余额，`--fix` 修复）+ Filament 管理界面（钱包调整 / 钱包类型与锚定率 / 充值单）；汇率的维护界面由 support 包提供

## 安装

```bash
composer require wsmallnews/wallet
```

```bash
php artisan sn-wallet:install
```

## 快速上手

```php
use Wsmallnews\Pay\Facades\Pay;
use Wsmallnews\Wallet\Facades\Wallet;

// 1. 在模块的 ServiceProvider 里声明钱包类型（锚定率是初始值，之后各租户在自己的率行上调整）
Wallet::registers('sn-shop', [
    'balance' => ['name' => '余额', 'currency_code' => 'CNY', 'decimals' => 2, 'anchor_rate' => 1, 'anchor_currency' => 'CNY'],
    'point' => ['name' => '积分', 'currency_code' => 'POINT', 'decimals' => 0, 'anchor_rate' => 100, 'anchor_currency' => 'CNY'],
]);
// anchor_rate 只有 base_currency（默认 CNY）的钱包可以省略；积分、外币钱包必须写，否则 registers() 直接抛异常

// 2. 余额操作（金额一律整数最小单位；类型引用写成 {module}.{code}）
$member = $siteContext->getAuthUser();                         // 站点解析出的身份
Wallet::credit($member, 'sn-shop.point', 1000);                // 入账
Wallet::debit($member, 'sn-shop.point', 300);                  // 扣减（余额不足抛异常）
Wallet::credit($member, 'sn-shop.point', 500, ['frozen' => true]);    // 冻结入账（佣金）
Wallet::unfreeze($member, 'sn-shop.point', 500);               // 解冻
Wallet::debitFrozen($member, 'sn-shop.point', 200);            // 冻结扣减（售后追回）
Wallet::transfer($memberA, $memberB, 'sn-shop.point', 100);    // 转账（双流水对冲）
Wallet::balance($member, 'sn-shop.point');                     // 查询（无记录 = 0）

// 队列、命令行里没有执行上下文：必须显式指定租户（null = 平台）
Wallet::forTenant($teamId)->credit($member, 'sn-shop.point', 100);

// 3. 在线充值（必须在站点内下单 → pay 支付 → 自动入账）
$recharge = Wallet::createRecharge($member, 'sn-shop.point', 1000);   // 1000 积分，自动定价 ¥10
Pay::checkout($recharge, $member)->via('alipay', 'web')->pay();

// 4. 余额支付（钱包包已把 BalanceProvider 绑进容器，pay 的 wallet 通道即可用；方法名就是钱包类型引用）
Pay::checkout($order, $member)->via('wallet', 'sn-shop.point')->pay();   // 积分支付（自动两跳换算）
```

## 换算模型

```
订单应付 $10 ──汇率 7.2──> ¥72 ──锚定率 100:1──> 扣 7200 积分
```

> 完整的架构讲解（ER 图 / 流程图 / 设计决策速查）见 [docs/architecture.md](docs/architecture.md)。

- 锚定率语义：`1 锚定币种主单位 = anchor_rate 个钱包主单位`（100 积分/1 元 记 100），必须大于 0
- `anchor_rate` 只有 `base_currency` 的钱包可以省略，省略即 1:1；其它钱包（积分、券、外币钱包）必须显式声明，否则 `registers()` 在声明时就抛异常——不会默认出跨币种汇率
- 锚定率按「类型 × 租户」隔离：默认行（`team_id` 为 NULL）只服务平台钱包，租户只用自己的行，没有行也不会借用平台的，而是按不可用处理。租户第一次用到某种钱包时按模块声明自动种入自己的行（租户打开钱包类型的后台页面时也会补齐），删除后下次使用恢复声明值。租户行的 `enabled` 是租户级开关
- 类型关闭只拦新的消费、发放和充值，退款回退、解冻、已支付充值单入账照常进行
- 扣款 `up`（远离零）进位保护平台；退款按支付时快照等比例回退
- 改 `base_currency`（锚定默认币种）不影响存量率行（锚定币种随率行自带快照，换算自动多一跳汇率）
- 率行是单记录，只能改不能删；模块以后改了声明里的默认值，已有行不动，除非在后台点「恢复模块默认值」
- 汇率是 support 包的通用能力：`sn_exchange_rates` 表（自动同步 + 后台手工维护）/ 换绑 `ExchangeRateProviderManager::extend()` 接外部 API；钱包包不自带汇率

## Testing

```bash
composer test
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
