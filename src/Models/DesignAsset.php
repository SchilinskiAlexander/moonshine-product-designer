<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Hochgeladenes Logo auf der privaten Disk.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $user_id
 * @property string|null $owner_token
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property Carbon $rights_confirmed_at
 */
class DesignAsset extends Model
{
    use HasUuids;

    protected $table = 'designer_assets';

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
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'rights_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(static function (DesignAsset $asset): void {
            Storage::disk($asset->disk)->delete($asset->path);
        });
    }
}
