<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignRenderer;

/**
 * Vorschaubild einer Seite für den Eigentümer (Warenkorb, Kasse, Kundenkonto).
 */
final class PreviewController extends Controller
{
    public function __invoke(DesignOwner $owner, DesignRenderer $renderer, string $design, string $side): Response
    {
        $model = $owner->scope(Design::query())->where('uuid', $design)->firstOrFail();
        abort_unless(\in_array($side, DesignRenderer::sides($model), true), 404);

        return self::svg($renderer->render($model, $side), 'inline', $model->number().'-'.$side.'.svg', 'private, max-age=60');
    }

    public static function svg(string $svg, string $disposition, string $filename, string $cache): Response
    {
        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox",
            'Cache-Control' => $cache,
        ]);
    }
}
