@php
  $preload = cache()->rememberForever('font-preload:'.\Illuminate\Support\Facades\File::lastModified(public_path('build/manifest.json')), function () {
      $manifest = json_decode((string) \Illuminate\Support\Facades\File::get(public_path('build/manifest.json')), true) ?: [];
      $files = [];
      foreach ([400, 600, 700] as $weight) {
          foreach ($manifest as $entry) {
              $file = $entry['file'] ?? '';
              if (str_contains($file, 'figtree-latin-'.$weight.'-normal') && str_ends_with($file, '.woff2')) {
                  $files[] = $file;
                  break;
              }
          }
      }
      return $files;
  });
@endphp
@foreach ($preload as $file)
<link rel="preload" as="font" type="font/woff2" href="{{ asset('build/'.$file) }}" crossorigin>
@endforeach
