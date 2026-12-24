{{-- <x-ui.spinner class="h-4 w-4" /> --}}
<svg {{ $attributes->class(['animate-spin', 'h-4 w-4' => !$attributes->has('class')]) }} viewBox="0 0 24 24" fill="none"
  aria-hidden="true">
  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
</svg>
