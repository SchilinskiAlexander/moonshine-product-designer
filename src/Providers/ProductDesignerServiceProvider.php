<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Laravel\DependencyInjection\MoonShineConfigurator;
use SchilinskiAlexander\MoonShineOrderFiles\Contracts\ProofGenerator;
use SchilinskiAlexander\MoonShineProductDesigner\Console\PruneDesignsCommand;
use SchilinskiAlexander\MoonShineProductDesigner\Integrations\DesignProofGenerator;
use SchilinskiAlexander\MoonShineProductDesigner\Integrations\DesignQuoteHook;
use SchilinskiAlexander\MoonShineProductDesigner\Listeners\ClaimGuestDesigns;
use SchilinskiAlexander\MoonShineProductDesigner\Listeners\LockOrderedDesign;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\OrderDesignsExtension;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\DesignTemplateResource;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\SymbolResource;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\TemplateSizeResource;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignerConfigurator;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;
use SchilinskiAlexander\MoonShineProductDesigner\Support\FontMetrics;
use SchilinskiAlexander\MoonShineQuotes\Contracts\QuoteLineHook;
use SchilinskiAlexander\MoonShineShop\Channels\ChannelRegistry;
use SchilinskiAlexander\MoonShineShop\Contracts\OrderAdminExtension;
use SchilinskiAlexander\MoonShineShop\Contracts\ProductConfigurator;
use SchilinskiAlexander\MoonShineShop\Events\CartItemConvertedToOrderItem;

final class ProductDesignerServiceProvider extends ServiceProvider
{
    public const string LINE_PREVIEW = 'moonshine-product-designer::line-preview';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/moonshine-product-designer.php', 'moonshine-product-designer');

        $this->app->scoped(DesignOwner::class);
        $this->app->singleton(FontMetrics::class);
        $this->app->tag([OrderDesignsExtension::class], OrderAdminExtension::TAG);

        // Korrekturabzug aus der Gestaltung, wenn moonshine-order-files installiert ist.
        if (interface_exists(ProofGenerator::class)) {
            $this->app->tag([DesignProofGenerator::class], ProofGenerator::TAG);
        }

        // Gestaltungen in Angeboten sichern und bei der Annahme kopieren (moonshine-quotes).
        if (interface_exists(QuoteLineHook::class)) {
            $this->app->tag([DesignQuoteHook::class], QuoteLineHook::TAG);
        }

        // Vorschau der Gestaltung an Positionen in Warenkorb, Kasse und Bestellansicht.
        $this->app->booting(static function (): void {
            $partials = array_values((array) config('moonshine-shop.line_item_partials', []));

            if (! \in_array(self::LINE_PREVIEW, $partials, true)) {
                config(['moonshine-shop.line_item_partials' => [...$partials, self::LINE_PREVIEW]]);
            }
        });
        $this->app->tag([DesignerConfigurator::class], ProductConfigurator::TAG);
    }

    /**
     * @param  CoreContract<MoonShineConfigurator>  $core
     */
    public function boot(CoreContract $core): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../../lang', 'moonshine-product-designer');
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'moonshine-product-designer');

        Event::listen(CartItemConvertedToOrderItem::class, LockOrderedDesign::class);
        Event::listen(Login::class, ClaimGuestDesigns::class);

        $this->registerRoutes();

        $core->resources([
            DesignTemplateResource::class,
            TemplateSizeResource::class,
            SymbolResource::class,
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([PruneDesignsCommand::class]);

            $this->publishes([
                __DIR__.'/../../config/moonshine-product-designer.php' => config_path('moonshine-product-designer.php'),
            ], 'moonshine-product-designer-config');

            $this->publishes([
                __DIR__.'/../../lang' => $this->app->langPath('vendor/moonshine-product-designer'),
            ], 'moonshine-product-designer-lang');

            $this->publishes([
                __DIR__.'/../../resources/views' => resource_path('views/vendor/moonshine-product-designer'),
            ], 'moonshine-product-designer-views');
        }

        if ((bool) config('moonshine-product-designer.schedule_prune', true)) {
            $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
                $schedule->command('designer:prune')->dailyAt('03:30');
            });
        }
    }

    /**
     * Schnittstelle in jedem Shop (Präfix, Namen und Middleware des Kanals).
     */
    private function registerRoutes(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../../routes/admin.php');

        if (! (bool) config('moonshine-shop.routes.enabled', true) || $this->app->routesAreCached()) {
            return;
        }

        foreach ($this->app->make(ChannelRegistry::class)->forRouting() as $channel) {
            Route::middleware(['web', 'shop.channel:'.$channel->key, ...$channel->middleware, ...$channel->storefrontMiddleware])
                ->prefix($channel->prefix)
                ->name($channel->routeName.'.')
                ->group(__DIR__.'/../../routes/channel.php');
        }
    }
}
