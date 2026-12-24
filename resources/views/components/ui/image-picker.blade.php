{{--
  Livewire upload with preview. The component uses WithFileUploads.
  Single:   <x-ui.image-picker wire:model="photo" :label="__('Photo')" :current="$product->hero_image" />
  Multiple: <x-ui.image-picker multiple wire:model="photos" :label="__('Photos')" :current="$this->savedImages()" remove="removeImage" />
  current: single → URL of the saved image (shown until a new file is picked);
           multiple → list of saved images, each a URL or ['id' => ..., 'url' => ...] (id defaults to the URL).
  remove (multiple): Livewire method called with a saved image's id; without it saved images have no remove button.
  multiple: wire:model names an array property; every pick is appended, each new file has a remove button
  (removes it from the array). max (multiple): hide the add tile at that many images. accept: default image/*.
  file: the uploaded file(s) (default: read from the component property named by wire:model).
  Shows upload progress; validation errors on the wire:model key (and "key.*" when multiple).
--}}
@props([
    'label' => null,
    'hint' => null,
    'error' => null,
    'current' => null,
    'accept' => 'image/*',
    'file' => null,
    'multiple' => false,
    'remove' => null,
    'max' => null,
])
@php
  $model = $attributes->wire('model')->value();
  $file ??= data_get($this, $model);
  $id = 'img-' . str_replace('.', '-', (string) $model);
  $temporaryUrl = function ($upload) {
      if (!$upload instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
          return null;
      }
      try {
          return $upload->isPreviewable() ? $upload->temporaryUrl() : null;
      } catch (\Throwable) {
          return null;
      }
  };
@endphp
@if ($multiple)
  @php
    $saved = collect(is_iterable($current) ? $current : array_filter([$current]))
        ->map(fn ($image) => is_array($image) ? ['id' => $image['id'] ?? $image['url'], 'url' => $image['url']] : ['id' => $image, 'url' => $image])
        ->values();
    $picked = collect(is_iterable($file) ? $file : [])
        ->filter(fn ($upload) => $upload instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
        ->map(fn ($upload) => ['name' => $upload->getFilename(), 'url' => $temporaryUrl($upload)])
        ->values();
    $full = $max !== null && $saved->count() + $picked->count() >= (int) $max;
    $tile = 'relative aspect-square overflow-hidden border border-pos-border bg-pos-fill';
  @endphp
  <x-ui.field :label="$label" :for="$id" :error="$error ?? $model" :hint="$hint">
    <div x-data="{
        uploading: false,
        progress: 0,
        pick(event) {
            const files = event.target.files;
            if (!files || files.length === 0) return;
            this.uploading = true;
            this.progress = 0;
            const done = () => { this.uploading = false; event.target.value = ''; };
            this.$wire.uploadMultiple(@js($model), files, done, done, (e) => this.progress = e.detail.progress, done, true);
        },
    }" class="space-y-2">
      <div class="grid grid-cols-3 gap-2 pos:grid-cols-5" data-test="image-grid-{{ $model }}">
        @foreach ($saved as $image)
          <div wire:key="{{ $id }}-saved-{{ md5((string) $image['id']) }}" class="{{ $tile }}">
            <img src="{{ $image['url'] }}" alt="" class="absolute inset-0 h-full w-full object-cover">
            @if ($remove)
              <button type="button" wire:click="{{ $remove }}(@js($image['id']))"
                class="absolute right-0 top-0 flex h-8 w-8 items-center justify-center bg-black/60 text-white hover:bg-pos-danger"
                aria-label="{{ __('Remove photo') }}" data-test="image-remove-saved-{{ $loop->index }}">
                <x-ui.icon name="heroicon-m-x-mark" class="h-4 w-4" />
              </button>
            @endif
          </div>
        @endforeach
        @foreach ($picked as $upload)
          <div wire:key="{{ $id }}-new-{{ $upload['name'] }}" class="{{ $tile }}">
            @if ($upload['url'])
              <img src="{{ $upload['url'] }}" alt="" class="absolute inset-0 h-full w-full object-cover">
            @else
              <x-ui.icon name="heroicon-o-photo" class="absolute inset-0 m-auto h-8 w-8 text-pos-muted" />
            @endif
            <span class="absolute bottom-0 left-0 bg-pos-primary px-1.5 py-0.5 text-[10px] font-semibold uppercase text-white">{{ __('New') }}</span>
            <button type="button" x-on:click="$wire.removeUpload(@js($model), @js($upload['name']))"
              class="absolute right-0 top-0 flex h-8 w-8 items-center justify-center bg-black/60 text-white hover:bg-pos-danger"
              aria-label="{{ __('Remove photo') }}" data-test="image-remove-new-{{ $loop->index }}">
              <x-ui.icon name="heroicon-m-x-mark" class="h-4 w-4" />
            </button>
          </div>
        @endforeach
        @unless ($full)
          <label for="{{ $id }}"
            class="relative flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 border border-dashed border-pos-input-border bg-pos-fill text-pos-muted hover:text-pos-primary">
            <x-ui.icon name="heroicon-o-plus" class="h-7 w-7" />
            <span class="text-xs font-semibold">{{ __('Add photos') }}</span>
            <span x-cloak x-show="uploading" class="absolute inset-x-0 bottom-0 h-1 bg-pos-border">
              <span class="block h-full bg-pos-primary" :style="'width:' + progress + '%'"></span>
            </span>
          </label>
        @endunless
      </div>
      <input type="file" id="{{ $id }}" accept="{{ $accept }}" multiple class="sr-only" x-on:change="pick($event)"
        {{ $attributes->whereDoesntStartWith('wire:model') }} />
      <p x-cloak x-show="uploading" class="text-xs text-pos-muted">{{ __('Uploading…') }} <span x-text="progress + '%'"></span></p>
      @foreach ($errors->get($model . '.*') as $messages)
        <p class="text-xs text-pos-danger" data-test="error-{{ $model }}.*">{{ $messages[0] }}</p>
      @endforeach
    </div>
  </x-ui.field>
@else
  @php
    $preview = $temporaryUrl($file) ?? $current;
  @endphp
  <x-ui.field :label="$label" :for="$id" :error="$error ?? $model" :hint="$hint">
    <div x-data="{ uploading: false, progress: 0 }" x-on:livewire-upload-start="uploading = true; progress = 0"
      x-on:livewire-upload-finish="uploading = false" x-on:livewire-upload-error="uploading = false"
      x-on:livewire-upload-progress="progress = $event.detail.progress" class="flex items-center gap-4">
      <label for="{{ $id }}"
        class="relative flex h-24 w-24 shrink-0 cursor-pointer items-center justify-center overflow-hidden border border-dashed border-pos-input-border bg-pos-fill text-pos-muted">
        @if ($preview)
          <img src="{{ $preview }}" alt="" class="absolute inset-0 h-full w-full object-cover">
        @else
          <x-ui.icon name="heroicon-o-photo" class="h-8 w-8" />
        @endif
        <span x-cloak x-show="uploading" class="absolute inset-x-0 bottom-0 h-1 bg-pos-border">
          <span class="block h-full bg-pos-primary" :style="'width:' + progress + '%'"></span>
        </span>
      </label>
      <div class="min-w-0 flex-1 space-y-2">
        <label for="{{ $id }}"
          class="inline-flex h-9 cursor-pointer items-center gap-2 border border-pos-primary px-3 text-sm font-semibold text-pos-primary">
          <x-ui.icon name="heroicon-m-arrow-up-tray" class="h-4 w-4" />
          {{ $preview ? __('Change photo') : __('Choose photo') }}
        </label>
        <input type="file" id="{{ $id }}" accept="{{ $accept }}" class="sr-only" {{ $attributes }} />
        <p x-cloak x-show="uploading" class="text-xs text-pos-muted">{{ __('Uploading…') }} <span x-text="progress + '%'"></span></p>
      </div>
    </div>
  </x-ui.field>
@endif
