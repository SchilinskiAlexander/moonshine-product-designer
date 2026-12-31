<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Symbol der Bibliothek (bereinigtes SVG), für Vorlagen mit der Funktion „Symbole“.
 *
 * @property int $id
 * @property string $name
 * @property string|null $category
 * @property string $svg
 * @property bool $is_active
 * @property int $sort
 */
class Symbol extends Model
{
    protected $table = 'designer_symbols';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @param  Builder<Symbol>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
