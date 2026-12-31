/**
 * Produkt-Designer (moonshine-product-designer): Editor im Browser, ohne Framework.
 *
 * Hängt sich an [data-product-designer] im Bestellformular, liest die Konfiguration aus
 * [data-product-designer-config], speichert Gestaltungen über die JSON-Schnittstelle und
 * setzt die Gestaltung in das Feld „design“. Maße in mm, Ursprung links oben im Endformat.
 *
 * Das Textlayout entspricht Support/TextLayout.php (Text füllt den Rahmen, Zeilenhöhe 1,2,
 * ohne Unterschneidung und Ligaturen), damit Vorschau und Druckdaten übereinstimmen.
 */

const SVG_NS = 'http://www.w3.org/2000/svg';
const LINE_HEIGHT = 1.2;
const HISTORY_LIMIT = 50;
const SAVE_DELAY = 1200;
const BLACK = '#000000';

/* ---------- Hilfen ---------- */

function h(tag, attributes = {}, children = []) {
    const element = document.createElement(tag);

    for (const [key, value] of Object.entries(attributes)) {
        if (value === false || value === null || value === undefined) {
            continue;
        }

        if (key === 'text') {
            element.textContent = value;
        } else if (key === 'className') {
            element.className = value;
        } else {
            element.setAttribute(key, value === true ? '' : String(value));
        }
    }

    for (const child of [].concat(children)) {
        if (child !== null && child !== undefined && child !== false) {
            element.append(child);
        }
    }

    return element;
}

function s(tag, attributes = {}) {
    const element = document.createElementNS(SVG_NS, tag);

    for (const [key, value] of Object.entries(attributes)) {
        if (value !== null && value !== undefined) {
            element.setAttribute(key, String(value));
        }
    }

    return element;
}

/* Eigene Linien-Icons (24er Raster, Strichstärke über CSS). */
const ICONS = {
    undo: 'M9 14 4 9l5-5M4 9h10.5a5.5 5.5 0 0 1 0 11H11',
    redo: 'm15 14 5-5-5-5M20 9H9.5a5.5 5.5 0 0 0 0 11H13',
    text: 'M5 6V4h14v2M12 4v16M9 20h6',
    upload: 'M12 15V4M7.5 8.5 12 4l4.5 4.5M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3',
    image: 'M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1ZM4 16l4.5-4.5 4 4L15 13l5 5M15.5 8.5h.01',
    symbol: 'm12 3.5 2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9Z',
    trash: 'M4.5 7h15M10 11v6M14 11v6M6 7l1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-12M9 7V4.5h6V7',
    forward: 'M8 8V5a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1h-3M4 9h11a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1Z',
    backward: 'M16 16v3a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1h3M9 4h10a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z',
    align_left: 'M4 6h16M4 10h10M4 14h16M4 18h10',
    align_center: 'M4 6h16M7 10h10M4 14h16M7 18h10',
    align_right: 'M4 6h16M10 10h10M4 14h16M10 18h10',
    bold: 'M7 4h6a4 4 0 0 1 0 8H7ZM7 12h7a4 4 0 0 1 0 8H7Z',
    italic: 'M10 4h8M6 20h8M14 4l-4 16',
    zoom_in: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14ZM20 20l-4-4M11 8v6M8 11h6',
    zoom_out: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14ZM20 20l-4-4M8 11h6',
    check: 'm5 12.5 4.5 4.5L19 7.5',
    close: 'M6 6l12 12M18 6 6 18',
};

function icon(name) {
    const svg = s('svg', { viewBox: '0 0 24 24', class: 'mpd-glyph', 'aria-hidden': 'true', focusable: 'false' });
    svg.append(s('path', { d: ICONS[name] }));

    return svg;
}

function t(labels, key, replace = {}) {
    let text = labels[key] ?? key;

    for (const [name, value] of Object.entries(replace)) {
        text = text.replaceAll(':' + name, String(value));
    }

    return text;
}

function round(value) {
    return Math.round(value * 100) / 100;
}

function clone(value) {
    return JSON.parse(JSON.stringify(value));
}

let uid = 0;

function nextId(prefix) {
    uid += 1;

    return `mpd-${prefix}-${uid}`;
}

/* ---------- Textlayout (wie TextLayout.php) ---------- */

export function variantKey(bold, italic) {
    return `${bold ? '700' : '400'}-${italic ? 'italic' : 'normal'}`;
}

export function resolveVariant(font, bold, italic) {
    const available = Object.keys(font?.variants ?? {});

    for (const [b, i] of [[bold, italic], [bold, false], [false, italic], [false, false]]) {
        const key = variantKey(b, i);

        if (available.includes(key)) {
            return key;
        }
    }

    return available[0] ?? '400-normal';
}

export function layoutText(element, metrics) {
    const lines = String(element.text ?? '').replace(/\r\n?/g, '\n').split('\n');
    const upm = Math.max(1, metrics.upm);
    const widthsEm = lines.map((line) => {
        let units = 0;

        for (const char of line) {
            units += metrics.advances[char.codePointAt(0)] ?? metrics.fallback;
        }

        return units / upm;
    });

    let fontSize = element.height / (lines.length * LINE_HEIGHT);
    const widest = Math.max(...widthsEm);

    if (widest > 0) {
        fontSize = Math.min(fontSize, element.width / widest);
    }

    const top = element.y + (element.height - lines.length * LINE_HEIGHT * fontSize) / 2;
    const shift = ((metrics.ascender + metrics.descender) / 2 / upm) * fontSize;

    return {
        fontSize,
        lines: lines.map((text, index) => {
            const width = widthsEm[index] * fontSize;
            const x = element.align === 'left'
                ? element.x
                : element.align === 'right' ? element.x + element.width - width : element.x + (element.width - width) / 2;

            return { text, x, baseline: top + (index + 0.5) * LINE_HEIGHT * fontSize + shift, width };
        }),
    };
}

