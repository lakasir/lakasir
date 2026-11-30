<div>
    @if ($steps !== [])
        <x-filament::section
            icon="heroicon-o-rocket-launch"
            :heading="__('Getting started')"
            :description="__('A few steps before your first sale.')"
            collapsible
        >
            <ul class="space-y-3">
                @foreach ($steps as $step)
                    <li class="flex items-start gap-3">
                        <x-filament::icon
                            :icon="$step['done'] ? 'heroicon-m-check-circle' : 'heroicon-m-ellipsis-horizontal-circle'"
                            @class([
                                'mt-0.5 h-5 w-5 shrink-0',
                                'text-success-500' => $step['done'],
                                'text-gray-400 dark:text-gray-500' => ! $step['done'],
                            ])
                        />

                        <div class="grid gap-y-0.5">
                            @if ($step['done'])
                                <span class="text-sm font-medium text-gray-500 line-through dark:text-gray-400">
                                    {{ $step['label'] }}
                                </span>
                            @else
                                <a
                                    href="{{ $step['url'] }}"
                                    class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400"
                                >
                                    {{ $step['label'] }}
                                </a>
                                <span class="text-sm text-gray-500 dark:text-gray-400">{{ $step['description'] }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <x-filament::button
                class="mt-4"
                color="gray"
                icon="heroicon-m-x-mark"
                size="xs"
                wire:click="dismiss"
            >
                {{ __('Dismiss') }}
            </x-filament::button>
        </x-filament::section>
    @endif
</div>
