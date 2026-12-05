<?php

/*
|--------------------------------------------------------------------------
| MCP-Server (read-only, nur im Kontext der anfragenden Person)
|--------------------------------------------------------------------------
| Endpoint POST /mcp (routes/ai.php), Logik in app/Mcp und app/Services/Mcp.
| Laufzeit-Einstellungen (an/aus, Tools, Limits, Hinweistext) liegen in der Tabelle
| `settings` (Modul „MCP“) und werden im Reiter settings/MCP gepflegt.
| Name „mcp_server“, weil laravel/mcp die Konfiguration „mcp“ belegt.
*/

return [

    // Nur über HTTPS erreichbar (Tests schalten das gezielt ab)
    'nur_https' => (bool) env('MCP_NUR_HTTPS', true),

    // Optionale Datenbankverbindung mit reinem SELECT-Recht (config/database.php → mcp_lesen).
    // Ist MCP_DB_USERNAME gesetzt, laufen alle Tool-Aufrufe über diese Verbindung.
    'lese_verbindung' => env('MCP_DB_USERNAME') ? 'mcp_lesen' : null,

    // Wählbare Token-Laufzeiten in Minuten (feste Laufzeit, keine Verlängerung)
    'laufzeiten' => [
        60 => '60 Minuten',
        1440 => '1 Tag',
        43200 => '30 Tage',
        129600 => '90 Tage',
        259200 => '180 Tage',
    ],

    // Höchstzahl gleichzeitig gültiger Tokens je Person
    'max_tokens' => 3,

    // Aufbewahrung des Zugriffsprotokolls
    'protokoll_tage' => 90,

    // Antwortgrößen
    'text_max_zeichen' => 20000,
    'datei_text_max_zeichen' => 50000,
    'datei_max_bytes' => 10 * 1024 * 1024,
    'liste_max' => 50,

    // Dateitypen, die datei_lesen ausliefert (Endung => MIME-Typ); alles andere nur als Metadaten
    'dateitypen' => [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'txt' => 'text/plain',
        'md' => 'text/markdown',
        'csv' => 'text/csv',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ],
];
