<?php

return [
    // Schulausgangsschrift (SAS) für die Formatvorlage „Schulanfang“. Die Schrift ist lizenzpflichtig und liegt
    // nie im Repository: die Schule legt ihre TrueType-Datei(en) unter diesen Namen in
    // config('arbeitsblaetter.schriften_pfad') (php artisan arbeitsblaetter:schriften --von=…).
    // Fehlt die Datei, wird serifenlos gesetzt. Word-Dateien nennen die Schrift mit `word_name` –
    // so muss sie auf den Rechnern installiert heißen.
    'schulschrift' => [
        'normal' => 'schulausgangsschrift.ttf',
        'fett' => 'schulausgangsschrift-fett.ttf',
        'word_name' => env('WP_SCHULSCHRIFT_NAME', 'Schulausgangsschrift'),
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

