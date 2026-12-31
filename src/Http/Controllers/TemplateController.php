<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use SchilinskiAlexander\MoonShineProductDesigner\Support\Designable;
use SchilinskiAlexander\MoonShineProductDesigner\Support\TemplateConfig;

/**
 * Editor-Konfiguration eines Produkts im aktuellen Shop.
 */
final class TemplateController extends Controller
{
    public function show(int $product): JsonResponse
    {
        [$product, $template] = Designable::resolve($product);

        return response()->json(TemplateConfig::for($template, $product));
    }
}