/* ---------- Editor ---------- */

class Designer {
    constructor(root, form, config) {
        this.root = root;
        this.form = form;
        this.config = config;
        this.labels = config.labels ?? {};
        this.features = config.features ?? {};
        this.fonts = Object.fromEntries((config.fonts ?? []).map((font) => [font.key, font]));
        this.symbols = Object.fromEntries((config.symbols ?? []).map((symbol) => [symbol.id, symbol]));
        this.designInput = form.querySelector('[data-product-designer-design]');
        this.csrf = form.querySelector('input[name="_token"]')?.value ?? '';

        this.sizeId = config.sizes[0]?.id ?? null;
        this.side = 'front';
        this.document = { sides: { front: { background: this.defaultBackground(), elements: [] } } };
        this.selected = null;
        this.designId = null;
        this.dirty = false;
        this.saving = null;
        this.saveTimer = null;
        this.undoStack = [];
        this.redoStack = [];
        this.assets = {};
        this.drag = null;

        if (config.design) {
            this.sizeId = config.design.size_id ?? this.sizeId;
            this.document = clone(config.design.document);
            // Bestellte Gestaltung: als neue Gestaltung weiterbearbeiten.
            this.designId = config.design.locked ? null : config.design.id;
            this.dirty = Boolean(config.design.locked);
        }

        this.build();
        this.loadFonts().then(() => this.render());
        this.render();
        this.updateDesignInput();

        // Schmale Bildschirme: Band gleich größer zeigen, seitlich scrollbar.
        if (this.root.clientWidth > 0 && this.root.clientWidth < 640) {
            this.setZoom(2);
        }

        if (this.dirty) {
            this.scheduleSave();
        }
    }

    /* ----- Daten ----- */

    get size() {
        return this.config.sizes.find((size) => size.id === this.sizeId) ?? this.config.sizes[0];
    }

    get page() {
        if (!this.document.sides[this.side]) {
            this.document.sides[this.side] = { background: this.defaultBackground(), elements: [] };
        }

        return this.document.sides[this.side];
    }

    get element() {
        return this.selected === null ? null : this.page.elements[this.selected] ?? null;
    }

    defaultBackground() {
        return this.features.colors ? (this.config.palette[0] ?? null) : null;
    }

    colors() {
        return this.config.palette ?? [];
    }

    textColors() {
        const palette = this.colors();

        return palette.length > 0 ? palette : [BLACK];
    }

    logoCount() {
        const ids = new Set();

        for (const side of Object.values(this.document.sides)) {
            for (const element of side.elements ?? []) {
                if (element.type === 'logo') {
                    ids.add(element.asset);
                }
            }
        }

        return ids.size;
    }

    snapshot() {
        return JSON.stringify({ sizeId: this.sizeId, document: this.document });
    }

    restore(snapshot) {
        const data = JSON.parse(snapshot);
        this.sizeId = data.sizeId;
        this.document = data.document;
        this.selected = null;
    }

    /** Vor jeder Änderung aufrufen (Rückgängig). */
    checkpoint() {
        this.undoStack.push(this.snapshot());

        if (this.undoStack.length > HISTORY_LIMIT) {
            this.undoStack.shift();
        }

        this.redoStack = [];
    }

    changed() {
        this.dirty = true;
        this.render();
        this.scheduleSave();
    }

    undo() {
        if (this.undoStack.length === 0) {
            return;
        }

        this.redoStack.push(this.snapshot());
        this.restore(this.undoStack.pop());
        this.changed();
    }

    redo() {
        if (this.redoStack.length === 0) {
            return;
        }

        this.undoStack.push(this.snapshot());
        this.restore(this.redoStack.pop());
        this.changed();
    }

    /* ----- Schriften ----- */

    fontFamily(key, variant) {
        return `mpd-${key}-${variant}`;
    }

    async loadFonts() {
        if (!('FontFace' in window)) {
            return;
        }

        const loads = [];

        for (const font of Object.values(this.fonts)) {
            for (const [variant, data] of Object.entries(font.variants)) {
                const face = new FontFace(this.fontFamily(font.key, variant), `url(${data.url}) format("truetype")`);
                document.fonts.add(face);
                loads.push(face.load().catch(() => null));
            }
        }

        await Promise.all(loads);
    }

    /* ----- Aufbau ----- */

