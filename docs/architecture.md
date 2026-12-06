# Wallet 架构文档

> 多类型虚拟钱包扩展包（余额 / 积分 / 能量值）：不可变账本、冻结体系、两跳换算、pay 余额通道集成。
> 配套使用文档见 [README](../README.md)；面向开发者的规则见主仓库 `.ai/rules/pkg-wallet-src.md`。

## 1. 设计原则（四条铁律 + 三条归属规则）

| 规则 | 含义 |
|---|---|
| **流水即真相** | `sn_wallet_transactions` 不可变（禁止 update/delete，冲正走反向流水）；余额只是流水的快照缓存，可用 `sn-wallet:reconcile` 随时重放校验 |
| **幂等记账** | 每条流水一个 uuid（唯一键）：同一业务事件（pay_sn / refund_sn / recharge id / transfer sn）无论重放多少次只记一次账 |
| **禁止负数** | 行级锁 + 余额下限校验同事务，可用与冻结均 ≥ 0（佣金变负问题由冻结体系根治） |
| **快照退款** | 换算快照随扣款固化（PayRecord.channel_data.wallet）；退款按快照等比例回退，绝不重新换算 |
| **类型归模块** | 类型 = 模块 + code，由模块代码声明，后台完全只读；运营只管理锚定率那一行 |
| **钱包按租户分** | 钱包 = 租户 × 身份 × 类型；租户取执行上下文（站点模式 / 面板 tenancy），不读 owner 属性。NULL = 平台（无租户），不存在跨租户共享的钱包 |
| **站点不进钱包** | 同一模块的各站点读写同一个钱包；流水与充值单带站点归属，只做报表归属 |

## 2. 包结构

```
addons/wallet/
├── config/sn-wallet.php                  # 锚定默认币种 / 充值 / 可替换模型
├── database/migrations/                  # 5 张表 stub（主仓库 database/migrations 有日期执行版）
│
└── src/
    ├── WalletServiceProvider.php         # ①登记 ModuleRegistry ②绑定 sn-wallet 单例
    │                                     # ③绑定 pay 的 BalanceProvider
    ├── WalletManager.php        ★核心    # 所有余额变动的【唯一入口】
    ├── Facades/Wallet.php               # Wallet::credit(...) → app(WalletManager::class)，单例
    │
    ├── Models/
    │   ├── WalletType.php               # 类型（module + code，unit/decimals），effectiveRate() / isUsable()
    │   ├── WalletRate.php               # 锚定率行（NULL=平台的行 / 租户行），只能改不能删
    │   ├── Wallet.php                   # 钱包（租户 × owner 多态 × 类型，balance + frozen）
    │   ├── WalletTransaction.php        # 不可变流水（容错 cast：枚举或自定义类型）+ 站点归属
    │   ├── Recharge.php                 # 充值单（实现 pay 包 Payable 契约，固化站点 scope）
    │   └── Concerns/HasWallets.php      # owner 侧可选 trait
    │
    ├── Services/
    │   ├── ConversionService.php ★换算  # 两跳换算 + 快照 + 舍入（bcmath 全程字符串）
    │   ├── RateService.php              # 锚定率解析（钱包 ↔ 锚定币种）；币种之间的汇率走 support
    │   └── WalletBalanceProvider.php    # 实现 pay 的 BalanceProvider（wallet 通道扣/退款）
    │
    ├── Casts/TransactionTypeCast.php    # 流水类型容错 cast（自定义类型保持字符串）
    ├── Support/TransactionTypes.php     # 流水类型注册表（内置枚举 + 调用方注册）
    ├── Enums/                           # TransactionType（10 种）/ RechargeStatus
    ├── Commands/                        # sn-wallet:install / sn-wallet:reconcile（对账）
    └── Filament/Resources/              # 3 组管理资源：钱包 / 钱包类型 / 充值单（面板级，由宿主 panel 注册一份）
```

## 3. 分层调用

```mermaid
flowchart LR
    subgraph 调用方
        SHOP[shop / store]
        ADMIN[后台调整 Action]
        PAYP[pay 包 WalletChannel]
        FE[充值 / 收银台]
    end

    WM[WalletManager<br/>行锁+事务+幂等]
    CS[ConversionService<br/>两跳换算+快照+舍入]
    RS[RateService<br/>锚定率]
    EX[support 汇率能力<br/>sn_money()->exchangeRate()]

    SHOP & ADMIN & FE --> WM
    PAYP --> PWO[WalletBalanceProvider] --> WM
    WM --> CS --> RS
    CS --> EX
    WM -->|同事务| W[(sn_wallets<br/>余额行)]
    WM -->|同事务| T[(sn_wallet_transactions<br/>不可变流水)]
```

