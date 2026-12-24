{{--
  Livewire upload for documents (CSV, XLSX, PDF, ...). The component uses WithFileUploads.
  <x-ui.file-input wire:model="file" :label="__('CSV file')" accept=".csv,text/csv" required />
  Props: label, hint, error (defaults to the wire:model key), required, accept, placeholder,
  file (default: read from the component property named by wire:model).
  Shows the chosen file name and size, upload progress and a clear button (sets the property to null).
--}}
@props([
    'label' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'accept' => null,
    'placeholder' => null,
    'file' => null,
])
@php
  $model = $attributes->wire('model')->value();
  $file ??= $model ? data_get($this, $model) : null;
  $errorKey = $error ?? $model;
  $id = $attributes->get('id') ?? 'file-' . str_replace('.', '-', (string) $model);
  $invalid = $errorKey && $errors->has($errorKey);
  $fileName = null;
  $fileSize = null;
  if ($file instanceof \Illuminate\Http\UploadedFile) {
      try {
          $fileName = $file->getClientOriginalName();
          $fileSize = \Illuminate\Support\Number::fileSize($file->getSize(), 1);
      } catch (\Throwable) {
          $fileSize = null;
      }
  }
@endphp
<x-ui.field :label="$label" :for="$id" :error="$errorKey" :hint="$hint" :required="$required">
  <div x-data="{ uploading: false, progress: 0 }" x-on:livewire-upload-start="uploading = true; progress = 0"
    x-on:livewire-upload-finish="uploading = false" x-on:livewire-upload-error="uploading = false"
    x-on:livewire-upload-cancel="uploading = false" x-on:livewire-upload-progress="progress = $event.detail.progress">
    <div @class([
        'relative flex min-h-14 items-stretch border border-dashed bg-pos-fill',
        'border-pos-danger' => $invalid,
        'border-pos-input-border' => !$invalid,
    ])>
      <label for="{{ $id }}" class="flex min-w-0 flex-1 cursor-pointer items-center gap-3 px-3 py-2">
        <x-ui.icon :name="$fileName ? 'heroicon-o-document-text' : 'heroicon-o-document-arrow-up'"
          :class="$fileName ? 'h-6 w-6 shrink-0 text-pos-primary' : 'h-6 w-6 shrink-0 text-pos-muted'" />
        <span class="min-w-0 flex-1">
          <span @class([
              'block truncate text-sm',
              'font-semibold text-pos-text' => $fileName,
              'text-pos-muted' => !$fileName,
          ]) data-test="file-name-{{ $model }}">{{ $fileName ?? ($placeholder ?? __('Choose a file')) }}</span>
          @if ($fileSize)
            <span class="block text-xs text-pos-muted" x-show="!uploading">{{ $fileSize }}</span>
          @endif
          <span x-cloak x-show="uploading" class="block text-xs text-pos-muted">{{ __('Uploading…') }} <span
              x-text="progress + '%'"></span></span>
        </span>
        <x-ui.spinner x-cloak x-show="uploading" class="h-4 w-4 shrink-0" />
      </label>
      @if ($fileName && $model)
        <button type="button" x-show="!uploading" class="flex w-11 shrink-0 items-center justify-center text-pos-muted hover:text-pos-danger"
          aria-label="{{ __('Remove file') }}" title="{{ __('Remove file') }}"
          x-on:click="$refs.input.value = ''; $wire.set(@js($model), null)" data-test="file-clear-{{ $model }}">
          <x-ui.icon name="heroicon-m-x-mark" class="h-5 w-5" />
        </button>
      @endif
      <span x-cloak x-show="uploading" class="absolute inset-x-0 bottom-0 h-1 bg-pos-border">
        <span class="block h-full bg-pos-primary" :style="'width:' + progress + '%'"></span>
      </span>
    </div>
    <input type="file" id="{{ $id }}" x-ref="input" @if ($accept) accept="{{ $accept }}" @endif class="sr-only"
      {{ $attributes->except('id') }} />
  </div>
</x-ui.field>