    build() {
        const L = this.labels;
        this.root.replaceChildren();
        this.root.classList.add('mpd');

        this.status = h('p', { className: 'mpd-status', role: 'status', 'aria-live': 'polite' });
        this.errorBox = h('div', { className: 'mpd-errors', role: 'alert', hidden: true });
        this.cartHint = this.config.design?.from_cart ? h('p', { className: 'mpd-hint', text: L.editing_cart }) : null;

        // Werkzeugleiste: Seite, Größe, Zoom, Status, Rückgängig
        this.sideButtons = {};
        const sides = h('div', { className: 'mpd-segmented', role: 'group', 'aria-label': L.sides });

        for (const side of ['front', 'back']) {
            const button = h('button', { type: 'button', className: 'mpd-segment', text: L.side_names?.[side] ?? side });
            button.addEventListener('click', () => {
                this.side = side;
                this.selected = null;
                this.render();
            });
            this.sideButtons[side] = button;
            sides.append(button);
        }

        sides.hidden = !this.features.back;

        this.sizeButtons = {};
        const sizes = h('div', { className: 'mpd-segmented', role: 'group', 'aria-label': L.size });

        for (const size of this.config.sizes) {
            const button = h('button', { type: 'button', className: 'mpd-segment', text: size.name });
            button.addEventListener('click', () => {
                if (this.sizeId === size.id) {
                    return;
                }

                this.checkpoint();
                this.sizeId = size.id;
                this.changed();
            });
            this.sizeButtons[size.id] = button;
            sizes.append(button);
        }

        sizes.hidden = this.config.sizes.length < 2;

        this.zoomOutButton = this.iconButton('zoom_out', L.zoom_out, () => this.setZoom(this.zoom - 1));
        this.zoomInButton = this.iconButton('zoom_in', L.zoom_in, () => this.setZoom(this.zoom + 1));
        this.undoButton = this.iconButton('undo', L.undo, () => this.undo());
        this.redoButton = this.iconButton('redo', L.redo, () => this.redo());

        const bar = h('div', { className: 'mpd-bar' }, [
            h('div', { className: 'mpd-bar__group' }, [sides, sizes]),
            h('div', { className: 'mpd-bar__group mpd-bar__group--end' }, [
                this.status,
                h('div', { className: 'mpd-iconset' }, [this.zoomOutButton, this.zoomInButton]),
                h('div', { className: 'mpd-iconset' }, [this.undoButton, this.redoButton]),
            ]),
        ]);

        // Zeichenfläche auf der Werkbank
        this.svg = s('svg', { class: 'mpd-canvas', role: 'img', tabindex: '0' });
        this.svg.addEventListener('pointerdown', (event) => this.onPointerDown(event));
        this.svg.addEventListener('pointermove', (event) => this.onPointerMove(event));
        this.svg.addEventListener('pointerup', (event) => this.onPointerUp(event));
        this.svg.addEventListener('pointercancel', (event) => this.onPointerUp(event));
        this.svg.addEventListener('keydown', (event) => this.onKeyDown(event));
        this.scroller = h('div', { className: 'mpd-scroller' }, [this.svg]);
        this.emptyHint = h('p', { className: 'mpd-empty', text: L.start });
        this.caption = h('p', { className: 'mpd-caption' });
        const stage = h('div', { className: 'mpd-stage' }, [this.scroller, this.emptyHint, this.caption]);

        // Unter dem Band: Hinzufügen | Elemente und Auswahl
        this.tools = h('section', { className: 'mpd-panel mpd-panel--tools', 'aria-label': L.tools });
        this.layers = h('div', { className: 'mpd-layers-wrap' });
        this.properties = h('div', { className: 'mpd-properties' });
        const inspector = h('section', { className: 'mpd-panel mpd-panel--inspector', 'aria-label': L.elements }, [
            h('h3', { className: 'mpd-heading', text: L.elements }),
            this.layers,
            this.properties,
        ]);

        this.root.append(...[
            bar,
            stage,
            this.errorBox,
            this.cartHint,
            h('div', { className: 'mpd-workspace' }, [this.tools, inspector]),
            this.shortcuts(),
        ].filter(Boolean));

        this.zoom = 1;
        this.zoomOutButton.disabled = true;
        this.buildTools();

        // Vor dem Absenden speichern.
        this.form.addEventListener('submit', (event) => this.onSubmit(event));
        window.addEventListener('beforeunload', (event) => {
            if (this.dirty) {
                event.preventDefault();
            }
        });
    }

    iconButton(name, label, handler, className = 'mpd-icon') {
        const button = h('button', { type: 'button', className, 'aria-label': label, title: label }, [icon(name)]);
        button.addEventListener('click', handler);

        return button;
    }

    /** Tastenkürzel zum Aufklappen statt als Fließtext. */
    shortcuts() {
        const L = this.labels;
        const keys = (...names) => names.map((name) => h('kbd', { text: name }));
        const rows = [
            [keys('←', '→', '↑', '↓'), L.shortcut_move],
            [[...keys(L.key_shift), ' + ', ...keys('←', '→')], L.shortcut_move_fast],
            [keys(L.key_delete), L.delete],
            [[...keys(L.key_ctrl), ' + ', ...keys('Z')], L.undo],
            [[...keys(L.key_ctrl), ' + ', ...keys('Y')], L.redo],
            [keys('Esc'), L.deselect],
        ];

        return h('details', { className: 'mpd-shortcuts' }, [
            h('summary', { text: L.shortcuts }),
            h('dl', {}, rows.flatMap(([combo, text]) => [h('dt', {}, combo), h('dd', { text })])),
        ]);
    }

    setZoom(level) {
        const zoom = Math.max(1, Math.min(3, level));

        if (zoom === this.zoom) {
            return;
        }

        const center = (this.scroller.scrollLeft + this.scroller.clientWidth / 2) / this.scroller.scrollWidth;
        this.zoom = zoom;
        this.svg.style.width = `${zoom * 100}%`;
        this.root.classList.toggle('mpd--zoomed', zoom > 1);
        this.scroller.scrollLeft = center * this.scroller.scrollWidth - this.scroller.clientWidth / 2;
        this.zoomOutButton.disabled = zoom === 1;
        this.zoomInButton.disabled = zoom === 3;
    }

