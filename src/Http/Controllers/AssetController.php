<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Support\Designable;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner;
use SchilinskiAlexander\MoonShineProductDesigner\Support\SvgSanitizer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logo-Uploads: PNG, JPG oder bereinigtes SVG auf der privaten Disk.
 */
final class AssetController extends Controller
{
    public function __construct(private readonly DesignOwner $owner) {}

    public function store(Request $request, SvgSanitizer $sanitizer): JsonResponse
    {
        $request->validate(['product_id' => ['required', 'integer']]);
        [, $template] = Designable::resolve((int) $request->input('product_id'));
        abort_unless($template->hasFeature('logos'), 404);

        $t = static fn (string $key, array $replace = []): string => (string) __('moonshine-product-designer::designer.errors.'.$key, $replace);

        $request->validate([
            'file' => ['required', 'file', 'max:'.($template->max_upload_mb * 1024)],
            'rights' => ['accepted'],
        ], [
            'file.max' => $t('upload_size', ['max' => (string) $template->max_upload_mb]),
            'file.required' => $t('upload_type'),
            'file.file' => $t('upload_type'),
            'rights.accepted' => $t('rights'),
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        [$contents, $mime, $extension, $width, $height] = $this->inspect($file, $sanitizer);

        $disk = (string) config('moonshine-product-designer.disk', 'local');
        $uuid = (string) Str::uuid();
        $path = trim((string) config('moonshine-product-designer.directory', 'product-designer'), '/').'/'.$uuid.'.'.$extension;
        Storage::disk($disk)->put($path, $contents);

        $asset = DesignAsset::query()->create([
            ...$this->owner->attributes(),
            'uuid' => $uuid,
            'disk' => $disk,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => $mime,
            'size' => mb_strlen($contents, '8bit'),
            'width' => $width,
            'height' => $height,
            'rights_confirmed_at' => now(),
        ]);

        return response()->json([
            'id' => $asset->uuid,
            'name' => $asset->original_name,
            'mime' => $asset->mime,
            'width' => $asset->width,
            'height' => $asset->height,
            'url' => shop_route('designer.logos.show', ['asset' => $asset->uuid]),
        ], 201);
    }

    public function show(string $asset): Response
    {
        $model = $this->owner->scope(DesignAsset::query())->where('uuid', $asset)->firstOrFail();

        return self::stream($model);
    }

    /**
     * Auslieferung ohne Ausführung eingebetteter Inhalte (auch für den Admin).
     */
    public static function stream(DesignAsset $asset): Response
    {
        $contents = Storage::disk($asset->disk)->get($asset->path);
        abort_if($contents === null, 404);

        return response($contents, 200, [
            'Content-Type' => $asset->mime,
            'Content-Disposition' => 'inline; filename="'.addcslashes(basename($asset->path), '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox",
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Art am Inhalt erkennen, nicht an Endung oder Angabe des Browsers.
     *
     * @return array{string, string, string, int|null, int|null}
     */
    private function inspect(UploadedFile $file, SvgSanitizer $sanitizer): array
    {
        $contents = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($contents);

        if (\is_array($info) && \in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            return $info[2] === IMAGETYPE_PNG
                ? [$contents, 'image/png', 'png', $info[0], $info[1]]
                : [$contents, 'image/jpeg', 'jpg', $info[0], $info[1]];
        }

        if (mb_strtolower($file->getClientOriginalExtension()) === 'svg' || str_contains(mb_substr($contents, 0, 1024), '<svg')) {
            $clean = $sanitizer->sanitize($contents);

            if ($clean === null) {
                Log::warning('Designer: SVG-Upload abgelehnt (nicht lesbar oder DOCTYPE/Entitäten).', ['name' => $file->getClientOriginalName()]);

                throw ValidationException::withMessages(['file' => [__('moonshine-product-designer::designer.errors.upload_svg')]]);
            }

            return [$clean, 'image/svg+xml', 'svg', null, null];
        }

        throw ValidationException::withMessages(['file' => [__('moonshine-product-designer::designer.errors.upload_type')]]);
    }
}
