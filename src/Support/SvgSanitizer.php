<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Bereinigt SVG-Dateien von Logos und Symbolen: keine Skripte, Ereignis-Attribute,
 * eingebetteten Fremdinhalte oder externen Verweise. DOCTYPE und Entitäten werden
 * abgelehnt (XXE, „Billion Laughs“).
 */
final class SvgSanitizer
{
    /** Elemente, die samt Inhalt entfernt werden. */
    private const array FORBIDDEN_ELEMENTS = ['script', 'foreignobject', 'iframe', 'embed', 'object', 'audio', 'video', 'animate', 'set', 'animatemotion', 'animatetransform', 'handler', 'listener'];

    /**
     * Bereinigtes SVG oder null, wenn die Datei kein lesbares SVG ist.
     */
    public function sanitize(string $svg): ?string
    {
        if ($svg === '' || preg_match('/<!DOCTYPE|<!ENTITY/i', $svg) === 1) {
            return null;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || ! $document->documentElement instanceof DOMElement || mb_strtolower($document->documentElement->localName) !== 'svg') {
            return null;
        }

        $xpath = new DOMXPath($document);
        $remove = [];

        foreach ($xpath->query('//*') ?: [] as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }

            $name = mb_strtolower($element->localName);

            if (\in_array($name, self::FORBIDDEN_ELEMENTS, true)
                || ($name === 'style' && $this->hasExternalReference($element->textContent))) {
                $remove[] = $element;

                continue;
            }

            $this->cleanAttributes($element);
        }

        foreach ($remove as $element) {
            $element->parentNode?->removeChild($element);
        }

        $result = $document->saveXML($document->documentElement);

        return $result === false ? null : $result;
    }

    private function cleanAttributes(DOMElement $element): void
    {
        /** @var list<DOMAttr> $attributes */
        $attributes = iterator_to_array($element->attributes ?? [], false);

        foreach ($attributes as $attribute) {
            $name = mb_strtolower($attribute->localName ?? $attribute->name);
            $value = trim($attribute->value);

            $unsafe = str_starts_with($name, 'on')
                || preg_match('/(java|vb)script:/i', preg_replace('/\s+/', '', $value) ?? $value) === 1
                || ($name === 'href' && ! $this->isLocalReference($value))
                || $this->hasExternalReference($value);

            if ($unsafe) {
                $element->removeAttributeNode($attribute);
            }
        }
    }

    private function isLocalReference(string $value): bool
    {
        return str_starts_with($value, '#') || preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#i', $value) === 1;
    }

    /**
     * url(...) oder @import mit Ziel außerhalb des Dokuments.
     */
    private function hasExternalReference(string $value): bool
    {
        return preg_match('/@import/i', $value) === 1
            || preg_match('/url\s*\(\s*[\'"]?\s*(?!#|data:image\/(png|jpe?g|gif|webp);base64,)/i', $value) === 1;
    }
}
