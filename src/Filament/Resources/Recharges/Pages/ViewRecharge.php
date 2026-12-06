<?php

namespace Wsmallnews\Wallet\Filament\Resources\Recharges\Pages;

use Filament\Resources\Pages\ViewRecord;
use Wsmallnews\Wallet\Filament\Resources\Recharges\RechargeResource;

/** Unreviewed recharge code; see the Recharge model. */
class ViewRecharge extends ViewRecord
{
    protected static string $resource = RechargeResource::class;
}
