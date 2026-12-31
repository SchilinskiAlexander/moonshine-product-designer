<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use SchilinskiAlexander\MoonShineShop\Models\Product;

/**
 * Gestaltung eines Kunden: Dokument je Seite, Eigentümer Konto oder Gast-Sitzung.
 *
 * @property int $id
 * @property string $uuid
 * @property int $template_id
 * @property int $product_id
 * @property int|null $size_id
 * @property string $channel_key
 * @property int|null $user_id
 * @property string|null $owner_token
 * @property array{sides?: array<string, array{background?: string|null, elements?: list<array<string, mixed>>}>} $document
 * @property Carbon|null $locked_at
 * @property int|null $order_item_id
 * @property int|null $copied_from_id
 * @property-read DesignTemplate $template
 * @property-read TemplateSize|null $size
 * @property-read Product $product
 */
class Design extends Model
{
    use HasUuids;

    protected $table = 'designer_designs';

    protected $guarded = ['id'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return [
            'document' => 'array',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DesignTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(DesignTemplate::class, 'template_id');
    }

    /**
     * @return BelongsTo<TemplateSize, $this>
     */
    public function size(): BelongsTo
    {
        return $this->belongsTo(TemplateSize::class, 'size_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /**
     * Kopie mit neuer UUID, ungesperrt und ohne Bestellbezug (Herkunft in copied_from_id).
     *
     * @param  array<string, mixed>  $attributes  z. B. Besitzer
     */
    public function duplicate(array $attributes = []): self
    {
        $copy = $this->replicate(['uuid', 'locked_at', 'order_item_id']);
        $copy->fill([...$attributes, 'copied_from_id' => $this->id]);
        $copy->save();

        return $copy;
    }

    /**
     * Kurze Nummer für Kunde und Admin, z. B. „9B1F04C2“: die letzten 8 Zeichen der UUID.
     * Der Anfang taugt nicht, er ist bei geordneten UUIDs (v7) ein Zeitstempel und
     * wiederholt sich bei kurz nacheinander angelegten Gestaltungen.
     */
    public function number(): string
    {
        return mb_strtoupper(mb_substr(str_replace('-', '', $this->uuid), -8));
    }

    /**
     * UUIDs der verwendeten Logos.
     *
     * @return list<string>
     */
    public function assetIds(): array
    {
        $ids = [];

        foreach ($this->document['sides'] ?? [] as $side) {
            foreach ($side['elements'] ?? [] as $element) {
                if (($element['type'] ?? null) === 'logo' && \is_string($element['asset'] ?? null)) {
                    $ids[] = $element['asset'];
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