    buildTools() {
        const L = this.labels;
        const children = [h('h3', { className: 'mpd-heading', text: L.tools })];
        const tiles = h('div', { className: 'mpd-tiles' });

        if (this.features.text) {
            const button = h('button', { type: 'button', className: 'mpd-tile' }, [icon('text'), h('span', { text: L.add_text })]);
            button.addEventListener('click', () => this.addText());
            tiles.append(button);
        }

        if (this.features.logos && this.config.max_logos > 0) {
            const input = h('input', { type: 'file', id: nextId('logo'), accept: '.png,.jpg,.jpeg,.svg,image/png,image/jpeg,image/svg+xml', className: 'mpd-file' });
            const rights = h('input', { type: 'checkbox', id: nextId('rights') });
            this.rightsInput = rights;
            this.uploadStatus = h('p', { className: 'mpd-help', 'aria-live': 'polite' });
            this.logoTile = h('label', { className: 'mpd-tile mpd-tile--drop', for: input.id }, [icon('upload'), h('span', { text: L.add_logo }), input]);

            const take = (file) => {
                if (!file || input.disabled) {
                    return;
                }

                // Erst die Rechte bestätigen lassen, statt die Datei umsonst hochzuladen.
                if (!rights.checked) {
                    this.uploadStatus.textContent = L.rights_first;
                    this.uploadStatus.classList.add('mpd-help--error');
                    rights.focus();

                    return;
                }

                this.upload(file, true).finally(() => {
                    input.value = '';
                });
            };

            input.addEventListener('change', () => take(input.files?.[0]));
            this.logoTile.addEventListener('dragover', (event) => {
                event.preventDefault();
                this.logoTile.classList.add('is-over');
            });
            this.logoTile.addEventListener('dragleave', () => this.logoTile.classList.remove('is-over'));
            this.logoTile.addEventListener('drop', (event) => {
                event.preventDefault();
                this.logoTile.classList.remove('is-over');
                take(event.dataTransfer?.files?.[0]);
            });
            rights.addEventListener('change', () => {
                this.uploadStatus.textContent = '';
                this.uploadStatus.classList.remove('mpd-help--error');
            });
            tiles.append(this.logoTile);
            children.push(tiles, h('div', { className: 'mpd-upload' }, [
                h('label', { className: 'mpd-check', for: rights.id }, [rights, h('span', { text: L.rights })]),
                h('p', { className: 'mpd-help', text: t(L, 'upload_hint', { max: this.config.max_upload_mb, logos: this.config.max_logos }) }),
                this.uploadStatus,
            ]));
        } else {
            children.push(tiles);
        }

        if (this.features.symbols && (this.config.symbols ?? []).length > 0) {
            const grid = h('div', { className: 'mpd-symbols', role: 'group', 'aria-label': L.symbols });

            for (const symbol of this.config.symbols) {
                const button = h('button', { type: 'button', className: 'mpd-symbol', title: symbol.name, 'aria-label': `${L.add_symbol}: ${symbol.name}` });
                button.append(this.symbolSvg(symbol, 'currentColor'));
                button.addEventListener('click', () => this.addSymbol(symbol.id));
                grid.append(button);
            }

            children.push(h('h4', { className: 'mpd-subheading', text: L.symbols }), grid);
        }

        if (this.features.colors) {
            this.backgroundSwatches = h('div', { className: 'mpd-swatches', role: 'radiogroup', 'aria-label': L.background });
            children.push(h('h4', { className: 'mpd-subheading', text: L.background }), this.backgroundSwatches);
        }

        this.tools.replaceChildren(...children);
    }

    /* ----- Elemente anlegen ----- */

    addText() {
        const size = this.size;
        const font = Object.keys(this.fonts)[0];

        if (!font) {
            return;
        }

        this.checkpoint();
        const width = round(size.width_mm * 0.5);
        const height = round(size.height_mm * 0.6);
        this.page.elements.push({
            type: 'text', x: round((size.width_mm - width) / 2), y: round((size.height_mm - height) / 2), width, height, rotation: 0,
            text: this.labels.default_text, font, color: this.textColors()[0] === this.page.background ? (this.textColors()[1] ?? BLACK) : this.textColors()[0],
            bold: false, italic: false, align: 'center',
        });
        this.selected = this.page.elements.length - 1;
        this.changed();
        this.focusProperty('text');
    }

    addSymbol(id) {
        const size = this.size;
        const edge = round(size.height_mm * 0.7);
        this.checkpoint();
        this.page.elements.push({
            type: 'symbol', symbol: id, x: round((size.width_mm - edge) / 2), y: round((size.height_mm - edge) / 2), width: edge, height: edge, rotation: 0,
            color: this.textColors()[0] === this.page.background ? (this.textColors()[1] ?? BLACK) : this.textColors()[0],
        });
        this.selected = this.page.elements.length - 1;
        this.changed();
    }

    async upload(file, rights) {
        const L = this.labels;
        const data = new FormData();
        data.append('product_id', this.config.product_id);
        data.append('file', file);
        data.append('rights', rights ? '1' : '');

        this.uploadStatus.classList.remove('mpd-help--error');
        this.uploadStatus.textContent = t(L, 'uploading', { percent: 0 });

        const response = await new Promise((resolve) => {
            const request = new XMLHttpRequest();
            request.open('POST', this.config.urls.logos);
            request.setRequestHeader('Accept', 'application/json');
            request.setRequestHeader('X-CSRF-TOKEN', this.csrf);
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            request.upload.addEventListener('progress', (event) => {
                if (event.lengthComputable) {
                    this.uploadStatus.textContent = t(L, 'uploading', { percent: Math.round((event.loaded / event.total) * 100) });
                }
            });
            request.addEventListener('load', () => resolve({ status: request.status, body: safeJson(request.responseText) }));
            request.addEventListener('error', () => resolve({ status: 0, body: {} }));
            request.send(data);
        });

        if (response.status !== 201) {
            this.uploadStatus.textContent = '';
            this.showErrors(response.body);

            return;
        }

        this.uploadStatus.textContent = '';
        this.clearErrors();
        const asset = response.body;
        const ratio = await imageRatio(asset);
        this.assets[asset.id] = asset;

        const size = this.size;
        let height = size.height_mm * 0.8;
        let width = height * ratio;

        if (width > size.width_mm * 0.8) {
            width = size.width_mm * 0.8;
            height = width / ratio;
        }

        this.checkpoint();
        this.page.elements.push({ type: 'logo', asset: asset.id, x: round((size.width_mm - width) / 2), y: round((size.height_mm - height) / 2), width: round(width), height: round(height), rotation: 0 });
        this.selected = this.page.elements.length - 1;
        this.changed();
    }

    /* ----- Zeichnen ----- */

