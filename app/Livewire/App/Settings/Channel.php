<?php

namespace App\Livewire\App\Settings;

use App\Enums\SalesChannel;
use App\Livewire\App\Screen;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Setting;
use App\Services\Tenants\ChannelFeeSettings;

/**
 * Port of the Filament ChannelSetting page: the platform cut per delivery
 * channel, written to Setting and read at the till by ChannelFeeSettings.
 */
class Channel extends Screen
{
    protected string|array|null $permission = 'access channel setting';

    public $ppn = 0;

    /** @var array<string, array{percent: mixed, fixed: mixed}> */
    public array $channels = [];

    public function mount(ChannelFeeSettings $settings): void
    {
        $this->ppn = $settings->ppn();
        $this->channels = collect($this->deliveryChannels())
            ->mapWithKeys(fn (SalesChannel $case) => [$case->value => [
                'percent' => $settings->percent($case),
                'fixed' => $settings->fixed($case),
            ]])
            ->all();
    }

    /**
     * @return array<int, SalesChannel>
     */
    public function deliveryChannels(): array
    {
        return array_values(array_filter(SalesChannel::cases(), fn (SalesChannel $case): bool => $case->isDelivery()));
    }

    public function save(ChannelFeeSettings $settings): void
    {
        $rules = ['ppn' => ['nullable', 'numeric', 'min:0', 'max:100']];
        $attributes = ['ppn' => __('VAT on platform commission (%)')];

        foreach ($this->deliveryChannels() as $case) {
            $rules['channels.'.$case->value.'.percent'] = [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ];
            $rules['channels.'.$case->value.'.fixed'] = [
                'nullable',
                'numeric',
                'min:0',
            ];
            $attributes['channels.'.$case->value.'.percent'] = $case->label().' '.__('Commission (%)');
            $attributes['channels.'.$case->value.'.fixed'] = $case->label().' '.__('Fixed fee per order');
        }

        $this->validate($rules, [], $attributes);

        foreach ($this->deliveryChannels() as $case) {
            $percent = (float) ($this->channels[$case->value]['percent'] ?? 0);
            $fixed = (float) ($this->channels[$case->value]['fixed'] ?? 0);

            Setting::set(ChannelFeeSettings::percentKey($case), $percent);
            Setting::set(ChannelFeeSettings::fixedKey($case), $fixed);

            if ($percent > 0 || $fixed > 0) {
                PaymentMethod::forChannel($case);
            }
        }

        Setting::set(ChannelFeeSettings::PPN_KEY, (float) ($this->ppn ?? 0));

        $this->mount($settings);
        $this->toast(__('Success'));
    }

    public function render()
    {
        return view('livewire.app.settings.channel')->title(__('Channel Setting'));
    }
}