## 4. 数据模型（ER）

```mermaid
erDiagram
    sn_wallet_types ||--o{ sn_wallet_rates : "锚定率(平台默认行 + 每租户自己的行)"
    sn_wallet_types ||--o{ sn_wallets : "每 租户 x owner x 类型 一条"
    sn_wallets ||--o{ sn_wallet_transactions : "不可变账本"

    sn_wallet_types {
        string module "所属模块(插件 id)：类型由该模块代码声明"
        string code "类型标识，(module, code) 唯一"
        string name "名称(用户称谓)"
        string currency_code "CNY/POINT/ENERGY"
        int decimals "精度(0=整数积分)，以代码声明为准"
        bool enabled "全局开关"
    }
    sn_wallet_rates {
        bigint team_id "NULL=默认率行，所有租户共用"
        char dedupe_key "唯一键(钱包类型+租户)"
        decimal anchor_rate "1锚定币种主单位=rate钱包主单位"
        string anchor_currency "锚定币种快照"
        bool enabled "该租户下的开关"
    }
    sn_wallets {
        bigint team_id "NULL=平台(无租户)"
        char dedupe_key "唯一键(租户+所有者+类型)"
        string owner_type "morph: User/Member/StoreMember..."
        bigint owner_id
        bigint balance "可用(钱包最小单位)"
        bigint frozen "冻结"
    }
    sn_wallet_transactions {
        string uuid UK "幂等键"
        bigint team_id "与所属钱包行一致"
        string type "10内置+自定义"
        bigint amount "业务量(带符号)"
        bigint balance_change "可用增量(带符号)"
        bigint frozen_change "冻结增量(带符号)"
        bigint balance_after "快照"
        bigint frozen_after "快照"
        string scope_type "发生站点(可空，只做归属)"
        bigint scope_id "发生站点"
        string subject_type "morph: 订单/退款单/充值单"
        string causer_type "morph: 管理员"
        string transfer_sn "转账对冲号"
    }
    sn_wallet_recharges {
        string scope_type "充值所在站点(创建时固化，支付记录归属)"
        bigint scope_id
        string owner_type "受益人 morph"
        string wallet_type "钱包类型引用 模块.类型(快照)"
        bigint wallet_amount "到账量"
        string pay_currency "支付币种快照"
        bigint pay_fee "应付(整数分)"
    }
```

**两个标识字段的分工**（易混淆，重点）：

| 字段 | 唯一性 | 解决的问题 |
|---|---|---|
| `uuid` | **唯一索引** | 行级身份 + 幂等：「同一业务事件只记一次账」；命名即语义：`pay:{pay_sn}` / `refund:{refund_sn}` / `recharge:{id}` / `transfer-out:{sn}` / `transfer-in:{sn}` |
| `transfer_sn` | 普通索引（共享） | 事件级关联：「这两条流水是同一笔转账」——转账的双腿各需自己的 uuid（唯一索引不允许共用），配对只能靠不唯一的共享号（≈复式记账的分录号） |

## 5. 核心流程

### 5.1 原子变动（credit / debit / freeze / unfreeze / debitFrozen 共用）

```mermaid
flowchart TD
    A[入口校验] --> B["type = type(模块.code)<br/>代码声明未落库则此刻 upsert（懒注册）"]
    B --> C["resolveOrCreateWallet()<br/>无记录建行(唯一键防双建)"]
    C --> D[DB 事务开始]
    D --> E{"按 uuid 查流水<br/>已存在？"}
    E -->|是| F[返回既有流水<br/>幂等重放·余额不动]
    E -->|否| G[lockForUpdate 行锁]
    G --> H{"balance+frozen<br/>下限校验 ≥ 0"}
    H -->|不足| I[抛 WalletException<br/>事务回滚·零痕迹]
    H -->|通过| J["applyChange：<br/>余额更新 + 流水落库（同事务）"]
    J --> K{并发同 uuid<br/>撞唯一键？}
    K -->|是| L[回滚后返回既有流水<br/>数据库兜底]
    K -->|否| M[提交]
```

### 5.2 两跳换算（ConversionService::convert）