    render() {
        const L = this.labels;
        const size = this.size;
        const pad = Math.max(2, size.height_mm * 0.15);

        for (const [id, button] of Object.entries(this.sizeButtons)) {
            button.setAttribute('aria-pressed', String(Number(id) === this.sizeId));
        }

        for (const [side, button] of Object.entries(this.sideButtons)) {
            button.setAttribute('aria-pressed', String(side === this.side));
        }

        this.undoButton.disabled = this.undoStack.length === 0;
        this.redoButton.disabled = this.redoStack.length === 0;
        this.emptyHint.hidden = this.page.elements.length > 0;
        this.caption.textContent = t(L, 'caption', { side: L.side_names?.[this.side] ?? this.side, width: size.width_mm, height: size.height_mm });

        if (this.logoTile) {
            const full = this.logoCount() >= this.config.max_logos;
            this.logoTile.classList.toggle('is-disabled', full);
            this.logoTile.querySelector('input').disabled = full;
            this.logoTile.title = full ? t(L, 'logos_full', { max: this.config.max_logos }) : '';
        }

        this.svg.setAttribute('viewBox', `${-pad} ${-pad} ${size.width_mm + 2 * pad} ${size.height_mm + 2 * pad}`);
        this.svg.setAttribute('aria-label', t(L, 'canvas', { side: L.side_names?.[this.side] ?? this.side }));
        this.svg.replaceChildren();

        const clipId = nextId('clip');
        const defs = s('defs');
        const clip = s('clipPath', { id: clipId });
        clip.append(s('rect', { x: 0, y: 0, width: size.width_mm, height: size.height_mm, rx: size.corner_radius_mm }));
        defs.append(clip);
        this.svg.append(defs);

        const page = s('g', { 'clip-path': `url(#${clipId})` });
        page.append(s('rect', { x: 0, y: 0, width: size.width_mm, height: size.height_mm, fill: this.page.background ?? '#ffffff', class: 'mpd-background' }));

        this.page.elements.forEach((element, index) => {
            const node = this.renderElement(element);

            if (node) {
                node.dataset.index = String(index);
                node.classList.add('mpd-element');
                page.append(node);
            }
        });

        this.svg.append(page);
        this.svg.append(s('rect', { x: 0, y: 0, width: size.width_mm, height: size.height_mm, rx: size.corner_radius_mm, class: 'mpd-outline' }));

        if (size.margin_mm > 0) {
            this.svg.append(s('rect', {
                x: size.margin_mm, y: size.margin_mm, width: size.width_mm - 2 * size.margin_mm, height: size.height_mm - 2 * size.margin_mm, class: 'mpd-safe',
            }));
        }

        this.renderSelection();
        this.renderBackground();
        this.renderLayers();
        this.renderProperties();
    }

    renderElement(element) {
        let node = null;

        if (element.type === 'text') {
            node = this.renderText(element);
        } else if (element.type === 'logo') {
            node = s('image', { x: element.x, y: element.y, width: element.width, height: element.height, preserveAspectRatio: 'xMidYMid meet', href: this.assetUrl(element.asset) });
        } else if (element.type === 'symbol') {
            const symbol = this.symbols[element.symbol];

            if (symbol) {
                node = this.symbolSvg(symbol, element.color ?? BLACK);
                node.setAttribute('x', element.x);
                node.setAttribute('y', element.y);
                node.setAttribute('width', element.width);
                node.setAttribute('height', element.height);
            }
        }

        if (!node) {
            return null;
        }

        const group = s('g');
        const rotation = Number(element.rotation ?? 0);

        if (rotation !== 0) {
            group.setAttribute('transform', `rotate(${rotation} ${element.x + element.width / 2} ${element.y + element.height / 2})`);
        }

        // Unsichtbare Trefferfläche für Auswahl und Ziehen.
        group.append(node, s('rect', { x: element.x, y: element.y, width: element.width, height: element.height, class: 'mpd-hit' }));

        return group;
    }

    renderText(element) {
        const font = this.fonts[element.font];

        if (!font) {
            return null;
        }

        const variant = resolveVariant(font, element.bold, element.italic);
        const metrics = font.variants[variant];
        const layout = layoutText(element, metrics);
        const group = s('g', { fill: element.color ?? BLACK, class: 'mpd-text' });

        for (const line of layout.lines) {
            const text = s('text', { x: line.x, y: line.baseline, 'font-size': layout.fontSize, 'font-family': this.fontFamily(font.key, variant) });
            text.textContent = line.text;
            group.append(text);
        }

        return group;
    }

    symbolSvg(symbol, color) {
        const parsed = new DOMParser().parseFromString(symbol.svg, 'image/svg+xml').documentElement;
        const svg = s('svg', { viewBox: parsed.getAttribute('viewBox') || `0 0 ${parsed.getAttribute('width') || 24} ${parsed.getAttribute('height') || 24}`, preserveAspectRatio: 'xMidYMid meet', fill: color, overflow: 'visible' });

        for (const child of Array.from(parsed.childNodes)) {
            svg.append(document.importNode(child, true));
        }

        return svg;
    }

    assetUrl(id) {
        return this.assets[id]?.url ?? this.config.urls.logos + '/' + id;
    }

    renderSelection() {
        const element = this.element;

        if (!element) {
            return;
        }

        const L = this.labels;
        const unit = this.pixelSize();
        const handle = 10 * unit;
        const rotation = Number(element.rotation ?? 0);
        const group = s('g', { class: 'mpd-selection' });

        if (rotation !== 0) {
            group.setAttribute('transform', `rotate(${rotation} ${element.x + element.width / 2} ${element.y + element.height / 2})`);
        }

        group.append(s('rect', { x: element.x, y: element.y, width: element.width, height: element.height, class: 'mpd-frame', 'stroke-width': 1.5 * unit }));

        const resize = s('rect', {
            x: element.x + element.width - handle / 2, y: element.y + element.height - handle / 2, width: handle, height: handle,
            class: 'mpd-handle mpd-handle--resize', 'data-handle': 'resize', 'stroke-width': unit,
        });
        resize.append(titleNode(L.resize));

        const rotate = s('circle', {
            cx: element.x + element.width / 2, cy: element.y - 3 * handle, r: handle / 2,
            class: 'mpd-handle mpd-handle--rotate', 'data-handle': 'rotate', 'stroke-width': unit,
        });
        rotate.append(titleNode(L.rotate));

        group.append(
            s('line', { x1: element.x + element.width / 2, y1: element.y, x2: element.x + element.width / 2, y2: element.y - 2.5 * handle, class: 'mpd-frame', 'stroke-width': unit }),
            resize,
            rotate,
        );
        this.svg.append(group);
    }

