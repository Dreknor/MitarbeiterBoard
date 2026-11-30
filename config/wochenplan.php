<?php

return [
    // Schulausgangsschrift (SAS) für die Formatvorlage „Schulanfang“. Die Schriftdatei liegt nie im Repository,
    // sondern unter diesen Namen in config('arbeitsblaetter.schriften_pfad'). Bereitstellen unter
    // wp/einstellungen (oder `php artisan wochenplan:schulschrift`): entweder die freie „Playwrite DE SAS“
    // (SIL Open Font License) laden oder eine eigene, lizenzierte SAS-Datei hochladen. Fehlt die Datei,
    // wird serifenlos gesetzt. Word nennt den Schriftnamen aus der Datei (Setting
    // `wochenplan_schulschrift_name`), sonst `word_name` – so muss die Schrift auf den Rechnern heißen.
    'schulschrift' => [
        'normal' => 'schulausgangsschrift.ttf',
        'fett' => 'schulausgangsschrift-fett.ttf',
        'word_name' => env('WP_SCHULSCHRIFT_NAME', 'Schulausgangsschrift'),

        // Freie Schulausgangsschrift „Playwrite DE SAS“ (TypeTogether, OFL 1.1) aus dem Google-Fonts-Repository –
        // auf einen Commit festgeschrieben und per SHA-256 geprüft.
        'download' => [
            'name' => 'Playwrite DE SAS',
            'url' => 'https://raw.githubusercontent.com/google/fonts/3be84ecb1cb6f259e6766badc72d86fcb28f5232/ofl/playwritedesas/PlaywriteDESAS%5Bwght%5D.ttf',
            'sha256' => '5c66767e8db56ff661215964bd3372e8d87122a7a9259486d500d791fe328065',
            'lizenz_url' => 'https://openfontlicense.org',
            'projekt_url' => 'https://github.com/TypeTogether/Playwrite',
        ],
    ],

    'pdf_attachments' => [
        // Arbeitsblätter beim PDF-Export anhängen (true/false)
        'enabled' => env('WP_PDF_ATTACHMENTS', true),

        // Maximale Gesamtgröße aller Anhänge in MB
        'max_total_size_mb' => 50,

        // Word-zu-PDF Konvertierungsstrategie
        // 'libreoffice' = Nur LibreOffice CLI
        // 'phpword'     = Nur PhpWord → HTML → DomPDF
        // 'auto'        = LibreOffice versuchen, Fallback auf PhpWord
        'word_converter' => env('WP_WORD_CONVERTER', 'auto'),

        // Erlaubte MIME-Types für den Upload
        'allowed_mime_types' => [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'image/jpeg',
            'image/png',
        ],
    ],
];

