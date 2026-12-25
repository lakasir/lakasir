<?php

namespace App\Livewire\App\Products;

use App\Filament\Imports\ProductImporter;
use App\Livewire\App\Screen;
use App\Models\Company;
use Filament\Actions\ImportAction;
use Filament\Actions\Imports\ImportColumn;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use League\Csv\Reader as CsvReader;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ListProducts' "Import product" action: upload a CSV, map its columns to
 * ProductImporter's columns (guessed from the headers), then run the same
 * Filament import (queued batch, completion notification in the panel).
 */
class Import extends Screen
{
    use WithFileUploads;

    protected string|array|null $permission = [
        'read product',
        'import product',
    ];

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    /** @var array<string, string|null> */
    public array $columnMap = [];

    /** @var array<int, string> */
    public array $csvColumns = [];

    public function updatedFile(): void
    {
        $this->resetValidation();

        if ($this->file === null) {
            $this->csvColumns = [];
            $this->columnMap = [];

            return;
        }

        $this->validateFile();

        $reader = $this->reader();
        $this->csvColumns = array_values(array_filter($reader->getHeader(), fn ($column) => filled($column)));

        $lowercase = array_combine(array_map(Str::lower(...), $this->csvColumns), $this->csvColumns);

        $this->columnMap = collect($this->columns())
            ->mapWithKeys(fn (ImportColumn $column) => [
                $column->getName() => $lowercase[Arr::first(array_intersect(array_keys($lowercase), $column->getGuesses()))] ?? null,
            ])
            ->all();
    }

    public function import(): void
    {
        $this->validateFile();

        $rules = [];
        $labels = [];

        foreach ($this->columns() as $column) {
            $rules['columnMap.'.$column->getName()] = [
                $column->isMappingRequired() ? 'required' : 'nullable',
                'string',
                'in:'.implode(',', $this->csvColumns),
            ];
            $labels['columnMap.'.$column->getName()] = $column->getLabel();
        }

        $this->validate($rules, [], $labels);

        $this->action()->call([
            'data' => [
                'file' => $this->file,
                'columnMap' => array_map(fn ($value) => filled($value) ? $value : null, $this->columnMap),
            ],
        ]);

        $this->flashToast(__('The import has started. You will be notified in the admin panel when it is done.'));
        $this->redirect(route('app.products.index'), navigate: true);
    }

    public function downloadExample(): StreamedResponse
    {
        $columns = $this->columns();
        $header = array_map(fn (ImportColumn $column) => $column->getExampleHeader(), $columns);
        $example = array_map(fn (ImportColumn $column) => (string) $column->getExample(), $columns);

        return response()->streamDownload(function () use ($header, $example) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            fputcsv($out, $example);
            fclose($out);
        }, 'product-importer-example.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array<int, ImportColumn>
     */
    public function columns(): array
    {
        return ProductImporter::getColumns();
    }

    protected function action(): ImportAction
    {
        return ImportAction::make('importProducts')
            ->importer(ProductImporter::class)
            ->options(['company_id' => Company::currentId()]);
    }

    private function validateFile(): void
    {
        $this->validate(
            ['file' => ['required', 'file', 'mimes:csv,txt', 'max:10240']],
            [],
            ['file' => __('File')],
        );
    }

    private function reader(): CsvReader
    {
        $action = $this->action();
        $reader = CsvReader::createFromStream($action->getUploadedFileStream($this->file));

        if (filled($delimiter = $action->getCsvDelimiter($reader))) {
            $reader->setDelimiter($delimiter);
        }

        $reader->setHeaderOffset(0);

        return $reader;
    }

    public function render()
    {
        return view('livewire.app.products.import')->title(__('Import product'));
    }
}
