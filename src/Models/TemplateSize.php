<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * Größe einer Vorlage (z. B. „Erwachsene“, 202 × 15 mm).
 *
 * @property int $id
 * @property int $template_id
 * @property string $label
 * @property float $width_mm
 * @property float $height_mm
 * @property float $bleed_mm
 * @property float $margin_mm
 * @property float $corner_radius_mm
 * @property int $sort
 */
class TemplateSize extends Model
{
    use HasTranslations;

    protected $table = 'designer_template_sizes';

    protected $guarded = ['id'];

    /** @var list<string> */
    public array $translatable = ['label'];

    protected function casts(): array
    {
        return [
            'width_mm' => 'float',
            'height_mm' => 'float',
            'bleed_mm' => 'float',
            'margin_mm' => 'float',
            'corner_radius_mm' => 'float',
            'sort' => 'integer',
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
     * „Erwachsene (202 × 15 mm)“
     */
    public function displayName(): string
    {
        $mm = static fn (float $value): string => rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',');

        return $this->label.' ('.$mm($this->width_mm).' × '.$mm($this->height_mm).' mm)';
    }
}
