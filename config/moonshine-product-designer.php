<?php

declare(strict_types=1);

return [
    // Disk für Logo-Uploads; muss privat sein (nicht unter public/).
    'disk' => 'local',
    'directory' => 'product-designer',

    // Nicht bestellte Gestaltungen und ungenutzte Uploads nach so vielen Tagen löschen (designer:prune, täglich).
    'retention_days' => 30,
    'schedule_prune' => true,

    // Standard für neue Vorlagen.
    'max_upload_mb' => 10,

    // Grenzen je Gestaltung.
    'max_elements_per_side' => 50,
    'max_text_length' => 200,

    /*
     * Schriften, aus denen Vorlagen wählen (Schlüssel => Anzeigename).
     * Nur frei lizenzierte Schriften (z. B. SIL Open Font License); Dateien liefert der Editor aus.
     */
    'fonts' => [
        'lato' => 'Lato',
        'montserrat' => 'Montserrat',
        'oswald' => 'Oswald',
        'open-sans' => 'Open Sans',
        'merriweather' => 'Merriweather',
        'playfair-display' => 'Playfair Display',
        'bebas-neue' => 'Bebas Neue',
        'pacifico' => 'Pacifico',
        'source-sans-3' => 'Source Sans 3',
    ],
];
