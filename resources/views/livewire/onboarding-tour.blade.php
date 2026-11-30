<div>
    @if ($visible && $steps !== [])
        <div
            x-data="{
                steps: @js($steps),
                index: 0,
                rect: null,
                get step() { return this.steps[this.index]; },
                locate() {
                    const link = document.querySelector(`.fi-sidebar-nav a[href='${this.step.target}']`);
                    link?.scrollIntoView({ block: 'center' });
                    const box = link?.getBoundingClientRect();
                    this.rect = box ? { top: box.top, left: box.left, width: box.width, height: box.height } : null;
                },
                next() {
                    if (this.index === this.steps.length - 1) return $wire.finish();
                    this.index++;
                    this.$nextTick(() => this.locate());
                },
            }"
            x-init="$nextTick(() => requestAnimationFrame(() => locate()))"
            x-on:resize.window="locate()"
            class="pointer-events-none fixed inset-0 z-40"
        >
            <template x-if="rect">
                <div
                    class="pointer-events-none fixed rounded-lg ring-2 ring-primary-500"
                    x-bind:style="`top: ${rect.top - 4}px; left: ${rect.left - 4}px; width: ${rect.width + 8}px; height: ${rect.height + 8}px; box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.55)`"
                ></div>
            </template>

            <div
                class="pointer-events-auto fixed bottom-6 left-1/2 w-full max-w-sm -translate-x-1/2 rounded-xl bg-white p-5 shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
                role="dialog"
                aria-live="polite"
            >
                <p class="text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">
                    {{ __('Getting started') }}
                    <span x-text="`${index + 1} / ${steps.length}`"></span>
                </p>
                <p class="mt-2 text-sm font-semibold" x-text="step.label"></p>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400" x-text="step.description"></p>

                <div class="mt-4 flex items-center justify-end gap-2">
                    <x-filament::button color="gray" size="xs" x-on:click="$wire.finish()">
                        {{ __('Skip the tour') }}
                    </x-filament::button>
                    <x-filament::button size="xs" x-on:click="next()">
                        <span x-text="index === steps.length - 1 ? @js(__('Done')) : @js(__('Next'))"></span>
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif
</div>
