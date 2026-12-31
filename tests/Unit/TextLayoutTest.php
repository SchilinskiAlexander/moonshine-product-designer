<?php

declare(strict_types=1);

use SchilinskiAlexander\MoonShineProductDesigner\Support\TextLayout;

/**
 * Schrift mit 1000 Einheiten, jedes Zeichen 500 breit (wie eine Festbreitenschrift).
 *
 * @return array{upm: int, ascender: int, descender: int, fallback: int, advances: array<int, int>}
 */
function monoMetrics(): array
{
    return ['upm' => 1000, 'ascender' => 800, 'descender' => -200, 'fallback' => 500, 'advances' => array_fill(32, 95, 500)];
}

// @hlv editor_shared_layout
it('füllt den Rahmen und begrenzt die Schrift durch Breite oder Höhe', function (): void {
    // Vier Zeichen = 2 em; Breite 40 mm erlaubt 20 mm, Höhe 12 mm nur 10 mm.
    $high = TextLayout::layout(['x' => 0, 'y' => 0, 'width' => 40, 'height' => 12, 'text' => 'ABCD', 'align' => 'center'], monoMetrics());
    expect($high['font_size'])->toEqualWithDelta(10.0, 0.0001)
        ->and($high['lines'][0]['width'])->toEqualWithDelta(20.0, 0.0001)
        ->and($high['lines'][0]['x'])->toEqualWithDelta(10.0, 0.0001)
        // Mitte 6 mm + (800 − 200) / 2 / 1000 × 10 mm = 9 mm
        ->and($high['lines'][0]['baseline'])->toEqualWithDelta(9.0, 0.0001);

    $wide = TextLayout::layout(['x' => 5, 'y' => 0, 'width' => 20, 'height' => 12, 'text' => 'ABCD', 'align' => 'right'], monoMetrics());
    expect($wide['font_size'])->toEqualWithDelta(10.0, 0.0001)
        ->and($wide['lines'][0]['x'])->toEqualWithDelta(5.0, 0.0001);
});

it('setzt mehrere Zeilen mit Zeilenhöhe 1,2 und richtet sie aus', function (): void {
    $layout = TextLayout::layout(['x' => 0, 'y' => 0, 'width' => 100, 'height' => 24, 'text' => "AB\r\nABCD", 'align' => 'left'], monoMetrics());

    expect($layout['font_size'])->toEqualWithDelta(10.0, 0.0001)
        ->and(array_column($layout['lines'], 'text'))->toBe(['AB', 'ABCD'])
        ->and(array_column($layout['lines'], 'x'))->toBe([0.0, 0.0])
        ->and($layout['lines'][1]['baseline'] - $layout['lines'][0]['baseline'])->toEqualWithDelta(12.0, 0.0001);
});

it('nutzt für unbekannte Zeichen die Ersatzbreite', function (): void {
    $layout = TextLayout::layout(['x' => 0, 'y' => 0, 'width' => 100, 'height' => 12, 'text' => '☃', 'align' => 'left'], monoMetrics());

    expect($layout['lines'][0]['width'])->toEqualWithDelta(5.0, 0.0001);
});
