<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use SchilinskiAlexander\MoonShineShop\Channels\Channel;
use SchilinskiAlexander\MoonShineShop\Models\Product;

/**
 * Designer-Vorlage: Größen, freigegebene Funktionen, Farben, Schriften und Grenzen.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 * @property array<string, bool> $features
 * @property list<string>|null $palette
 * @property bool $free_color
 * @property list<string>|null $fonts
 * @property int $max_logos
 * @property int $max_upload_mb
 * @property list<string>|null $channels
 * @property int $sort
 * @property-read Collection<int, TemplateSize> $sizes
 */
class DesignTemplate extends Model
{
    /** Funktionen, die je Vorlage freigegeben werden. */
    public const array FEATURES = ['text', 'logos', 'colors', 'symbols', 'back'];

    protected $table = 'designer_templates';

    protected $guarded = ['id'];

    protected $attributes = [
        'features' => '{"text":true,"logos":true,"colors":true,"symbols":false,"back":false}',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'features' => 'array',
            'palette' => 'array',
            'free_color' => 'boolean',
            'fonts' => 'array',
            'max_logos' => 'integer',
            'max_upload_mb' => 'integer',
            'channels' => 'array',
            'sort' => 'integer',
        ];
    }

    /**
     * @return HasMany<TemplateSize, $this>
     */
    public function sizes(): HasMany
    {
        return $this->hasMany(TemplateSize::class, 'template_id')->orderBy('sort')->orderBy('id');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'designer_template_product', 'template_id', 'product_id');
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    public function isReleasedFor(Channel $channel): bool
    {
        return $this->is_active && \in_array($channel->key, $this->channels ?? [], true);
    }

    /**
     * Schriften der Vorlage, die es in der Konfiguration (noch) gibt.
     *
     * @return array<string, string> Schlüssel => Anzeigename
     */
    public function availableFonts(): array
    {
        $configured = (array) config('moonshine-product-designer.fonts', []);

        return array_intersect_key($configured, array_flip($this->fonts ?? []));
    }

    public function allowsColor(string $color): bool
    {
        if (preg_match('/^#[0-9a-f]{6}$/i', $color) !== 1) {
            return false;
        }

        return $this->free_color || \in_array(mb_strtolower($color), array_map('mb_strtolower', $this->palette ?? []), true);
    }

    /**
     * Vorlage, die für das Produkt im Shop den Designer übernimmt (aktiv, freigegeben, mit Größe).
     */
    public static function forProduct(Product $product, Channel $channel): ?self
    {
        $template = self::query()
            ->active()
            ->whereHas('products', static fn (Builder $query) => $query->whereKey($product->id))
            ->with('sizes')
            ->first();

        return $template !== null && $template->isReleasedFor($channel) && $template->sizes->isNotEmpty() ? $template : null;
    }

    /**
     * @param  Builder<DesignTemplate>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