    renderBackground() {
        if (!this.backgroundSwatches) {
            return;
        }

        this.backgroundSwatches.replaceChildren(...this.swatches(this.colors(), this.page.background, (color) => {
            this.checkpoint();
            this.page.background = color;
            this.changed();
        }, this.labels.background, this.config.free_color));
    }

    elementLabel(element) {
        const L = this.labels;

        if (element.type === 'text') {
            return t(L, 'element_text', { text: String(element.text).replace(/\s+/g, ' ').slice(0, 30) });
        }

        return element.type === 'logo' ? L.element_logo : `${L.element_symbol}: ${this.symbols[element.symbol]?.name ?? ''}`;
    }

    renderLayers() {
        const L = this.labels;

        if (this.page.elements.length === 0) {
            this.layers.replaceChildren(h('p', { className: 'mpd-help', text: L.empty }));

            return;
        }

        const list = h('ol', { className: 'mpd-layers' });

        this.page.elements.forEach((element, index) => {
            const kind = element.type === 'text' ? 'text' : element.type === 'logo' ? 'image' : 'symbol';
            const button = h('button', { type: 'button', className: 'mpd-layer', 'aria-pressed': String(index === this.selected) }, [
                icon(kind),
                h('span', { text: this.elementLabel(element) }),
            ]);
            button.addEventListener('click', () => {
                this.selected = index === this.selected ? null : index;
                this.render();
                this.svg.focus({ preventScroll: true });
            });
            list.prepend(h('li', {}, [button]));
        });

        this.layers.replaceChildren(list);
    }

    renderProperties() {
        const L = this.labels;
        const element = this.element;

        if (!element) {
            this.properties.replaceChildren();
            this.properties.hidden = true;

            return;
        }

        this.properties.hidden = false;
        const update = (changes, live = false) => {
            if (!live) {
                this.checkpoint();
            }

            Object.assign(element, changes);
            this.changed();
        };

        const done = h('button', { type: 'button', className: 'mpd-link', text: L.deselect });
        done.addEventListener('click', () => {
            this.selected = null;
            this.render();
        });
        const children = [h('div', { className: 'mpd-properties__head' }, [h('h4', { className: 'mpd-subheading', text: L.properties }), done])];

        if (element.type === 'text') {
            const textarea = h('textarea', { id: nextId('text'), className: 'mpd-input', rows: 2, maxlength: this.config.limits?.max_text_length ?? 200, 'data-property': 'text' });
            textarea.value = element.text;
            textarea.addEventListener('focus', () => this.checkpoint());
            textarea.addEventListener('input', () => {
                element.text = textarea.value;
                this.dirty = true;
                this.renderCanvasOnly();
                this.scheduleSave();
            });
            textarea.addEventListener('change', () => this.renderLayers());
            children.push(h('label', { className: 'mpd-field', for: textarea.id }, [h('span', { text: L.text }), textarea]));

            // Schrift, Fett, Kursiv in einer Zeile
            const fontSelect = h('select', { id: nextId('font'), className: 'mpd-select' });

            for (const font of Object.values(this.fonts)) {
                fontSelect.append(h('option', { value: font.key, text: font.name, selected: font.key === element.font }));
            }

            fontSelect.addEventListener('change', () => update({ font: fontSelect.value }));

            const font = this.fonts[element.font];
            const styles = h('div', { className: 'mpd-iconset', role: 'group', 'aria-label': `${L.bold} / ${L.italic}` });

            for (const [key, bold] of [['bold', true], ['italic', false]]) {
                const possible = Object.keys(font?.variants ?? {}).some((variant) => (bold ? variant.startsWith('700') : variant.endsWith('italic')));
                const button = this.iconButton(key, possible ? L[key] : `${L[key]} – ${L.not_available}`, () => update({ [key]: !element[key] }), 'mpd-icon mpd-toggle');
                button.setAttribute('aria-pressed', String(Boolean(element[key])));
                button.disabled = !possible;
                styles.append(button);
            }

            children.push(h('div', { className: 'mpd-field' }, [
                h('label', { for: fontSelect.id, text: L.font }),
                h('div', { className: 'mpd-inline' }, [fontSelect, styles]),
            ]));

            const align = h('div', { className: 'mpd-iconset', role: 'group', 'aria-label': L.align });

            for (const value of ['left', 'center', 'right']) {
                const button = this.iconButton('align_' + value, L['align_' + value], () => update({ align: value }), 'mpd-icon mpd-toggle');
                button.setAttribute('aria-pressed', String((element.align ?? 'center') === value));
                align.append(button);
            }

            children.push(h('div', { className: 'mpd-field' }, [h('span', { text: L.align }), align]));
        }

        if (element.type === 'text' || element.type === 'symbol') {
            children.push(h('div', { className: 'mpd-field' }, [
                h('span', { text: L.color }),
                h('div', { className: 'mpd-swatches', role: 'radiogroup', 'aria-label': L.color }, this.swatches(this.textColors(), element.color ?? BLACK, (color) => update({ color }), L.color, this.config.free_color)),
            ]));
        }

        if (element.type === 'logo') {
            const asset = this.assets[element.asset];

            if (asset?.width && asset.mime !== 'image/svg+xml') {
                const dpi = Math.round(asset.width / (element.width / 25.4));

                if (dpi < 300) {
                    children.push(h('p', { className: 'mpd-warning', text: t(L, 'low_resolution', { dpi }) }));
                }
            }
        }

        // Drehung: Regler mit Zahlenfeld, live auf der Fläche
        const value = Math.round(element.rotation ?? 0);
        const slider = h('input', { type: 'range', id: nextId('rotation'), className: 'mpd-range', min: -180, max: 180, step: 1, value: Math.max(-180, Math.min(180, value)) });
        const number = h('input', { type: 'number', className: 'mpd-input mpd-input--short', min: -360, max: 360, step: 1, value, 'aria-label': L.rotation });
        let started = false;
        const live = (degrees) => {
            if (!started) {
                this.checkpoint();
                started = true;
            }

            element.rotation = degrees;
            this.dirty = true;
            this.renderCanvasOnly();
            this.scheduleSave();
        };
        slider.addEventListener('input', () => {
            number.value = slider.value;
            live(Number(slider.value));
        });
        slider.addEventListener('change', () => {
            started = false;
        });
        number.addEventListener('change', () => {
            const degrees = Math.max(-360, Math.min(360, Math.round(Number(number.value) || 0)));
            number.value = String(degrees);
            slider.value = String(Math.max(-180, Math.min(180, degrees)));
            live(degrees);
            started = false;
        });
        children.push(h('div', { className: 'mpd-field' }, [
            h('label', { for: slider.id, text: L.rotation }),
            h('div', { className: 'mpd-inline' }, [slider, number]),
        ]));

        const order = h('div', { className: 'mpd-iconset' }, [
            this.iconButton('forward', L.forward, () => this.move(1)),
            this.iconButton('backward', L.backward, () => this.move(-1)),
        ]);
        order.children[0].disabled = this.selected >= this.page.elements.length - 1;
        order.children[1].disabled = this.selected <= 0;
        const remove = h('button', { type: 'button', className: 'mpd-button mpd-button--danger' }, [icon('trash'), h('span', { text: L.delete })]);
        remove.addEventListener('click', () => this.remove());
        children.push(h('div', { className: 'mpd-actions' }, [order, remove]));

        this.properties.replaceChildren(...children);
    }

