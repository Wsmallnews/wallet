<?php

// translations for Wsmallnews/Wallet
return [

    'global_default' => [
        'navigation_group' => 'Wallet',
    ],

    'transaction_types' => [
        'recharge' => 'Recharge',
        'consume' => 'Consume',
        'refund' => 'Refund',
        'adjust' => 'Adjust',
        'freeze' => 'Freeze',
        'unfreeze' => 'Unfreeze',
        'freeze_consume' => 'Frozen Consume',
        'frozen_credit' => 'Frozen Credit',
        'transfer_in' => 'Transfer In',
        'transfer_out' => 'Transfer Out',
    ],

    'recharge_status' => [
        'unpaid' => 'Unpaid',
        'paid' => 'Paid',
        'closed' => 'Closed',
        'refunded' => 'Refunded',
    ],

    'errors' => [
        'insufficient_available' => 'Insufficient :type balance',
        'insufficient_frozen' => 'Insufficient :type frozen balance',
        'type_disabled' => ':type is currently unavailable',
    ],

    'transactions' => [
        'consume_description' => 'Payment deduction :pay_sn',
        'refund_description' => 'Refund credit :refund_sn',
    ],

    'wallets' => [
        'wallet_resource' => [
            'model_label' => 'Wallet',
            'plural_model_label' => 'Wallets',
            'navigation_label' => 'Wallets',
        ],
        'wallet_table' => [
            'owner' => 'Owner',
            'wallet_type' => 'Wallet Type',
            'balance' => 'Available Balance',
            'frozen' => 'Frozen',
            'team' => 'Team',
            'created_at' => 'Created At',
            'updated_at' => 'Updated At',
            'search_placeholder' => 'Search wallets...',
        ],
        'transactions_relation' => [
            'title' => 'Transactions',
            'uuid' => 'UUID',
            'type' => 'Type',
            'amount' => 'Amount',
            'balance_change' => 'Balance Change',
            'frozen_change' => 'Frozen Change',
            'balance_after' => 'Balance After',
            'frozen_after' => 'Frozen After',
            'description' => 'Description',
            'scope' => 'Site',
            'created_at' => 'Created At',
        ],
        'actions' => [
            'credit' => 'Credit',
            'debit' => 'Debit',
            'freeze' => 'Freeze',
            'unfreeze' => 'Unfreeze',
            'amount' => 'Amount',
            'description' => 'Description',
            'description_placeholder' => 'Reason for this adjustment',
            'credit_success' => 'Wallet credited.',
            'debit_success' => 'Wallet debited.',
            'freeze_success' => 'Amount frozen.',
            'unfreeze_success' => 'Amount unfrozen.',
        ],
    ],

    'wallet_types' => [
        'wallet_type_resource' => [
            'model_label' => 'Wallet Type',
            'plural_model_label' => 'Wallet Types',
            'navigation_label' => 'Wallet Types',
        ],
        'wallet_type_table' => [
            'module' => 'Module',
            'code' => 'Code',
            'name' => 'Name',
            'currency_code' => 'Currency Code',
            'decimals' => 'Decimals',
            'anchor_rate' => 'Anchor Rate',
            'anchor_currency' => 'Anchor Currency',
            'rate_state' => 'Rate Source',
            'global_enabled' => 'Global Switch',
            'scope_enabled' => 'Enabled',
            'usable' => 'Usable',
            'created_at' => 'Created At',
            'updated_at' => 'Updated At',
            'search_placeholder' => 'Search wallet types...',
        ],
        'rate_actions' => [
            'scope_section' => 'Anchor Rate',
            'scope_description' => 'This manages the single rate row of the current scope: the tenant\'s own in a tenant panel, the platform\'s otherwise. A rate row is edited, never deleted.',
            'edit' => 'Edit Anchor Rate',
            'edit_rate_helper' => '1 anchor major unit = ? wallet major units, e.g. 100 points / 1 CNY is entered as 100',
            'edit_currency_helper' => 'ISO 4217',
            'restore' => 'Restore Module Default',
            'restore_modal' => 'The anchor rate goes back to the value the module registered with; the switch state stays as it is. Later changes to the module default never reach this row automatically.',
            'enable' => 'Enable',
            'disable' => 'Disable',
            'disable_modal' => 'Disabling only blocks new spending, earning and recharges; refunds and unfreezing still go through.',
            'saved' => 'Anchor rate updated.',
            'restored' => 'Anchor rate restored to the module default.',
            'enabled' => 'Wallet type enabled.',
            'disabled' => 'Wallet type disabled.',
            'is_declared' => 'Same as module default',
            'is_customized' => 'Customized',
            'not_declared' => 'Module declared no rate',
        ],
    ],

    'recharges' => [
        'credit_description' => 'Wallet recharge',
        'refund_description' => 'Recharge refund :refund_sn',
        'payable_title' => 'Wallet recharge',
        'recharge_resource' => [
            'model_label' => 'Recharge',
            'plural_model_label' => 'Recharges',
            'navigation_label' => 'Recharges',
        ],
        'recharge_table' => [
            'owner' => 'Owner',
            'wallet_type' => 'Wallet Type',
            'wallet_amount' => 'Wallet Amount',
            'pay_fee' => 'Pay Fee',
            'status' => 'Status',
            'scope' => 'Site',
            'paid_at' => 'Paid At',
            'created_at' => 'Created At',
            'updated_at' => 'Updated At',
            'search_placeholder' => 'Search recharges...',
        ],
    ],

];
