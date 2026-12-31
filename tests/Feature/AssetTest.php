<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;

beforeEach(function (): void {
    Storage::fake('local');
    $this->band = bandProduct();
    $this->template = bandTemplate($this->band);
});

function upload(int $productId, UploadedFile $file, bool $rights = true): TestResponse
{
    return test()->post('/designer/logos', ['product_id' => $productId, 'file' => $file, 'rights' => $rights ? '1' : ''], ['Accept' => 'application/json']);
}

// @hlv design_upload_rules
it('speichert PNG privat und liefert es nur dem Eigentümer aus', function (): void {
    $response = upload($this->band->id, UploadedFile::fake()->createWithContent('logo.png', pngBytes()))
        ->assertCreated()
        ->assertJsonPath('mime', 'image/png')
        ->assertJsonPath('width', 1);

    $asset = DesignAsset::query()->sole();

    Storage::disk('local')->assertExists($asset->path);
    expect($asset->rights_confirmed_at)->not->toBeNull()
        ->and($asset->path)->toStartWith('product-designer/');

    $this->get($response->json('url'))->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'image/png');

    // @hlv DESIGN_NOT_FOUND
    session()->put(DesignOwner::SESSION_KEY, 'fremd');
    $this->get($response->json('url'))->assertNotFound();
});

// @hlv UPLOAD_INVALID
it('lehnt falsche Formate, zu große Dateien und fehlende Rechte ab', function (): void {
    upload($this->band->id, UploadedFile::fake()->createWithContent('bild.gif', 'GIF89a'.str_repeat("\0", 20)))
        ->assertStatus(422)->assertJsonPath('errors.file.0', 'Bitte laden Sie eine PNG-, JPG- oder SVG-Datei hoch.');
    upload($this->band->id, UploadedFile::fake()->create('gross.png', 2048, 'image/png'))
        ->assertStatus(422)->assertJsonPath('errors.file.0', 'Die Datei darf höchstens 1 MB groß sein.');
    upload($this->band->id, UploadedFile::fake()->createWithContent('logo.png', pngBytes()), rights: false)
        ->assertStatus(422)->assertJsonValidationErrors('rights');
    upload($this->band->id, UploadedFile::fake()->createWithContent('x.svg', '<!DOCTYPE svg><svg xmlns="http://www.w3.org/2000/svg"/>'))
        ->assertStatus(422)->assertJsonPath('errors.file.0', 'Diese SVG-Datei kann nicht verwendet werden.');

    expect(DesignAsset::query()->count())->toBe(0);
});

// @hlv design_upload_rules
it('speichert SVG bereinigt', function (): void {
    upload($this->band->id, UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script><circle r="4"/></svg>'))
        ->assertCreated()->assertJsonPath('mime', 'image/svg+xml');

    $stored = (string) Storage::disk('local')->get(DesignAsset::query()->sole()->path);

    expect($stored)->not->toContain('script')->not->toContain('onload')->toContain('<circle r="4"/>');
});

it('verweigert Uploads ohne Logo-Funktion', function (): void {
    $this->template->update(['features' => [...$this->template->features, 'logos' => false]]);

    upload($this->band->id, UploadedFile::fake()->createWithContent('logo.png', pngBytes()))->assertNotFound();
});
