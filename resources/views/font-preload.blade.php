@php
  $manifestPath = public_path('build/manifest.json');
  $preload = is_file($manifestPath) ? cache()->rememberForever('font-preload:'.filemtime($manifestPath), function () use ($manifestPath) {
      $manifest = json_decode((string) file_get_contents($manifestPath), true) ?: [];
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
  }) : [];
@endphp
@foreach ($preload as $file)
<link rel="preload" as="font" type="font/woff2" href="{{ asset('build/'.$file) }}" crossorigin>
@endforeach