    /** Nur die Fläche neu zeichnen (Eingabe im Textfeld behält den Fokus). */
    renderCanvasOnly() {
        const properties = this.renderProperties;
        const layers = this.renderLayers;
        this.renderProperties = () => {};
        this.renderLayers = () => {};
        this.render();
        this.renderProperties = properties;
        this.renderLayers = layers;
    }

    swatches(colors, current, onPick, label, free) {
        const nodes = colors.map((color) => {
            const button = h('button', {
                type: 'button', role: 'radio', className: 'mpd-swatch', 'aria-checked': String(color.toLowerCase() === String(current ?? '').toLowerCase()),
                'aria-label': `${label} ${color}`, title: color, 'data-color': color,
            });
            button.style.backgroundColor = color;
            button.addEventListener('click', () => onPick(color));

            return button;
        });

        if (free) {
            const input = h('input', { type: 'color', className: 'mpd-color', 'aria-label': label, value: current ?? BLACK });
            input.addEventListener('change', () => onPick(input.value));
            nodes.push(input);
        }

        return nodes;
    }

    focusProperty(name) {
        const field = this.properties.querySelector(`[data-property="${name}"]`);

        if (field) {
            field.focus();
            field.select?.();
        }
    }

    move(direction) {
        const target = this.selected + direction;
        const elements = this.page.elements;

        if (this.selected === null || target < 0 || target >= elements.length) {
            return;
        }

        this.checkpoint();
        [elements[this.selected], elements[target]] = [elements[target], elements[this.selected]];
        this.selected = target;
        this.changed();
    }

    remove() {
        if (this.selected === null) {
            return;
        }

        this.checkpoint();
        this.page.elements.splice(this.selected, 1);
        this.selected = null;
        this.changed();
        this.svg.focus();
    }

    /* ----- Zeiger und Tastatur ----- */

    pixelSize() {
        const box = this.svg.viewBox.baseVal;
        const width = this.svg.getBoundingClientRect().width || 1;

        return box && box.width ? box.width / width : 0.1;
    }

    point(event) {
        const matrix = this.svg.getScreenCTM();

        if (!matrix) {
            return { x: 0, y: 0 };
        }

        const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(matrix.inverse());

        return { x: point.x, y: point.y };
    }

    onPointerDown(event) {
        const handle = event.target.closest?.('[data-handle]');
        const node = event.target.closest?.('.mpd-element');
        const point = this.point(event);

        if (handle && this.element) {
            this.startDrag(event, handle.dataset.handle, point);

            return;
        }

        if (node) {
            this.selected = Number(node.dataset.index);
            this.render();
            this.startDrag(event, 'move', point);

            return;
        }

        if (this.selected !== null) {
            this.selected = null;
            this.render();
        }
    }

    startDrag(event, mode, point) {
        event.preventDefault();
        this.svg.setPointerCapture?.(event.pointerId);
        this.drag = { mode, start: point, original: { ...this.element }, before: this.snapshot(), moved: false };
    }

    onPointerMove(event) {
        if (!this.drag || !this.element) {
            return;
        }

        const point = this.point(event);
        const original = this.drag.original;
        const element = this.element;
        const dx = point.x - this.drag.start.x;
        const dy = point.y - this.drag.start.y;

        if (this.drag.mode === 'move') {
            element.x = round(original.x + dx);
            element.y = round(original.y + dy);
        } else if (this.drag.mode === 'resize') {
            // Im gedrehten Rahmen messen.
            const angle = (-(original.rotation ?? 0) * Math.PI) / 180;
            const ldx = dx * Math.cos(angle) - dy * Math.sin(angle);
            const ldy = dx * Math.sin(angle) + dy * Math.cos(angle);
            let width = Math.max(1, original.width + ldx);
            let height = Math.max(1, original.height + ldy);

            if (element.type !== 'text') {
                const scale = Math.max(width / original.width, height / original.height);
                width = original.width * scale;
                height = original.height * scale;
            }

            element.width = round(width);
            element.height = round(height);
        } else if (this.drag.mode === 'rotate') {
            const cx = original.x + original.width / 2;
            const cy = original.y + original.height / 2;
            let angle = (Math.atan2(point.y - cy, point.x - cx) * 180) / Math.PI + 90;
            angle = event.shiftKey ? Math.round(angle / 15) * 15 : Math.round(angle);
            element.rotation = ((angle + 540) % 360) - 180;
        }

        this.drag.moved = true;
        this.renderCanvasOnly();
    }

