<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use MoonShine\Laravel\Http\Middleware\Authenticate;
use SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\PrintFilesController;

// Vorschau und Druckdaten von Gestaltungen, nur mit MoonShine-Sitzung.
Route::middleware(['web', Authenticate::class])
    ->prefix(trim((string) config('moonshine.prefix', 'admin'), '/').'/designer/gestaltungen')
    ->name('moonshine-product-designer.')
    ->group(static function (): void {
        Route::get('{design:id}/vorschau/{side}', [PrintFilesController::class, 'preview'])->whereNumber('design')->whereIn('side', ['front', 'back'])->name('preview');
        Route::get('{design:id}/druck/{side}', [PrintFilesController::class, 'side'])->whereNumber('design')->whereIn('side', ['front', 'back'])->name('print');
        Route::get('{design:id}/druckdaten', [PrintFilesController::class, 'zip'])->whereNumber('design')->name('zip');
    });
