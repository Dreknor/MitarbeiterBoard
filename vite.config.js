import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

/**
 * Datendateien von pdf.js (JPEG-2000-Decoder OpenJPEG als WebAssembly, ICC-Farbprofile, Standardschriften)
 * mit ausliefern → public/build/pdfjs/. Ohne sie zeichnet pdf.js z. B. JPEG-2000-Bilder in PDFs nicht
 * (Angepasste Arbeitsblätter: Original im Editor, Ausschneiden im Schnellmodus).
 */
function pdfjsDaten() {
    return {
        name: 'pdfjs-daten',
        apply: 'build',
        generateBundle() {
            for (const ordner of ['wasm', 'iccs', 'standard_fonts']) {
                const quelle = join('node_modules', 'pdfjs-dist', ordner);
                for (const datei of readdirSync(quelle)) {
                    this.emitFile({ type: 'asset', fileName: `pdfjs/${ordner}/${datei}`, source: readFileSync(join(quelle, datei)) });
                }
            }
        },
    };
}

export default defineConfig({
    plugins: [
        tailwindcss(),
        pdfjsDaten(),
        laravel({
            input: [
                'resources/css/dashboard.css',
                'resources/js/dashboard.js',
                'resources/css/sidebar.css',
                'resources/js/sidebar.js',
                'resources/css/diagnostics.css',
                'resources/js/diagnostics.js',
                'resources/css/paed-diary.css',
                'resources/css/paed-diary-v2.css',
                'resources/js/paed-diary-v2.js',
                // Pädagogisches Tagebuch – neue Ansicht (parallel zur bisherigen, CSS wird importiert)
                'resources/js/paed-diary-neu.js',
                // Elterngespräche in der bisherigen Schülerakte (nutzt das CSS der neuen Ansicht)
                'resources/js/paed-diary-elterngespraeche.js',
                // Verwaltung der Graduierungssysteme (Design der neuen Ansicht, CSS wird importiert)
                'resources/js/graduierung-verwaltung.js',
                'resources/css/wochenplan.css',
                'resources/js/wochenplan.js',
                'resources/css/rooms.css',
                'resources/css/calendar.css',
                'resources/js/calendar.js',
                'resources/css/hort-planung.css',

                // Personal-Modul (Phase 0)
                'resources/css/personal.css',
                'resources/js/personal.js',

                // Prozesse-Modul (Phase 2)
                'resources/css/procedure.css',
                'resources/js/procedure.js',

                // Meetings-Modul (Tailwind-Migration)
                'resources/css/meetings.css',

                // Themenarchiv (Tailwind-Migration, ersetzt CDN)
                'resources/css/themes-archive.css',
                'resources/js/themes-archive.js',

                // Themen-Modul (Tailwind-Migration)
                'resources/css/themes.css',
                'resources/js/themes.js',

                // Ticketsystem (Tailwind-Migration)
                'resources/css/tickets.css',
                'resources/js/tickets.js',

                // Zeitwirtschaft: Urlaub, Arbeitszeitnachweis, Dienstplan, Terminal
                'resources/css/zeit.css',
                'resources/js/zeit.js',

                // Nachrichten (Gruppen-Seite, Detail, Formular, Lesebestätigungen)
                'resources/css/posts.css',
                'resources/js/posts.js',

                // Abwesenheiten (Übersicht /absences)
                'resources/css/absences.css',

                // Benachrichtigungen (Verlauf, Einstellungen, Tagesübersicht)
                'resources/css/benachrichtigungen.css',

                // Online-Updater
                'resources/css/updater.css',
                'resources/js/updater.js',

                // Benutzerverwaltung: Geburtstags-Import
                'resources/css/users-import.css',

                // Ergebnisboards (Liste, Anlegen, Board-Seite)
                'resources/css/ergebnisboards.css',
                'resources/js/ergebnisboards.js',

                // Umfragen in Themen (Karte auf Themen-/Meeting-Seiten, Teilnahme, Ergebnisse, Editor)
                'resources/css/umfragen.css',
                'resources/js/umfragen.js',

                // Wiki (Startseite, Seite, Editor, Verlauf, Verwaltung)
                'resources/css/wiki.css',
                'resources/js/wiki.js',

                // Angepasste Arbeitsblätter (Bibliothek, Erfassung, Prüf-Editor, Ausgabe, Profile, Einstellungen)
                'resources/css/arbeitsblaetter.css',
                'resources/js/arbeitsblaetter.js',

                // Geführte Touren (<x-tour>, für alle Bereiche)
                'resources/js/tour.js',

                // Klassenraum-Tools (Übersicht + Vollbild-Tools, siehe app/Support/KlassenraumTools.php)
                'resources/css/klassenraum.css',
                'resources/css/klassenraum-tool.css',
                'resources/js/klassenraum/aquarium.js',
                'resources/js/klassenraum/sternenhimmel.js',
                'resources/js/klassenraum/blumenwiese.js',
                'resources/js/klassenraum/zoo.js',
                'resources/js/klassenraum/vulkan.js',
                'resources/js/klassenraum/polarlicht.js',
                'resources/js/klassenraum/timer.js',
                'resources/js/klassenraum/arbeitsphasen.js',
                'resources/js/klassenraum/atemuebung.js',
            ],
            refresh: [
                'resources/views/dashboard/**/*.blade.php',
                'resources/views/layouts/**/*.blade.php',
                'resources/views/diagnostics/**/*.blade.php',
                'app/Http/Controllers/DiagnosticController.php',
                'app/Http/Controllers/DiagnosticAdminController.php',
                'resources/views/paedDiary/**/*.blade.php',
                'resources/views/wochenplan/**/*.blade.php',
                'app/Http/Controllers/Wochenplan/*.php',
                'resources/views/rooms/**/*.blade.php',
                'app/Http/Controllers/RoomController.php',
                'resources/views/calendar/**/*.blade.php',
                'app/Http/Controllers/CalendarController.php',
                'app/Http/Controllers/CalendarAdminController.php',
                'resources/views/personal/hort_planung/**/*.blade.php',
                'app/Http/Controllers/Personal/HortPlanungController.php',
                // Personal-Modul (Phase 0)
                'resources/views/personal/**/*.blade.php',
                'app/Http/Controllers/Personal/*.php',
                // Prozesse-Modul (Phase 2)
                'resources/views/procedure/**/*.blade.php',
                'app/Http/Controllers/ProcedureController.php',
                // Meetings-Modul (Tailwind-Migration)
                'resources/views/meetings/**/*.blade.php',
                'app/Http/Controllers/MeetingController.php',
                'app/Http/Controllers/Meetings/*.php',
                'resources/views/search/global.blade.php',
                // Themenarchiv (Tailwind-Migration)
                'resources/views/themes/archive.blade.php',
                // Themen-Modul (Tailwind-Migration)
                'resources/views/themes/**/*.blade.php',
                'app/Http/Controllers/ThemeController.php',
                // Ticketsystem (Tailwind-Migration)
                'resources/views/ticketsystem/**/*.blade.php',
                'app/Http/Controllers/Ticketsystem/*.php',
                // Online-Updater
                'resources/views/updater/**/*.blade.php',
                // Abwesenheiten
                'resources/views/absences/**/*.blade.php',
                // Zeitwirtschaft
                'app/Services/Personal/Zeit/*.php',
                // Klassenraum-Tools
                'resources/views/klassenraum/**/*.blade.php',
                // Ergebnisboards
                'resources/views/ergebnisboards/**/*.blade.php',
                // Wiki
                'resources/views/wiki/**/*.blade.php',
                // Angepasste Arbeitsblätter
                'resources/views/arbeitsblaetter/**/*.blade.php',
            ],
        }),
    ],
    build: {
        rollupOptions: {
            output: {
                // Assets mit Endung .mjs (pdf.js-Worker über `?url`) als .js ausgeben: nginx kennt .mjs
                // oft nicht und liefert sie ohne Content-Type – mit `nosniff` lädt der Browser das Modul
                // dann nicht („Failed to fetch dynamically imported module …pdf.worker.min-….mjs“).
                assetFileNames: (asset) => {
                    const name = asset.names?.[0] ?? asset.name ?? '';
                    return name.endsWith('.mjs') ? 'assets/[name]-[hash].js' : 'assets/[name]-[hash][extname]';
                },
            },
        },
    },
    server: {
        hmr: {
            host: 'localhost',
        },
    },
});