    onPointerUp(event) {
        if (!this.drag) {
            return;
        }

        this.svg.releasePointerCapture?.(event.pointerId);

        if (this.drag.moved) {
            this.undoStack.push(this.drag.before);
            this.redoStack = [];
            this.drag = null;
            this.changed();
        } else {
            this.drag = null;
        }
    }

    onKeyDown(event) {
        const ctrl = event.ctrlKey || event.metaKey;

        if (ctrl && event.key.toLowerCase() === 'z') {
            event.preventDefault();
            event.shiftKey ? this.redo() : this.undo();

            return;
        }

        if (ctrl && event.key.toLowerCase() === 'y') {
            event.preventDefault();
            this.redo();

            return;
        }

        const element = this.element;

        if (!element) {
            return;
        }

        if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            this.remove();

            return;
        }

        const step = event.shiftKey ? 5 : 0.5;
        const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };

        if (moves[event.key]) {
            event.preventDefault();
            this.checkpoint();
            element.x = round(element.x + moves[event.key][0]);
            element.y = round(element.y + moves[event.key][1]);
            this.changed();
        } else if (event.key === 'Escape') {
            this.selected = null;
            this.render();
        }
    }

    /* ----- Speichern ----- */

    updateDesignInput() {
        if (this.designInput) {
            this.designInput.value = this.designId ?? '';
        }
    }

    scheduleSave() {
        clearTimeout(this.saveTimer);
        this.saveTimer = setTimeout(() => this.save(), SAVE_DELAY);
    }

    async save() {
        clearTimeout(this.saveTimer);

        if (this.saving) {
            await this.saving;

            if (!this.dirty) {
                return true;
            }
        }

        this.saving = this.persist();
        const result = await this.saving;
        this.saving = null;

        return result;
    }

    async persist() {
        const L = this.labels;
        const sent = this.snapshot();
        this.status.textContent = L.saving;
        this.status.dataset.state = 'saving';

        // Nur angesehene, leere Rückseite nicht mitspeichern (sonst entstünde eine leere Druckseite).
        const payload = clone(this.document);
        const back = payload.sides.back;

        if (back && (back.elements ?? []).length === 0 && back.background === payload.sides.front?.background) {
            delete payload.sides.back;
        }

        const body = JSON.stringify({ product_id: this.config.product_id, size_id: this.sizeId, document: payload });
        const url = this.designId ? `${this.config.urls.designs}/${this.designId}` : this.config.urls.designs;
        let response;

        try {
            response = await fetch(url, {
                method: this.designId ? 'PUT' : 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body,
            });
        } catch {
            this.status.textContent = '';
            this.status.dataset.state = '';
            this.showErrors({ message: L.save_error });

            return false;
        }

        const data = safeJson(await response.text());

        if (response.status === 409 || response.status === 404) {
            // Bestellt oder nicht mehr vorhanden: als neue Gestaltung speichern.
            this.designId = null;

            return this.persist();
        }

        if (!response.ok) {
            this.status.textContent = '';
            this.status.dataset.state = '';
            this.showErrors(data);

            return false;
        }

        this.designId = data.id;
        this.updateDesignInput();
        this.dirty = this.snapshot() !== sent;
        this.status.textContent = this.dirty ? L.saving : `${L.saved} · ${t(L, 'number', { number: data.number })}`;
        this.status.dataset.state = this.dirty ? 'saving' : 'saved';
        this.clearErrors();

        if (this.dirty) {
            this.scheduleSave();
        }

        return true;
    }

    async onSubmit(event) {
        if (!this.dirty && this.designId && !this.saving) {
            return;
        }

        event.preventDefault();

        if (await this.save()) {
            this.dirty = false;
            this.form.submit();
        }
    }

    showErrors(data) {
        const messages = [];

        if (data?.errors) {
            for (const list of Object.values(data.errors)) {
                messages.push(...[].concat(list));
            }
        } else if (data?.message) {
            messages.push(data.message);
        }

        this.errorBox.replaceChildren(
            h('p', { text: this.labels.save_error }),
            h('ul', {}, [...new Set(messages)].map((message) => h('li', { text: message }))),
        );
        this.errorBox.hidden = messages.length === 0;
    }

    clearErrors() {
        this.errorBox.hidden = true;
        this.errorBox.replaceChildren();
    }
}

function titleNode(text) {
    const title = s('title');
    title.textContent = text;

    return title;
}

function safeJson(text) {
    try {
        return JSON.parse(text);
    } catch {
        return {};
    }
}

function imageRatio(asset) {
    if (asset.width && asset.height) {
        return Promise.resolve(asset.width / asset.height);
    }

    return new Promise((resolve) => {
        const image = new Image();
        image.addEventListener('load', () => resolve(image.naturalWidth && image.naturalHeight ? image.naturalWidth / image.naturalHeight : 1));
        image.addEventListener('error', () => resolve(1));
        image.src = asset.url;
    });
}

/* ---------- Start ---------- */

function start() {
    for (const root of document.querySelectorAll('[data-product-designer]')) {
        const form = root.closest('form');
        const configNode = form?.querySelector('[data-product-designer-config]');

        if (!form || !configNode || root.dataset.ready) {
            continue;
        }

        root.dataset.ready = '1';
        new Designer(root, form, JSON.parse(configNode.textContent || '{}'));
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
