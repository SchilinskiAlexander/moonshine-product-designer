<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers;

use Illuminate\Routing\Controller;
use SchilinskiAlexander\MoonShineProductDesigner\Support\FontMetrics;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Editor-Skript, -Stil und Schriften direkt aus dem Paket (kein Veröffentlichen nötig).
 */
final class EditorFilesController extends Controller
{
    /** Ausgelieferte Editor-Dateien und ihr Typ. */
    public const array FILES = [
        'designer.js' => 'text/javascript; charset=utf-8',
        'designer.css' => 'text/css; charset=utf-8',
    ];

    public static function directory(): string
    {
        return \dirname(__DIR__, 3).'/resources/editor';
    }

    /**
     * URL mit Versionsangabe, damit Browser nach einem Update neu laden.
     */
    public static function url(string $file): string
    {
        $path = self::directory().'/'.$file;

        return shop_route('designer.files', ['file' => $file, 'v' => is_file($path) ? substr(md5((string) filemtime($path)), 0, 8) : '0']);
    }

    public function file(string $file): BinaryFileResponse
    {
        abort_unless(\array_key_exists($file, self::FILES), 404);

        return response()->file(self::directory().'/'.$file, [
            'Content-Type' => self::FILES[$file],
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function font(FontMetrics $fonts, string $font, string $variant): BinaryFileResponse
    {
        $path = $fonts->file($font, $variant);
        abort_if($path === null, 404);

        return response()->file($path, [
            'Content-Type' => 'font/ttf',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