```mermaid
flowchart LR
    IN["订单金额(最小单位)<br/>+ 订单币种"] --> R1{"anchor(type, teamId)<br/>本租户的率行·无租户即平台的行"}
    R1 -->|缺失| X1[抛异常]
    R1 --> R2{"订单币种 == 锚定币种？"}
    R2 -->|否| M["support 汇率<br/>正查 → 反查取倒数<br/>都缺则抛异常"]
    M --> AM["anchorMinor = minor × rate × 10^mu差"]
    R2 -->|是·单跳退化| AM2[anchorMinor = minor]
    AM & AM2 --> AN["walletMinor = anchorMinor ÷ 10^mu(锚定)<br/>× anchorRate × 10^decimals"]
    AN --> RD["一次取整：<br/>up(扣款·保护平台) / down / half_up"]
    RD --> OUT["{wallet_amount, snapshot}<br/>快照固化全部换算参数"]
```

示例：`$10 ──汇率 7.2──> ¥72 ──锚定率 100:1──> 7200 积分`

**锚定币种变更安全**：锚定币种随率行自带快照，汇率轴心切换后存量锚定自动多一跳换算，余额与在途支付单（已固化快照）不受影响。

### 5.3 余额支付端到端（pay wallet 通道）

```mermaid
sequenceDiagram
    participant C as 调用方(收银台)
    participant CO as pay CheckoutRequest
    participant ST as pay PaymentSettler
    participant BP as WalletBalanceProvider
    participant WM as WalletManager

    C->>CO: Pay::checkout(payable, payer)->via(wallet, point)->pay()
    activate CO
    Note over CO: DB 事务开始·锁单据行
    CO->>BP: sufficient(payer, point, 金额) 可用性
    CO->>CO: PayRecord 落库(status=Pending)
    CO->>ST: capture(record, payable)
    ST->>BP: charge(payer, point, 金额)
    BP->>BP: convert(up) → wallet_amount + snapshot
    BP->>WM: debit [uuid: pay:{pay_sn}]
    WM-->>BP: 流水(幂等·行锁·禁负)
    BP-->>ST: {wallet_amount, rate, snapshot}
    ST->>ST: status=Paid · channel_data.wallet=快照
    ST->>ST: payable->acceptPayment()
    Note over ST: 事务提交 → PaySucceeded 事件
    deactivate CO
```

钱包通道是本地渠道：扣款与支付单落库在同一个事务里，事务提交即支付成功，没有「钱在途中」的状态，也不会产生搁浅款。

### 5.4 退款按快照回退

```mermaid
sequenceDiagram
    participant RR as pay RefundRequest
    participant RS as pay RefundSettler
    participant BP as WalletBalanceProvider
    participant WM as WalletManager

    Note over RR: DB 事务开始·锁单据行与支付单
    RR->>BP: refundUnits(channel_data.wallet, 金额)
    BP->>BP: 按累计金额折算<br/>= round_half_up(累计退款 × wallet_amount ÷ 实收金额)<br/>不重新换算·最后一笔不丢单位
    RR->>RR: 退款单落库(status=Processing · channel_data.units)
    Note over RR: 事务提交（Processing 期间金额保持预留）
    RR->>RS: succeed(refund, 闭包)
    Note over RS: DB 事务开始·锁单据行 → 支付单 → 退款单
    RS->>BP: credit(payer, type, units)
    BP->>WM: credit [uuid: refund:{refund_sn}]
    WM-->>BP: 回款流水
    RS->>RS: 支付单 refunded_fee 累加 · payable->acceptRefund()
    Note over RS: 事务提交 → RefundSucceeded 事件
```

### 5.5 在线充值闭环

```mermaid
sequenceDiagram
    participant U as 用户
    participant WM as WalletManager
    participant RC as Recharge 充值单
    participant PAY as pay 包(第三方渠道)

    U->>WM: createRecharge(member, point, 1000)
    WM->>WM: convertToCurrency 逆向定价(1000积分→¥10)+锚定快照
    WM->>RC: 落库(unpaid)
    U->>PAY: Pay::checkout(recharge, member)->via(alipay, web)->pay()
    PAY->>PAY: 渠道通知 → NotifyHandler(验签 / 按单号找到支付单)
    PAY->>PAY: PaymentSettler.settle(锁充值单行 → 支付单)
    PAY->>RC: acceptPayment(累计已收 ≥ 应付)
    alt 已入账
        RC-->>PAY: 直接返回(通知重放安全)
    else 首次付清
        RC->>WM: credit [uuid: recharge:{id}]
        RC->>RC: 翻转 Paid + paid_at
    end
```

### 5.6 佣金冻结生命周期（负数佣金问题的解法）

