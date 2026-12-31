# moonshine-product-designer

[English](README.md) | **Deutsch** | [Русский](README.ru.md)

Produkt-Designer für den MoonShine-Shop (`schilinskialexander/moonshine-shop`), MoonShine v5 / Laravel 13: Kunden gestalten Produkte (z. B. bedruckte Armbänder) mit Text, Logos, Farben und Symbolen, bevor sie bestellen.

![moonshine-product-designer: Bildschirmfoto 1](https://raw.githubusercontent.com/SchilinskiAlexander/moonshine-product-designer/main/docs/images/product-designer.png)

![moonshine-product-designer: Bildschirmfoto 2](https://raw.githubusercontent.com/SchilinskiAlexander/moonshine-product-designer/main/docs/images/product-designer-template.png)

## Funktionen

- **Vorlagen** (Admin, Katalog → Designer): Größen in mm (Beschnitt, Sicherheitsabstand, Eckenradius), freigegebene Funktionen je Vorlage (Text, Logos, Grundfarbe/Hintergrund, Symbole, Rückseite), Farbpalette oder freie Farbe, Schriften, höchstens Logos, Uploadgröße.
- **Einsatzort:** Zuordnung der Vorlage zu Produkten (ein Produkt je Vorlage) und Freigabe je Shop. Nur dort ersetzt der Designer das Bestellformular der Produktseite.
- **Symbolbibliothek** (Admin): SVG als Datei oder Code, bereinigt gespeichert.
- **Gestaltungen:** JSON-Dokument je Seite, Eigentümer Kundenkonto oder Gast-Sitzung; Gast-Gestaltungen gehen beim Anmelden ans Konto. Jede Speicherung wird gegen die Vorlage geprüft.
- **Logo-Uploads:** PNG, JPG oder SVG bis zur Grenze der Vorlage, auf privater Disk, Art am Inhalt erkannt, SVG bereinigt, Bestätigung der Nutzungsrechte.
- **Warenkorb:** Ohne gespeicherte Gestaltung kein Warenkorb. Die Position erhält Größe und Gestaltungsnummer als Optionen und `meta.design_id`.
- **Bestellung:** Die Gestaltung wird mit der Bestellposition verknüpft und schreibgeschützt; eine Nachbestellung arbeitet mit einer Kopie.
- **Aufräumen:** `php artisan designer:prune` (täglich 03:30 eingeplant) löscht nicht bestellte Gestaltungen und ungenutzte Uploads nach `retention_days` (Standard 30), außer sie liegen in einem Warenkorb.

## Editor

Der Editor (`resources/editor/designer.js`, ES-Modul ohne Framework, und `designer.css`) wird direkt aus dem Paket ausgeliefert, mit Versionsangabe und CSP-Nonce (`shop_csp_nonce()`); ein Build oder Veröffentlichen ist nicht nötig. Er hängt sich an `[data-product-designer]` der Ansicht `configurator`.

- Größe, Vorder-/Rückseite, Elemente auswählen, verschieben, skalieren und drehen (Maus, Touch, Pfeiltasten), Ebenen, Rückgängig/Wiederholen (Strg+Z / Strg+Y).
- Text mit Schrift, Fett/Kursiv, Ausrichtung und Farbe; Logo-Upload mit Fortschritt und Hinweis bei weniger als 300 dpi; Symbole; Grundfarbe.
- Speichert automatisch (verzögert) und vor dem Absenden; der Warenkorb erhält die Gestaltungsnummer.
- Aus dem Warenkorb führt „Gestaltung bearbeiten“ zur Produktseite mit `?gestaltung={uuid}`. Bestellte Gestaltungen werden als neue Gestaltung weiterbearbeitet.
- Farben über CSS-Variablen anpassbar, z. B. `.mpd { --mpd-accent: #1d1d1b; }`: `--mpd-accent`, `--mpd-accent-contrast`, `--mpd-border`, `--mpd-muted`, `--mpd-surface`, `--mpd-field` (Eingabefelder, Schaltflächen), `--mpd-danger`, `--mpd-danger-bg`, `--mpd-danger-line`, `--mpd-warning`, `--mpd-warning-bg`, `--mpd-radius`.

**Gleiches Textlayout:** Editor und Server setzen Text identisch (Text füllt den Rahmen, Zeilenhöhe 1,2, ohne Unterschneidung) mit den Kennzahlen der mitgelieferten Schriften (`resources/fonts`, SIL OFL 1.1). Vorschau und Druckdaten zeichnet `Support\DesignRenderer`: Text als Pfade, Logos eingebettet, Druck mit Beschnitt.

## Vorschau und Druckdaten

- Warenkorb, Kasse und Bestellansicht zeigen die Vorschau je Seite (`moonshine-shop.line_item_partials`, wird automatisch registriert).
- Admin, Bestellansicht → „Gestaltungen“: Vorschau, Druckdatei je Seite (SVG in mm mit Beschnitt) und ZIP mit allen Druckdateien und Originallogos. Die Routen unter `{moonshine-prefix}/designer/gestaltungen/…` verlangen eine MoonShine-Sitzung.

## Schnittstelle (je Shop, mit dessen Präfix)

| Methode | Pfad | Zweck |
|---|---|---|
| GET | `designer/produkt/{product}` | Editor-Konfiguration der freigegebenen Vorlage |
| POST | `designer/gestaltungen` | Gestaltung anlegen (`product_id`, `size_id`, `document`) |
| GET/PUT | `designer/gestaltungen/{uuid}` | Gestaltung laden/ändern (nur Eigentümer; bestellt → 409) |
| POST | `designer/logos` | Logo hochladen (`product_id`, `file`, `rights`) |
| GET | `designer/logos/{uuid}` | Logo ausliefern (nur Eigentümer) |
| GET | `designer/gestaltungen/{uuid}/vorschau/{side}.svg` | Vorschaubild, `side` = front oder back (nur Eigentümer) |
| GET | `designer/editor/{file}` | Editor-Dateien `designer.js` und `designer.css` |
| GET | `designer/schriften/{font}/{variant}.ttf` | Schriftdatei (nur konfigurierte Schriften) |

Dokument:

```json
{ "sides": { "front": { "background": "#ffffff", "elements": [
  { "type": "text", "x": 10, "y": 4, "width": 80, "height": 8, "rotation": 0, "text": "Sommerfest", "font": "lato", "color": "#1d1d1b", "bold": true, "italic": false, "align": "center" },
  { "type": "logo", "x": 120, "y": 2, "width": 20, "height": 11, "asset": "<uuid>" },
  { "type": "symbol", "x": 150, "y": 3, "width": 9, "height": 9, "symbol": 4, "color": "#c00000" } ] } } }
```

Maße in mm ab der linken oberen Ecke des Endformats.

## Anbindung an den Shop

- `Contracts\ProductConfigurator` → `Support\DesignerConfigurator`
- `Events\CartItemConvertedToOrderItem` → `Listeners\LockOrderedDesign`
- `Contracts\OrderAdminExtension` → `MoonShine\OrderDesignsExtension`
- `moonshine-shop.line_item_partials` → `moonshine-product-designer::line-preview`
- Mit `moonshine-order-files`: `Contracts\ProofGenerator` → `Integrations\DesignProofGenerator` (Korrekturabzug aus den Vorschauen der Gestaltungen)
- Mit `moonshine-quotes`: `Contracts\QuoteLineHook` → `Integrations\DesignQuoteHook` (Angebot erhält eine gesperrte Kopie der Gestaltung; bei der Annahme bekommt der Kunde eine bearbeitbare Kopie, fremde Logo-Uploads werden mitkopiert)
- Personalisierungsfelder (z. B. Korrekturabzug aus `moonshine-product-options`) erscheinen im Designer-Formular über `moonshine-shop::partials.option-fields`.

## Installation

```bash
composer require schilinskialexander/moonshine-product-designer
php artisan migrate
```

### Anpassen (optional)

```bash
php artisan vendor:publish --tag=moonshine-product-designer-config
php artisan vendor:publish --tag=moonshine-product-designer-lang
php artisan vendor:publish --tag=moonshine-product-designer-views
```

Die Disk für Uploads (`disk`) muss privat sein.

## Entwicklung

```bash
composer install
composer test      # Pest
composer lint      # Pint
composer analyse   # Larastan
```

## Verwandte Pakete

| Paket | Zweck | Beziehung |
|---|---|---|
| [moonshine-shop](https://github.com/SchilinskiAlexander/moonshine-shop/blob/main/README.de.md) | Shop: Katalog, Warenkorb, Kasse, Bestellungen, Kundenkonto | erforderlich |
| [moonshine-translatable](https://github.com/SchilinskiAlexander/moonshine-translatable/blob/main/README.de.md) | Übersetzbare Felder, Slugs und Sprachpräfixe | erforderlich |
| [moonshine-order-files](https://github.com/SchilinskiAlexander/moonshine-order-files/blob/main/README.de.md) | Dateien und Korrekturabzüge an Bestellungen | optional |
| [moonshine-quotes](https://github.com/SchilinskiAlexander/moonshine-quotes/blob/main/README.de.md) | PDF-Angebote aus dem Warenkorb | optional |

Alle Pakete sind für MoonShine 5: [Übersicht auf Packagist](https://packagist.org/users/SchilinskiAlexander/packages/).

## Unterstützen

Wenn dir dieses Paket Zeit spart, kannst du dich über [GitHub Sponsors](https://github.com/sponsors/SchilinskiAlexander) bedanken. Ich spare auf einen Segelkatamaran. ⛵

## Lizenz

MIT, siehe [LICENSE](LICENSE).
