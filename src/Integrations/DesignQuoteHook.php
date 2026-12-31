<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Integrations;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignerConfigurator;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;
use SchilinskiAlexander\MoonShineQuotes\Contracts\QuoteLineHook;

/**
 * Gestaltungen in Angeboten (moonshine-quotes): Das Angebot erhält eine gesperrte Kopie,
 * damit spätere Änderungen im Editor es nicht verändern. Bei der Annahme bekommt der
 * Kunde davon eine bearbeitbare Kopie; fremde Logo-Uploads werden mitkopiert, damit der
 * Editor sie auch auf einem anderen Gerät anzeigt.
 */
final readonly class DesignQuoteHook implements QuoteLineHook
{
    public function __construct(private DesignOwner $owner) {}

    public function freeze(array $line): array
    {
        $design = self::design($line['meta']);

        return $design === null ? $line : self::point($line, $design, $design->duplicate([
            'user_id' => null,
            'owner_token' => null,
            'locked_at' => now(),
        ]));
    }

    public function accept(array $line): array
    {
        $design = self::design($line['meta']);

        return $design === null ? $line : self::point($line, $design, $design->duplicate([
            ...$this->owner->attributes(),
            'document' => $this->ownAssets($design->document),
        ]));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private static function design(array $meta): ?Design
    {
        $id = $meta[DesignerConfigurator::META_DESIGN] ?? null;

        return is_numeric($id) ? Design::query()->find((int) $id) : null;
    }

    /**
     * Positionsdaten und angezeigte Gestaltungsnummer auf die Kopie umstellen.
     *
     * @param  array{options: array<string, string>, meta: array<string, mixed>}  $line
     * @return array{options: array<string, string>, meta: array<string, mixed>}
     */
    private static function point(array $line, Design $from, Design $to): array
    {
        $options = array_map(static fn (string $value): string => $value === $from->number() ? $to->number() : $value, $line['options']);

        return ['options' => $options, 'meta' => [...$line['meta'], DesignerConfigurator::META_DESIGN => $to->id]];
    }

    /**
     * Logos, die nicht dem aktuellen Besitzer gehören, als eigene Uploads kopieren.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function ownAssets(array $document): array
    {
        $copies = [];

        foreach ((array) ($document['sides'] ?? []) as $s => $side) {
            foreach ((array) ($side['elements'] ?? []) as $e => $element) {
                $uuid = $element['asset'] ?? null;

                if (($element['type'] ?? null) !== 'logo' || ! \is_string($uuid)) {
                    continue;
                }

                $copies[$uuid] ??= $this->ownAsset($uuid);
                $document['sides'][$s]['elements'][$e]['asset'] = $copies[$uuid];
            }
        }

        return $document;
    }

    private function ownAsset(string $uuid): string
    {
        if ($this->owner->scope(DesignAsset::query())->where('uuid', $uuid)->exists()) {
            return $uuid;
        }

        $asset = DesignAsset::query()->where('uuid', $uuid)->first();

        if ($asset === null || ! Storage::disk($asset->disk)->exists($asset->path)) {
            return $uuid;
        }

        $disk = Storage::disk($asset->disk);

        $copyUuid = (string) Str::uuid();
        $path = Str::beforeLast($asset->path, '/').'/'.$copyUuid.'.'.pathinfo($asset->path, PATHINFO_EXTENSION);
        $disk->copy($asset->path, $path);

        $copy = $asset->replicate(['uuid']);
        $copy->fill([...$this->owner->attributes(), 'uuid' => $copyUuid, 'path' => $path]);
        $copy->save();

        return $copyUuid;
    }
}