```mermaid
flowchart LR
    subgraph 订单完成[发佣金 credit frozen:true]
        A1[冻结 +n<br/>可用 0]
    end
    subgraph 售后窗口内[订单退款 debitFrozen]
        B1[冻结 -n<br/>可用 0]
    end
    subgraph 窗口期结束[解冻 unfreeze]
        C1[冻结 -n<br/>可用 +n 可提现]
    end
    订单完成 --> 售后窗口内
    订单完成 --> 窗口期结束
```

不变式：任意时点 冻结 ≥ 0 且 可用 ≥ 0 —— **佣金永远不可能变负**；窗口期内提现被拒（可用 0）由原子变动的下限校验天然保证，业务层无需判断。

## 6. 设计决策速查

| 问题 | 决策 | 理由 |
|---|---|---|
| 类型归谁 | 类型 = 模块 + code，由模块代码声明；后台完全只读，没有新建、编辑与删除 | 只有声明它的模块代码会消费这种钱包，凭空建出来的类型无人使用 |
| 模块之间是否互通 | 不互通，也不提供打通机制；各模块声明自己的类型 | 各模块的钱责任主体不同（发行方、结算方式），不该静默合并 |
| 站点之间是否互通 | 互通：类型和钱包都不按站点拆，同一租户内每个身份每种类型一个钱包 | 身份跨站点是同一个，钱包跟着身份走；按站点拆余额会让跨站下单需要划转。分站报表靠流水上的站点归属 |
| 门店独立钱包 | 靠 owner 模型：品牌共享钱包 owner=Member，门店独立钱包 owner=StoreMember，各是一个类型 | 钱包包不认识尚未存在的模块，不加门店字段；钱包包零改动，建模归 store 模块 |
| 租户归属 | 取执行上下文（站点模式 / 面板 tenancy），没有上下文时必须 `forTenant()` 显式指定 | 不读 owner 属性：User 这类全局身份在多租户下也要按租户分钱包；队列里丢了租户不能悄悄记到平台 |
| 可空租户的唯一键 | 钱包与率行的唯一键走 `dedupe_key`（`team ?? 0` 拼串哈希） | `team_id` 可空（NULL = 平台），可空列进唯一索引不去重 |
| 锚定率按租户隔离 | 每种类型每个租户一行，平台的行只管平台钱包，租户只用自己的行，互不回落；没有行就是不可用（`isUsable()` 要求行存在且启用）。率行由代码声明种入（首次落库种平台行；租户首次使用、或租户打开类型后台时种租户行），只能改不能删，详情页可启用 / 停用、改率、恢复模块默认值 | 与「`team_id` 为 NULL 是单租户数据」一致：平台给自己调价不会连带任何租户；租户行上的 `enabled` 就是租户级开关 |
| `anchor_rate` 的省略 | 只有 `base_currency` 的钱包可以不写（1:1）；其它钱包——积分、券、外币钱包——必须写，`registers()` 在声明时就校验，`anchor_rate` ≤ 0 同样报错 | 跨币种的锚定率是经济事实，默认出来就是错的；规则只认 `base_currency` 一个基准，不随声明里的 `anchor_currency` 变 |
| 类型关闭的语义 | 只拦新的消费、发放、充值；退款回退、解冻、已支付充值单入账放行 | 钱已经收了，关掉类型后售后退款和充值入账不能被卡死 |
| owner 列不用 morphs() | 显式列 + 普通索引 `(owner_type, owner_id)` | morphs 自带索引与唯一键最左前缀重复；显式收窄索引长度 |
| 流水类型扩展 | 内置枚举 + `registerTransactionTypes()` 注册表 + 容错 cast | 区分业务来源用 subject morph + options；需要独立筛选/统计口径才注册自定义类型 |
| 异常提示 | 用户可见异常（余额不足、类型关闭等）抛出点经 `__()` 翻译并含类型名，调用方 catch 后直接 `getMessage()` 给前端；系统/配置类错误保持英文 | 简单直接，同步请求流 locale 正确；日志可检索性由系统类错误英文兜底 |
| get_sn 掩码 | `get_sn($from->getKey(), 'T')`（发起人 id） | 把单号碰撞收敛到「同一用户同秒并发随机数重叠」；uuid 唯一键兜底不记错账 |
| 锚定默认币种 | `sn-wallet.base_currency`：类型声明没写 `currency_code` / `anchor_currency` 时的默认值，null = 默认币种（站点 currencies > 模块 options.currencies > sn-support.currencies）；已有的率行不跟着变 | 法币之间的汇率走 support，与这个币种无关 |
