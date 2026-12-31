<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;

beforeEach(function (): void {
    $this->band = bandProduct();
    $this->template = bandTemplate($this->band);
    $this->size = $this->template->sizes->first();
});

/**
 * @param  array<string, mixed>  $document
 */
function saveDesign(int $productId, int $sizeId, array $document): TestResponse
{
    return test()->postJson('/designer/gestaltungen', ['product_id' => $productId, 'size_id' => $sizeId, 'document' => $document]);
}

function customer(): User
{
    return User::query()->forceCreate(['name' => 'Kunde', 'email' => uniqid().'@example.test', 'password' => bcrypt('geheim')]);
}

function logoAsset(?int $userId = null, ?string $token = null): DesignAsset
{
    return DesignAsset::query()->create([
        'user_id' => $userId, 'owner_token' => $token, 'disk' => 'local', 'path' => 'product-designer/x.png',
        'original_name' => 'logo.png', 'mime' => 'image/png', 'size' => 10, 'rights_confirmed_at' => now(),
    ]);
}

// @hlv design_owner_only
it('speichert und lädt Gestaltungen nur in der eigenen Sitzung', function (): void {
    $id = saveDesign($this->band->id, $this->size->id, frontDocument([textElement()]))
        ->assertCreated()
        ->assertJsonPath('locked', false)
        ->json('id');

    $this->getJson('/designer/gestaltungen/'.$id)->assertOk()->assertJsonPath('document.sides.front.elements.0.text', 'Sommerfest');
    $this->putJson('/designer/gestaltungen/'.$id, ['size_id' => $this->size->id, 'document' => frontDocument([textElement(['text' => 'Neu'])])])
        ->assertOk()->assertJsonPath('document.sides.front.elements.0.text', 'Neu');

    // Andere Sitzung
    session()->put(DesignOwner::SESSION_KEY, 'fremd');
    $this->getJson('/designer/gestaltungen/'.$id)->assertNotFound();
    $this->putJson('/designer/gestaltungen/'.$id, ['size_id' => $this->size->id, 'document' => frontDocument()])->assertNotFound();
});

// @hlv design_owner_only
it('übernimmt Gast-Gestaltungen beim Anmelden und schützt Konten voreinander', function (): void {
    $id = saveDesign($this->band->id, $this->size->id, frontDocument())->assertCreated()->json('id');
    $customer = customer();

    Auth::guard('web')->login($customer);

    expect(Design::query()->where('uuid', $id)->value('user_id'))->toBe($customer->id);
    $this->getJson('/designer/gestaltungen/'.$id)->assertOk();

    $this->actingAs(customer(), 'web')->getJson('/designer/gestaltungen/'.$id)->assertNotFound();
});

// @hlv design_validated
// @hlv DESIGN_INVALID
it('prüft die Gestaltung gegen die Vorlage', function (): void {
    $foreign = logoAsset(token: 'fremd');
    $own = fn (): DesignAsset => logoAsset(token: (string) session(DesignOwner::SESSION_KEY));
    saveDesign($this->band->id, $this->size->id, frontDocument())->assertCreated();
    [$a, $b, $c] = [$own(), $own(), $own()];
    $logo = static fn (DesignAsset $asset): array => ['type' => 'logo', 'x' => 1, 'y' => 1, 'width' => 10, 'height' => 10, 'asset' => $asset->uuid];

    $document = frontDocument([
        textElement(['font' => 'comic-sans']),
        textElement(['color' => '#00ff00']),
        textElement(['text' => str_repeat('x', 201)]),
        textElement(['x' => 900]),
        ['type' => 'symbol', 'x' => 1, 'y' => 1, 'width' => 5, 'height' => 5, 'symbol' => 1],
        $logo($foreign),
        $logo($a), $logo($b), $logo($c),
        ['type' => 'video'],
    ], '#123456');
    $document['sides']['back'] = ['elements' => []];

    $errors = saveDesign($this->band->id, $this->size->id, $document)->assertStatus(422)->json('errors');

    expect($errors)->toHaveKeys([
        'document.sides.front.background',
        'document.sides.front.elements.0.font',
        'document.sides.front.elements.1.color',
        'document.sides.front.elements.2.text',
        'document.sides.front.elements.3',
        'document.sides.front.elements.4',
        'document.sides.front.elements.5.asset',
        'document.sides.front.elements.9',
        'document.sides.back',
        'document.sides',
    ])->and($errors['document.sides.back'][0])->toBe('Die Rückseite ist für dieses Produkt nicht gestaltbar.')
        ->and($errors['document.sides'][0])->toBe('Höchstens 2 verschiedene Logos.');

    saveDesign($this->band->id, 999, frontDocument())->assertStatus(422)->assertJsonValidationErrors('size_id');
    saveDesign($this->band->id, $this->size->id, ['sides' => []])->assertStatus(422)->assertJsonValidationErrors('document');
});
