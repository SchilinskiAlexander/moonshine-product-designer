<?php

declare(strict_types=1);

use SchilinskiAlexander\MoonShineProductDesigner\Models\Symbol;

beforeEach(function (): void {
    $this->band = bandProduct();
});

// @hlv template_features_toggle
// @hlv template_config_endpoint
it('liefert nur freigegebene Funktionen in der Editor-Konfiguration', function (): void {
    bandTemplate($this->band);
    Symbol::query()->create(['name' => 'Herz', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>']);

    $config = $this->getJson('/designer/produkt/'.$this->band->id)->assertOk()->json();

    expect($config['features'])->toBe(['text' => true, 'logos' => true, 'colors' => true, 'symbols' => false, 'back' => false])
        ->and($config['symbols'])->toBe([])
        ->and(array_column($config['sizes'], 'name'))->toBe(['Erwachsene (202 × 15 mm)', 'Kinder (160 × 15 mm)'])
        ->and($config['palette'])->toBe(['#ffffff', '#1d1d1b', '#c00000'])
        ->and(array_map(static fn (array $font): array => [$font['key'], $font['name'], array_keys($font['variants'])], $config['fonts']))->toBe([['lato', 'Lato', ['400-normal', '400-italic', '700-normal', '700-italic']], ['oswald', 'Oswald', ['400-normal', '700-normal']]])
        ->and($config['max_logos'])->toBe(2)
        ->and($config['urls']['designs'])->toEndWith('/designer/gestaltungen');
});

// @hlv template_features_toggle
it('liefert Symbole nur mit der Funktion Symbole', function (): void {
    bandTemplate($this->band, ['features' => ['text' => true, 'logos' => false, 'colors' => false, 'symbols' => true, 'back' => true]]);
    Symbol::query()->create(['name' => 'Herz', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>']);
    Symbol::query()->create(['name' => 'Alt', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>', 'is_active' => false]);

    $config = $this->getJson('/designer/produkt/'.$this->band->id)->assertOk()->json();

    expect(array_column($config['symbols'], 'name'))->toBe(['Herz'])
        ->and($config['max_logos'])->toBe(0)
        ->and($config['features']['back'])->toBeTrue();
});

// @hlv template_channel_release
it('übernimmt die Produktseite nur im freigegebenen Shop', function (): void {
    $template = bandTemplate($this->band, ['channels' => ['b2b']]);

    $this->get('/b2b/shop/produkt/stoffarmband')->assertOk()
        ->assertSee('data-product-designer', false)
        ->assertSee('name="design"', false)
        ->assertSee('data-product-designer-config', false);
    $this->get('/produkt/stoffarmband')->assertOk()->assertDontSee('data-product-designer', false);

    $template->update(['is_active' => false]);
    $this->get('/b2b/shop/produkt/stoffarmband')->assertOk()->assertDontSee('data-product-designer', false);

    $template->update(['is_active' => true]);
    $template->sizes()->delete();
    $this->get('/b2b/shop/produkt/stoffarmband')->assertOk()->assertDontSee('data-product-designer', false);
});

// @hlv TEMPLATE_NOT_AVAILABLE
it('antwortet 404 ohne freigegebene Vorlage', function (): void {
    bandTemplate($this->band, ['channels' => ['b2b']]);
    $other = bandProduct('tasse');

    $this->getJson('/designer/produkt/'.$this->band->id)->assertNotFound();
    $this->getJson('/designer/produkt/'.$other->id)->assertNotFound();
    $this->getJson('/b2b/shop/designer/produkt/'.$this->band->id)->assertOk();
});
