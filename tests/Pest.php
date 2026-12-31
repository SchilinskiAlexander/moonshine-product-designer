<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use MoonShine\Laravel\Models\MoonshineUserRole;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineProductDesigner\Tests\TestCase;
use SchilinskiAlexander\MoonShineShop\Models\Product;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Unit');

/**
 * MoonShine-Admin; Rolle 1 ist die Standardrolle aus den MoonShine-Migrationen.
 */
function admin(): MoonshineUser
{
    if (! MoonshineUserRole::query()->whereKey(1)->exists()) {
        MoonshineUserRole::query()->forceCreate(['id' => 1, 'name' => 'Admin']);
    }

    return MoonshineUser::query()->forceCreate([
        'moonshine_user_role_id' => 1,
        'email' => 'admin-'.uniqid().'@example.test',
        'password' => bcrypt('geheim'),
        'name' => 'Admin',
    ]);
}

function bandProduct(string $slug = 'stoffarmband'): Product
{
    return Product::factory()->create([
        'name' => ['de' => 'Stoffarmband'],
        'slug' => ['de' => $slug],
        'price' => 120,
        'sold_individually' => false,
    ]);
}

/**
 * Vorlage wie ein Stoffarmband: zwei Größen, Text, Logos, Farben; Rückseite und Symbole aus.
 *
 * @param  array<string, mixed>  $overrides
 */
function bandTemplate(Product $product, array $overrides = []): DesignTemplate
{
    $template = DesignTemplate::query()->create([
        'name' => 'Stoffarmband',
        'features' => ['text' => true, 'logos' => true, 'colors' => true, 'symbols' => false, 'back' => false],
        'palette' => ['#ffffff', '#1d1d1b', '#c00000'],
        'fonts' => ['lato', 'oswald'],
        'max_logos' => 2,
        'max_upload_mb' => 1,
        'channels' => ['b2c', 'b2b'],
        ...$overrides,
    ]);
    $template->sizes()->createMany([
        ['label' => ['de' => 'Erwachsene'], 'width_mm' => 202, 'height_mm' => 15, 'sort' => 1],
        ['label' => ['de' => 'Kinder'], 'width_mm' => 160, 'height_mm' => 15, 'sort' => 2],
    ]);
    $template->products()->attach($product);

    return $template->refresh();
}

/**
 * @param  list<array<string, mixed>>  $elements
 * @return array<string, mixed>
 */
function frontDocument(array $elements = [], ?string $background = '#ffffff'): array
{
    return ['sides' => ['front' => ['background' => $background, 'elements' => $elements]]];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function textElement(array $overrides = []): array
{
    return ['type' => 'text', 'x' => 10, 'y' => 4, 'width' => 80, 'height' => 8, 'rotation' => 0, 'text' => 'Sommerfest', 'font' => 'lato', 'color' => '#1d1d1b', 'bold' => true, ...$overrides];
}

/**
 * Kleinste gültige PNG-Datei (1 × 1 Pixel).
 */
function pngBytes(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
}
