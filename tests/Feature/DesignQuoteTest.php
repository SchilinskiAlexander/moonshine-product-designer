<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use SchilinskiAlexander\MoonShineProductDesigner\Integrations\DesignQuoteHook;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignerConfigurator;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;
use SchilinskiAlexander\MoonShineQuotes\Contracts\QuoteLineHook;

beforeEach(function (): void {
    Storage::fake('local');
    $this->band = bandProduct();
    $this->size = bandTemplate($this->band)->sizes->first();
});

// @hlv quote_frozen
// @hlv quote_accept_cart
it('sichert die Gestaltung im Angebot und kopiert sie bei der Annahme samt Logo', function (): void {
    expect(collect(app()->tagged(QuoteLineHook::TAG))->map(fn (object $hook): string => $hook::class)->all())->toContain(DesignQuoteHook::class);

    $asset = DesignAsset::query()->create(['owner_token' => 'gast-a', 'disk' => 'local', 'path' => 'product-designer/a.png', 'original_name' => 'logo.png', 'mime' => 'image/png', 'size' => 70, 'width' => 1, 'height' => 1, 'rights_confirmed_at' => now()]);
    Storage::disk('local')->put($asset->path, pngBytes());
    $design = Design::query()->create([
        'owner_token' => 'gast-a', 'channel_key' => 'b2c', 'product_id' => $this->band->id, 'template_id' => $this->size->template_id, 'size_id' => $this->size->id,
        'document' => frontDocument([textElement(), ['type' => 'logo', 'x' => 1, 'y' => 1, 'width' => 5, 'height' => 5, 'asset' => $asset->uuid]]),
    ]);
    $hook = app(DesignQuoteHook::class);
    $line = ['options' => ['Größe' => 'Erwachsene', 'Gestaltung' => $design->number()], 'meta' => [DesignerConfigurator::META_DESIGN => $design->id, 'proof_required' => true]];

    // Angebot: gesperrte Kopie ohne Besitzer, Warenkorb-Gestaltung bleibt bearbeitbar.
    $frozen = $hook->freeze($line);
    $quoteDesign = Design::query()->findOrFail($frozen['meta'][DesignerConfigurator::META_DESIGN]);
    expect($quoteDesign->id)->not->toBe($design->id)
        ->and($quoteDesign->isLocked())->toBeTrue()
        ->and($quoteDesign->owner_token)->toBeNull()
        ->and($quoteDesign->user_id)->toBeNull()
        ->and($quoteDesign->order_item_id)->toBeNull()
        ->and($frozen['options'])->toBe(['Größe' => 'Erwachsene', 'Gestaltung' => $quoteDesign->number()])
        ->and($frozen['meta']['proof_required'])->toBeTrue()
        ->and($design->fresh()?->isLocked())->toBeFalse();

    // Annahme auf einem anderen Gerät: eigene Kopie mit eigenem Logo-Upload.
    session()->put(DesignOwner::SESSION_KEY, 'gast-b');
    $accepted = $hook->accept($frozen);
    $copy = Design::query()->findOrFail($accepted['meta'][DesignerConfigurator::META_DESIGN]);
    $logoUuid = $copy->assetIds()[0];
    $logo = DesignAsset::query()->where('uuid', $logoUuid)->firstOrFail();

    expect($copy->isLocked())->toBeFalse()
        ->and($copy->owner_token)->toBe('gast-b')
        ->and($copy->copied_from_id)->toBe($quoteDesign->id)
        ->and($accepted['options']['Gestaltung'])->toBe($copy->number())
        ->and($logoUuid)->not->toBe($asset->uuid)
        ->and($logo->owner_token)->toBe('gast-b')
        ->and($quoteDesign->fresh()?->assetIds())->toBe([$asset->uuid]);
    Storage::disk('local')->assertExists($logo->path);
    $this->get('/designer/logos/'.$logoUuid)->assertOk();

    // Annahme durch den ursprünglichen Besitzer: Logo wird nicht doppelt angelegt.
    session()->put(DesignOwner::SESSION_KEY, 'gast-a');
    $again = Design::query()->findOrFail($hook->accept($frozen)['meta'][DesignerConfigurator::META_DESIGN]);
    expect($again->assetIds())->toBe([$asset->uuid])
        ->and(DesignAsset::query()->count())->toBe(2);
});

it('lässt Positionen ohne Gestaltung unverändert', function (): void {
    $line = ['options' => ['Größe' => 'Kinder'], 'meta' => ['proof_required' => false]];

    expect(app(DesignQuoteHook::class)->freeze($line))->toBe($line)
        ->and(app(DesignQuoteHook::class)->accept($line))->toBe($line);
});

it('vergibt auch für kurz nacheinander angelegte Gestaltungen verschiedene Nummern', function (): void {
    $numbers = collect(range(1, 20))->map(fn (): string => Design::query()->create([
        'owner_token' => 'gast', 'channel_key' => 'b2c', 'product_id' => $this->band->id,
        'template_id' => $this->size->template_id, 'size_id' => $this->size->id, 'document' => frontDocument(),
    ])->number());

    expect($numbers->unique())->toHaveCount(20)
        ->and($numbers->first())->toMatch('/^[0-9A-F]{8}$/');
});
