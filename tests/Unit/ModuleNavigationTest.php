<?php

use Filament\Facades\Filament;
use Lakasir\LakasirModule\Navigation\ModuleNavigation;

/**
 * Filament only renders `wire:navigate` when the href starts with
 * `request()->root()`, so a module that links to a bare path silently turns SPA
 * mode off and every module page costs a full browser reload.
 */
test('module navigation links are absolute so the panel stays in spa mode', function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    $urls = collect(ModuleNavigation::groups())
        ->flatMap(fn ($group) => $group->getItems())
        ->map(fn ($item) => $item->getUrl())
        ->push(ModuleNavigation::managerItem()->getUrl());

    expect($urls)->not->toBeEmpty();

    foreach ($urls as $url) {
        expect($url)->toStartWith(request()->root());
    }
})->skip(fn () => ModuleNavigation::groups() === [], 'No module exposes Filament resources.');
