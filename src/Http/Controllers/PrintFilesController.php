<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignRenderer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Druckdaten für den Admin: SVG je Seite und ZIP mit allen Seiten und Originallogos.
 */
final class PrintFilesController extends Controller
{
    public function __construct(private readonly DesignRenderer $renderer) {}

    public function preview(Design $design, string $side): Response
    {
        abort_unless(\in_array($side, DesignRenderer::sides($design), true), 404);

        return PreviewController::svg($this->renderer->render($design, $side), 'inline', $design->number().'-'.$side.'.svg', 'private, no-store');
    }

    public function side(Design $design, string $side): Response
    {
        abort_unless(\in_array($side, DesignRenderer::sides($design), true), 404);

        return PreviewController::svg($this->renderer->render($design, $side, print: true), 'attachment', self::filename($design, $side), 'private, no-store');
    }

    public function zip(Design $design): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'designer');
        abort_if($path === false, 500);

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach (DesignRenderer::sides($design) as $side) {
            $zip->addFromString(self::filename($design, $side), $this->renderer->render($design, $side, print: true));
        }

        $names = [];

        foreach (DesignAsset::query()->whereIn('uuid', $design->assetIds())->get() as $asset) {
            $contents = Storage::disk($asset->disk)->get($asset->path);

            if ($contents === null) {
                continue;
            }

            $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $asset->original_name) ?: $asset->uuid;

            for ($i = 2; isset($names[$name]); $i++) {
                $name = $i.'_'.$name;
            }

            $names[$name] = true;
            $zip->addFromString('logos/'.$name, $contents);
        }

        $zip->close();

        return response()->download($path, 'gestaltung-'.$design->number().'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private static function filename(Design $design, string $side): string
    {
        return 'gestaltung-'.$design->number().'-'.($side === 'back' ? 'rueckseite' : 'vorderseite').'.svg';
    }
}
