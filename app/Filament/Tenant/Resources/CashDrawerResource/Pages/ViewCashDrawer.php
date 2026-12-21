<?php

namespace App\Filament\Tenant\Resources\CashDrawerResource\Pages;

use App\Filament\Tenant\Resources\CashDrawerResource;
use App\Filament\Tenant\Resources\CashDrawerResource\RelationManagers\MovementsRelationManager;
use App\Filament\Tenant\Resources\CashDrawerResource\RelationManagers\SellingsRelationManager;
use Filament\Resources\Pages\ViewRecord;

class ViewCashDrawer extends ViewRecord
{
    protected static string $resource = CashDrawerResource::class;

    public function getRelationManagers(): array
    {
        return [
            MovementsRelationManager::make(),
            SellingsRelationManager::make(),
        ];
    }
}
