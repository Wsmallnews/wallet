<?php

namespace Wsmallnews\Wallet\Filament\Resources\Recharges\Pages;

use Filament\Resources\Pages\ListRecords;
use Wsmallnews\Wallet\Filament\Resources\Recharges\RechargeResource;

/** Unreviewed recharge code; see the Recharge model. */
class ListRecharges extends ListRecords
{
    protected static string $resource = RechargeResource::class;
}
