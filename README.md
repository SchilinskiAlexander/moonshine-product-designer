# moonshine-product-designer

**English** | [Deutsch](README.de.md) | [Русский](README.ru.md)

Product designer for the MoonShine shop (`schilinskialexander/moonshine-shop`), MoonShine v5 / Laravel 13: customers design products (e.g. printed wristbands) with text, logos, colours and symbols before they order.

![moonshine-product-designer: Screenshot 1](https://raw.githubusercontent.com/SchilinskiAlexander/moonshine-product-designer/main/docs/images/product-designer.png)

![moonshine-product-designer: Screenshot 2](https://raw.githubusercontent.com/SchilinskiAlexander/moonshine-product-designer/main/docs/images/product-designer-template.png)

## Features

- **Templates** (admin, Catalog → Designer): sizes in mm (bleed, safety margin, corner radius), functions enabled per template (text, logos, base colour/background, symbols, back side), colour palette or free colour, fonts, maximum number of logos, upload size.
- **Where it is used:** assignment of the template to products (one product per template) and activation per shop. Only there does the designer replace the order form on the product page.
- **Symbol library** (admin): SVG as a file or code, stored sanitised.
- **Designs:** one JSON document per side, owned by a customer account or a guest session; guest designs move to the account on login. Every save is checked against the template.
- **Logo uploads:** PNG, JPG or SVG up to the template's limit, on a private disk, type detected from the content, SVG sanitised, confirmation of usage rights.
- **Cart:** no cart without a saved design. The line item gets size and design number as options, and `meta.design_id`.
- **Order:** the design is linked to the order line item and made read-only; a reorder works with a copy.
- **Cleanup:** `php artisan designer:prune` (scheduled daily at 03:30) deletes designs that were not ordered and unused uploads after `retention_days` (default 30), unless they are in a cart.

## Editor

The editor (`resources/editor/designer.js`, an ES module without a framework, and `designer.css`) is served directly from the package, with a version parameter and CSP nonce (`shop_csp_nonce()`); no build or publishing is required. It attaches to `[data-product-designer]` of the `configurator` view.

- Size, front/back, select, move, scale and rotate elements (mouse, touch, arrow keys), layers, undo/redo (Ctrl+Z / Ctrl+Y).
- Text with font, bold/italic, alignment and colour; logo upload with progress and a warning below 300 dpi; symbols; base colour.
- Saves automatically (debounced) and before submitting; the cart receives the design number.
- From the cart, “Edit design” leads to the product page with `?gestaltung={uuid}`. Ordered designs are edited further as a new design.
- Colours can be adjusted with CSS variables, e.g. `.mpd { --mpd-accent: #1d1d1b; }`: `--mpd-accent`, `--mpd-accent-contrast`, `--mpd-border`, `--mpd-muted`, `--mpd-surface`, `--mpd-field` (input fields, buttons), `--mpd-danger`, `--mpd-danger-bg`, `--mpd-danger-line`, `--mpd-warning`, `--mpd-warning-bg`, `--mpd-radius`.

**Identical text layout:** editor and server set text identically (text fills the frame, line height 1.2, no kerning) using the metrics of the bundled fonts (`resources/fonts`, SIL OFL 1.1). Preview and print data are drawn by `Support\DesignRenderer`: text as paths, logos embedded, print with bleed.

## Preview and print data

- Cart, checkout and order view show the preview for each side (`moonshine-shop.line_item_partials`, registered automatically).
- Admin, order view → “Designs”: preview, print file per side (SVG in mm with bleed) and a ZIP with all print files and original logos. The routes under `{moonshine-prefix}/designer/gestaltungen/…` require a MoonShine session.

## Interface (per shop, with its prefix)

| Method | Path | Purpose |
|---|---|---|
| GET | `designer/produkt/{product}` | Editor configuration of the enabled template |
| POST | `designer/gestaltungen` | Create a design (`product_id`, `size_id`, `document`) |
| GET/PUT | `designer/gestaltungen/{uuid}` | Load/change a design (owner only; ordered → 409) |
| POST | `designer/logos` | Upload a logo (`product_id`, `file`, `rights`) |
| GET | `designer/logos/{uuid}` | Serve a logo (owner only) |
| GET | `designer/gestaltungen/{uuid}/vorschau/{side}.svg` | Preview image, `side` = front or back (owner only) |
| GET | `designer/editor/{file}` | Editor files `designer.js` and `designer.css` |
| GET | `designer/schriften/{font}/{variant}.ttf` | Font file (configured fonts only) |

Document:

```json
{ "sides": { "front": { "background": "#ffffff", "elements": [
  { "type": "text", "x": 10, "y": 4, "width": 80, "height": 8, "rotation": 0, "text": "Sommerfest", "font": "lato", "color": "#1d1d1b", "bold": true, "italic": false, "align": "center" },
  { "type": "logo", "x": 120, "y": 2, "width": 20, "height": 11, "asset": "<uuid>" },
  { "type": "symbol", "x": 150, "y": 3, "width": 9, "height": 9, "symbol": 4, "color": "#c00000" } ] } } }
```

Dimensions in mm from the top left corner of the trimmed format.

## Integration with the shop

- `Contracts\ProductConfigurator` → `Support\DesignerConfigurator`
- `Events\CartItemConvertedToOrderItem` → `Listeners\LockOrderedDesign`
- `Contracts\OrderAdminExtension` → `MoonShine\OrderDesignsExtension`
- `moonshine-shop.line_item_partials` → `moonshine-product-designer::line-preview`
- With `moonshine-order-files`: `Contracts\ProofGenerator` → `Integrations\DesignProofGenerator` (proof from the previews of the designs)
- With `moonshine-quotes`: `Contracts\QuoteLineHook` → `Integrations\DesignQuoteHook` (the quote gets a locked copy of the design; on acceptance the customer gets an editable copy, third-party logo uploads are copied along)
- Personalisation fields (e.g. proof from `moonshine-product-options`) appear in the designer form via `moonshine-shop::partials.option-fields`.

## Installation

```bash
composer require schilinskialexander/moonshine-product-designer
php artisan migrate
```

### Customisation (optional)

```bash
php artisan vendor:publish --tag=moonshine-product-designer-config
php artisan vendor:publish --tag=moonshine-product-designer-lang
php artisan vendor:publish --tag=moonshine-product-designer-views
```

The disk for uploads (`disk`) must be private.

## Development

```bash
composer install
composer test      # Pest
composer lint      # Pint
composer analyse   # Larastan
```

## Related packages

| Package | Purpose | Relation |
|---|---|---|
| [moonshine-shop](https://github.com/SchilinskiAlexander/moonshine-shop) | Shop for MoonShine: catalogue, cart, checkout, orders, promotions and customer accounts | required |
| [moonshine-translatable](https://github.com/SchilinskiAlexander/moonshine-translatable) | Translatable fields, slugs and locale prefixes for MoonShine | required |
| [moonshine-order-files](https://github.com/SchilinskiAlexander/moonshine-order-files) | Files attached to orders with secure customer downloads | optional |
| [moonshine-quotes](https://github.com/SchilinskiAlexander/moonshine-quotes) | PDF quotes created from the cart, switchable per channel | optional |

All packages target MoonShine 5: [overview on Packagist](https://packagist.org/users/SchilinskiAlexander/packages/).

## Support

If this package saves you time, you can say thank you via [GitHub Sponsors](https://github.com/sponsors/SchilinskiAlexander). I am saving up for a sailing catamaran. ⛵

## License

MIT, see [LICENSE](LICENSE).
