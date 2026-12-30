<?php

namespace App\Livewire\App\Products;

use App\Features\PrintProductLabel;
use App\Livewire\App\Screen;
use App\Models\Tenants\Product;
use App\Models\Tenants\Setting;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Picqer\Barcode\BarcodeGeneratorSVG;

/**
 * ProductResource PrintLabel page: pick a barcode and a quantity, lay the
 * labels out (per row, gaps) and print them from the browser.
 *
 * @property-read Product $product
 */
class PrintLabel extends Screen
{
    protected string|array|null $permission = [
        'read product',
        'can print label',
    ];

    protected ?string $feature = PrintProductLabel::class;

    public int $recordId;

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<int, array<string, string>> */
    #[Locked]
    public array $labels = [];

    public function mount(int $record): void
    {
        $this->recordId = $record;

        $this->data = [
            'barcode' => $this->product->primaryBarcode->first()?->code ?? $this->product->barcodes->first()?->code ?? '',
            'qty' => 1,
            'items_per_row' => 3,
            'vertical_gap' => 0,
            'horizontal_gap' => 0,
        ];
    }

    #[Computed]
    public function product(): Product
    {
        return Product::with([
            'barcodes' => fn ($query) => $query->where('is_active', true),
            'primaryBarcode',
        ])->findOrFail($this->recordId);
    }

    /**
     * @return array<string, string>
     */
    public function barcodeOptions(): array
    {
        return $this->product->barcodes->pluck('code', 'code')->all();
    }

    public function applySetting(): void
    {
        $options = $this->barcodeOptions();

        $data = $this->validate([
            'data.barcode' => [$options === [] ? 'nullable' : 'required', 'string', Rule::in(array_keys($options))],
            'data.qty' => ['required', 'integer', 'min:1', 'max:500'],
            'data.items_per_row' => ['required', 'integer', Rule::in([1, 2, 3, 4])],
            'data.vertical_gap' => ['required', 'integer', 'min:0', 'max:200'],
            'data.horizontal_gap' => ['required', 'integer', 'min:0', 'max:200'],
        ], [], [
            'data.barcode' => __('Barcode'),
            'data.qty' => __('Qty'),
            'data.items_per_row' => __('Items per row'),
            'data.vertical_gap' => __('Vertical gap'),
            'data.horizontal_gap' => __('Horizontal gap'),
        ])['data'];

        $product = $this->product;
        $code = filled($data['barcode'] ?? null) ? $data['barcode'] : (string) $product->sku;
        $generator = new BarcodeGeneratorSVG;
        $svg = $generator->getBarcode($code, $generator::TYPE_CODE_128, 1, 30);
        $label = [
            'barcode' => $code,
            'barcode_html' => $svg,
            'name' => $product->name,
            'sku' => (string) $product->sku,
            'unit' => (string) $product->unit,
            'price' => Number::currency((float) $product->selling_price, Setting::get('currency', 'IDR')),
        ];

        $this->labels = array_fill(0, (int) $data['qty'], $label);
    }

    public function render()
    {
        return view('livewire.app.products.print-label')->title(__('Print Label'));
    }
}
