<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Console;

use Illuminate\Console\Command;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignerConfigurator;
use SchilinskiAlexander\MoonShineShop\Models\CartItem;

/**
 * Löscht nicht bestellte Gestaltungen und ungenutzte Uploads nach der Aufbewahrungsfrist.
 * Gestaltungen in einem Warenkorb und bestellte Gestaltungen bleiben.
 */
final class PruneDesignsCommand extends Command
{
    protected $signature = 'designer:prune {--days= : Aufbewahrungsfrist in Tagen (Standard aus der Konfiguration)}';

    protected $description = 'Löscht alte, nicht bestellte Gestaltungen und ungenutzte Logo-Uploads';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('moonshine-product-designer.retention_days', 30));
        $cutoff = now()->subDays(max(1, $days));

        $inCart = [];

        CartItem::query()->whereNotNull('meta')->select(['id', 'meta'])->chunkById(500, static function ($items) use (&$inCart): void {
            foreach ($items as $item) {
                $id = $item->meta[DesignerConfigurator::META_DESIGN] ?? null;

                if (is_numeric($id)) {
                    $inCart[(int) $id] = true;
                }
            }
        });

        $designs = Design::query()
            ->whereNull('locked_at')
            ->where('updated_at', '<', $cutoff)
            ->whereNotIn('id', array_keys($inCart))
            ->delete();

        $used = [];

        Design::query()->select(['id', 'document'])->chunkById(500, static function ($chunk) use (&$used): void {
            foreach ($chunk as $design) {
                foreach ($design->assetIds() as $uuid) {
                    $used[$uuid] = true;
                }
            }
        });

        $assets = 0;

        DesignAsset::query()->where('created_at', '<', $cutoff)->chunkById(200, static function ($chunk) use ($used, &$assets): void {
            foreach ($chunk as $asset) {
                if (! isset($used[$asset->uuid])) {
                    $asset->delete();
                    $assets++;
                }
            }
        });

        $this->info("Gelöscht: {$designs} Gestaltungen, {$assets} Uploads.");

        return self::SUCCESS;
    }
}
