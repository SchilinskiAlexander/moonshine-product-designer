<?php

declare(strict_types=1);

/**
 * Designer-Schnittstelle je Shop; Präfix, Namen und Middleware setzt der ServiceProvider.
 */

use Illuminate\Support\Facades\Route;
use SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\AssetController;
use SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\DesignController;
use SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\EditorFilesController;
use SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\PreviewController;
use SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\TemplateController;

Route::prefix('designer')->name('designer.')->group(static function (): void {
    Route::get('produkt/{product}', [TemplateController::class, 'show'])->whereNumber('product')->name('template');

    Route::post('gestaltungen', [DesignController::class, 'store'])->middleware('throttle:60,1')->name('designs.store');
    Route::get('gestaltungen/{design}', [DesignController::class, 'show'])->whereUuid('design')->name('designs.show');
    Route::put('gestaltungen/{design}', [DesignController::class, 'update'])->whereUuid('design')->middleware('throttle:120,1')->name('designs.update');

    Route::post('logos', [AssetController::class, 'store'])->middleware('throttle:20,1')->name('logos.store');
    Route::get('logos/{asset}', [AssetController::class, 'show'])->whereUuid('asset')->name('logos.show');
});

// Editor-Dateien, Schriften und Vorschau (außerhalb der Gruppe oben, gleiche Namen).
Route::prefix('designer')->name('designer.')->group(static function (): void {
    Route::get('editor/{file}', [EditorFilesController::class, 'file'])->where('file', '[a-z]+\.(js|css)')->name('files');
    Route::get('schriften/{font}/{variant}.ttf', [EditorFilesController::class, 'font'])->where(['font' => '[a-z0-9-]+', 'variant' => '(400|700)-(normal|italic)'])->name('font');
    Route::get('gestaltungen/{design}/vorschau/{side}.svg', PreviewController::class)->whereUuid('design')->whereIn('side', ['front', 'back'])->name('designs.preview');
});
