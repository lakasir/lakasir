<?php

namespace App\Livewire\App\StockOpnames;

use App\Constants\StockOpnameStatus;
use App\Features\StockOpname as StockOpnameFeature;
use App\Livewire\App\FormScreen;
use App\Livewire\App\Support\LocalDay;
use App\Models\Tenants\StockOpname;
use App\Services\Tenants\StockOpnameService;
use Illuminate\Database\Eloquent\Model;

/**
 * StockOpnameResource create / edit: PIC (the signed-in user, read only) and
 * date; the number comes from StockOpnameService. An approved opname is no
 * longer editable.
 *
 * @extends FormScreen<StockOpname>
 */
class Form extends FormScreen
{
    public const NUMBER_PREFIX = 'SO';

    protected string|array|null $permission = 'read stock opname';

    protected ?string $feature = StockOpnameFeature::class;

    public function mount(int|string|null $record = null): void
    {
        parent::mount($record);

        if ($this->isEditing() && $this->record->status === StockOpnameStatus::approved) {
            $this->flashToast(__('This stock opname has been approved'), 'danger');
            $this->redirect(route('app.stock-opnames.show', ['record' => $this->recordId]), navigate: true);
        }
    }

    public function title(): string
    {
        return '#'.($this->isEditing() ? $this->record->number : (new StockOpnameService)->generateNumber(self::NUMBER_PREFIX));
    }

    protected function model(): string
    {
        return StockOpname::class;
    }

    protected function rules(): array
    {
        return ['date' => ['required', 'date']];
    }

    protected function labels(): array
    {
        return ['date' => __('Date')];
    }

    protected function defaults(): array
    {
        return ['date' => LocalDay::today()];
    }

    protected function fillFrom(Model $record): array
    {
        return ['date' => substr((string) $record->date, 0, 10)];
    }

    public function pic(): string
    {
        return $this->isEditing() ? (string) $this->record->pic : (string) (auth()->user()->name ?: auth()->user()->email);
    }

    protected function persist(array $data, ?Model $record): Model
    {
        $service = new StockOpnameService;

        if ($record) {
            abort_if($record->status === StockOpnameStatus::approved, 403);

            return $service->update($record, $data);
        }

        return $service->create([
            ...$data,
            'pic' => $this->pic(),
            'number' => $service->generateNumber(self::NUMBER_PREFIX),
        ]);
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.stock-opnames.show', ['record' => $record->getKey()]);
    }

    public function render()
    {
        return view('livewire.app.stock-opnames.form')->title($this->title());
    }
}
