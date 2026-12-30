<?php

namespace App\Filament\Tenant\Resources\StockOpnameResource\Pages;

use App\Constants\StockOpnameStatus;
use App\Filament\Tenant\Resources\StockOpnameResource;
use App\Filament\Tenant\Resources\Traits\HasItemData;
use App\Filament\Tenant\Resources\Traits\RedirectToIndex;
use App\Models\Tenants\StockOpname;
use App\Services\Tenants\StockOpnameService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class EditStockOpname extends EditRecord
{
    use HasItemData;
    use RedirectToIndex;

    protected static string $resource = StockOpnameResource::class;

    private StockOpnameService $stockOpnameService;

    public function __construct()
    {
        $this->stockOpnameService = new StockOpnameService;
    }

    protected function loads(): array
    {
        return ['stockOpnameItems'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->visible(fn (StockOpname $record): bool => $record->status !== StockOpnameStatus::approved),
        ];
    }

    protected function authorizeAccess(): void
    {
        Gate::authorize('updateDetails', $this->getRecord());
    }

    public function getTitle(): string|Htmlable
    {
        return '#'.$this->getRecord()->number;
    }

    protected function handleRecordUpdate(StockOpname|Model $record, array $data): Model
    {
        return $this->stockOpnameService->update($record, $data);
    }
}
