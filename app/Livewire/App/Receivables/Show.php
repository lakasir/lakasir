<?php

namespace App\Livewire\App\Receivables;

use App\Features\Receivable as ReceivableFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Screen;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Receivable;
use App\Models\Tenants\ReceivablePayment;
use App\Services\Tenants\ReceivablePaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;

/**
 * @property-read Receivable $receivable
 * @property-read array<int, string> $paymentMethods
 */
class Show extends Screen
{
    use ConfirmsDeletion;

    protected string|array|null $permission = 'read receivable';

    protected ?string $feature = ReceivableFeature::class;

    public int $recordId;

    public string $tab = 'items';

    public ?int $editingPaymentId = null;

    /** @var array<string, mixed> */
    public array $payment = [];

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->receivable;
    }

    #[Computed]
    public function receivable(): Receivable
    {
        return Receivable::query()
            ->with([
                'member',
                'selling',
                'receivableItems.product',
                'receivablePayments.user',
                'receivablePayments.paymentMethod',
            ])
            ->findOrFail($this->recordId);
    }

    public function canSeePayments(): bool
    {
        return $this->allows('read receivable payment');
    }

    public function canAddPayment(): bool
    {
        return ! $this->receivable->status && $this->allows('create receivable payment');
    }

    public function canEditPayment(ReceivablePayment $payment): bool
    {
        return Gate::allows('update', $payment);
    }

    public function canDeletePayment(ReceivablePayment $payment): bool
    {
        return Gate::allows('delete', $payment);
    }

    #[Computed]
    public function paymentMethods(): array
    {
        return PaymentMethod::query()->where('is_credit', false)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function openAddPayment(): void
    {
        abort_unless($this->canAddPayment(), 403);

        $this->editingPaymentId = null;
        $this->payment = [
            'payment_method_id' => null,
            'amount' => (float) $this->receivable->rest_receivable,
            'date' => now()->toDateString(),
        ];
        $this->resetValidation();
        $this->openSheet('payment');
    }

    public function openEditPayment(int $paymentId): void
    {
        $payment = $this->findPayment($paymentId);
        abort_unless($this->canSeePayments() && $this->canEditPayment($payment), 403);

        $this->editingPaymentId = $payment->getKey();
        $this->payment = [
            'payment_method_id' => $payment->payment_method_id,
            'amount' => (float) $payment->amount,
            'date' => $payment->date ? Carbon::parse($payment->date)->toDateString() : null,
        ];
        $this->resetValidation();
        $this->openSheet('payment');
    }

    public function savePayment(ReceivablePaymentService $service): void
    {
        $editing = $this->editingPaymentId ? $this->findPayment($this->editingPaymentId) : null;

        if ($editing) {
            abort_unless($this->canSeePayments() && $this->canEditPayment($editing), 403);
        } else {
            abort_unless($this->canAddPayment(), 403);
        }

        $max = (float) $this->receivable->rest_receivable + (float) ($editing?->amount ?? 0);

        $data = $this->validate([
            'payment.payment_method_id' => ['required', 'integer', 'in:'.implode(',', array_keys($this->paymentMethods))],
            'payment.amount' => ['required', 'numeric', 'gt:0', 'max:'.$max],
            'payment.date' => ['required', 'date'],
        ], [], [
            'payment.payment_method_id' => __('Payment method'),
            'payment.amount' => __('Amount'),
            'payment.date' => __('Date'),
        ])['payment'];

        if ($editing) {
            $service->update($editing, $data);
        } elseif (! $service->create($this->receivable, $data)) {
            $this->toastError(__('The payment could not be saved.'));

            return;
        }

        $this->editingPaymentId = null;
        $this->payment = [];
        $this->tab = 'payments';
        unset($this->receivable);
        $this->closeSheet();
        $this->toast($editing ? __('Saved') : __('Payment added'));
    }

    protected function findPayment(int $paymentId): ReceivablePayment
    {
        return ReceivablePayment::query()->where('receivable_id', $this->recordId)->findOrFail($paymentId);
    }

    protected function deletableQuery(): Builder
    {
        return ReceivablePayment::query()->where('receivable_id', $this->recordId);
    }

    protected function canDelete(Model $record): bool
    {
        return $this->canSeePayments() && $this->canDeletePayment($record);
    }

    protected function performDelete(Model $record): void
    {
        (new ReceivablePaymentService)->destroy($record);
    }

    protected function afterDelete(Model $record): void
    {
        unset($this->receivable);
    }

    public function render()
    {
        return view('livewire.app.receivables.show')->title('#'.($this->receivable->selling?->code ?? $this->recordId));
    }
}
