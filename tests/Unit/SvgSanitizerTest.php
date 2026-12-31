<?php

declare(strict_types=1);

use SchilinskiAlexander\MoonShineProductDesigner\Support\SvgSanitizer;

// @hlv design_upload_rules
it('entfernt Skripte, Ereignisse und externe Verweise', function (): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10" onload="alert(1)">'
        .'<script>alert(1)</script>'
        .'<foreignObject><div>x</div></foreignObject>'
        .'<style>@import url(https://evil.test/x.css);</style>'
        .'<a href="javascript:alert(1)"><rect width="10" height="10" fill="url(#g)" style="background:url(https://evil.test/p.png)"/></a>'
        .'<image xlink:href="https://evil.test/i.png"/>'
        .'<use href="#shape"/>'
        .'<circle cx="5" cy="5" r="4" fill="#c00000"/>'
        .'</svg>';

    $clean = (string) app(SvgSanitizer::class)->sanitize($svg);

    expect($clean)->not->toContain('script')
        ->not->toContain('onload')
        ->not->toContain('foreignObject')
        ->not->toContain('evil.test')
        ->not->toContain('javascript')
        ->toContain('<circle cx="5" cy="5" r="4" fill="#c00000"/>')
        ->toContain('fill="url(#g)"')
        ->toContain('href="#shape"');
});

// @hlv design_upload_rules
it('lehnt DOCTYPE, Entitäten und Nicht-SVG ab', function (string $input): void {
    expect(app(SvgSanitizer::class)->sanitize($input))->toBeNull();
})->with([
    'doctype' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>'],
    'html' => ['<html><body>x</body></html>'],
    'kaputt' => ['<svg xmlns="http://www.w3.org/2000/svg"><g></svg>'],
    'leer' => [''],
]);
