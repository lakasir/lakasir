{{-- <x-ui.icon name="heroicon-o-archive-box" class="h-5 w-5" /> (any blade-icons name) --}}
@props(['name'])
{{ svg($name, $attributes->get('class', 'h-5 w-5'), $attributes->except('class')->getAttributes()) }}
