<?php

// translations for Wsmallnews/Wallet
return [

    'global_default' => [
        'navigation_group' => '钱包',
    ],

    'transaction_types' => [
        'recharge' => '充值',
        'consume' => '消费',
        'refund' => '退款回款',
        'adjust' => '管理员调整',
        'freeze' => '冻结',
        'unfreeze' => '解冻',
        'freeze_consume' => '冻结扣减',
        'frozen_credit' => '冻结入账',
        'transfer_in' => '转入',
        'transfer_out' => '转出',
    ],

    'recharge_status' => [
        'unpaid' => '待支付',
        'paid' => '已支付',
        'closed' => '已关闭',
        'refunded' => '已退款',
    ],

    'errors' => [
        'insufficient_available' => ':type可用余额不足',
        'insufficient_frozen' => ':type冻结金额不足',
        'type_disabled' => ':type当前不可用',
    ],

    'transactions' => [
        'consume_description' => '支付扣款 :pay_sn',
        'refund_description' => '退款回款 :refund_sn',
    ],

    'wallets' => [
        'wallet_resource' => [
            'model_label' => '钱包',
            'plural_model_label' => '钱包',
            'navigation_label' => '钱包',
        ],
        'wallet_table' => [
            'owner' => '所有者',
            'wallet_type' => '钱包类型',
            'balance' => '可用余额',
            'frozen' => '冻结金额',
            'team' => '团队',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
            'search_placeholder' => '搜索钱包...',
        ],
        'transactions_relation' => [
            'title' => '钱包流水',
            'uuid' => '幂等键',
            'type' => '类型',
            'amount' => '变动量',
            'balance_change' => '余额变动',
            'frozen_change' => '冻结变动',
            'balance_after' => '变动后余额',
            'frozen_after' => '变动后冻结',
            'description' => '描述',
            'scope' => '站点',
            'created_at' => '时间',
        ],
        'actions' => [
            'credit' => '增加余额',
            'debit' => '扣除余额',
            'freeze' => '冻结',
            'unfreeze' => '解冻',
            'amount' => '金额',
            'description' => '备注',
            'description_placeholder' => '请填写调整原因',
            'credit_success' => '余额已增加。',
            'debit_success' => '余额已扣除。',
            'freeze_success' => '金额已冻结。',
            'unfreeze_success' => '金额已解冻。',
        ],
    ],

    'wallet_types' => [
        'wallet_type_resource' => [
            'model_label' => '钱包类型',
            'plural_model_label' => '钱包类型',
            'navigation_label' => '钱包类型',
        ],
        'wallet_type_table' => [
            'module' => '所属模块',
            'code' => '类型标识',
            'name' => '名称',
            'currency_code' => '币种代码',
            'decimals' => '小数位',
            'anchor_rate' => '锚定率',
            'anchor_currency' => '锚定币种',
            'rate_state' => '锚定率来源',
            'global_enabled' => '全局开关',
            'scope_enabled' => '是否启用',
            'usable' => '可用',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
            'search_placeholder' => '搜索钱包类型...',
        ],
        'rate_actions' => [
            'scope_section' => '锚定率',
            'scope_description' => '这里管理的是当前范围唯一的一行锚定率：租户面板里是本租户的，非租户面板里是平台的。率行只能修改，不能删除。',
            'edit' => '编辑锚定率',
            'edit_rate_helper' => '1 锚定币种主单位 = ? 钱包主单位，如 100 积分 / 1 CNY 记 100',
            'edit_currency_helper' => 'ISO 4217',
            'restore' => '恢复模块默认值',
            'restore_modal' => '锚定率将恢复为模块注册时的值，启用状态保持不变。之后模块再修改默认值，这里不会自动跟着变。',
            'enable' => '启用',
            'disable' => '停用',
            'disable_modal' => '停用后只拦新的消费、发放和充值，退款回退、解冻不受影响。',
            'saved' => '锚定率已更新。',
            'restored' => '锚定率已恢复为模块默认值。',
            'enabled' => '钱包类型已启用。',
            'disabled' => '钱包类型已停用。',
            'is_declared' => '与模块默认值一致',
            'is_customized' => '已自定义',
            'not_declared' => '模块未声明锚定率',
        ],
    ],

    'recharges' => [
        'credit_description' => '钱包充值入账',
        'refund_description' => '充值退款扣回 :refund_sn',
        'payable_title' => '钱包充值',
        'recharge_resource' => [
            'model_label' => '充值单',
            'plural_model_label' => '充值单',
            'navigation_label' => '充值单',
        ],
        'recharge_table' => [
            'owner' => '受益人',
            'wallet_type' => '钱包类型',
            'wallet_amount' => '到账金额',
            'pay_fee' => '应付金额',
            'status' => '状态',
            'scope' => '站点',
            'paid_at' => '支付时间',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
            'search_placeholder' => '搜索充值单...',
        ],
    ],

];
