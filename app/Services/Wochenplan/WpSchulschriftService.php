<?php

namespace App\Services\Wochenplan;

use App\Models\Setting;
use FontLib\Font;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Schulausgangsschrift für die Wochenplan-PDFs bereitstellen (Einstellungsseite wp/einstellungen und
 * `php artisan wochenplan:schulschrift`).
 *
 * Die Datei liegt nie im Repository, sondern als `schulausgangsschrift.ttf` (optional `…-fett.ttf`) im
 * Schriftordner der Arbeitsblätter ({@see WpPdfService::schulschriftPfade()}). Zwei Wege:
 * - {@see laden()}: die freie „Playwrite DE SAS“ (TypeTogether, SIL Open Font License) aus dem
 *   Google-Fonts-Repository – URL auf einen Commit festgeschrieben, SHA-256 geprüft;
 * - {@see hochladen()}: eine eigene, lizenzierte SAS-Datei der Schule.
 * Der Schriftname aus der Datei landet im Setting `wochenplan_schulschrift_name` (für Word).
 */
class WpSchulschriftService
{
    public const NAME_SETTING = 'wochenplan_schulschrift_name';

    public const QUELLE_SETTING = 'wochenplan_schulschrift_quelle';

    /** Höchstgröße einer hochgeladenen Schriftdatei (KB). */
    public const MAX_KB = 10240;

    public function ordner(): string
    {
        return rtrim(str_replace('\\', '/', (string) config('arbeitsblaetter.schriften_pfad')), '/');
    }

    public function pfad(bool $fett = false): string
    {
        return $this->ordner().'/'.config($fett ? 'wochenplan.schulschrift.fett' : 'wochenplan.schulschrift.normal',
            $fett ? 'schulausgangsschrift-fett.ttf' : 'schulausgangsschrift.ttf');
    }

    public function vorhanden(): bool
    {
        return is_file($this->pfad());
    }

    /**
     * @return array{vorhanden:bool, name:?string, quelle:?string, fett:bool, groesse:?int, ordner:string, download:array}
     */
    public function stand(): array
    {
        $vorhanden = $this->vorhanden();

        return [
            'vorhanden' => $vorhanden,
            'name' => $vorhanden ? (settings(self::NAME_SETTING) ?: $this->schriftName($this->pfad())) : null,
            'quelle' => $vorhanden ? (settings(self::QUELLE_SETTING) ?: 'eigene') : null,
            'fett' => is_file($this->pfad(true)),
            'groesse' => $vorhanden ? (int) filesize($this->pfad()) : null,
            'ordner' => $this->ordner(),
            'download' => (array) config('wochenplan.schulschrift.download'),
        ];
    }

    /** Name für Word-Dateien: so muss die Schrift auf den Rechnern installiert heißen. */
    public function wordName(): string
    {
        return (string) (settings(self::NAME_SETTING) ?: config('wochenplan.schulschrift.word_name', 'Schulausgangsschrift'));
    }

    /**
     * Freie „Playwrite DE SAS“ laden, Prüfsumme prüfen und als Schulausgangsschrift ablegen.
     * Eine vorhandene eigene Schrift wird ersetzt.
     */
    public function laden(): string
    {
        $quelle = (array) config('wochenplan.schulschrift.download');
        if (empty($quelle['url']) || empty($quelle['sha256'])) {
            throw new RuntimeException('Für die Schulausgangsschrift ist keine Download-Quelle eingerichtet.');
        }

        try {
            $antwort = Http::timeout(60)->withOptions(['allow_redirects' => true])->get($quelle['url']);
        } catch (Throwable $e) {
            throw new RuntimeException('Die Schrift konnte nicht geladen werden: '.$e->getMessage());
        }
        if (! $antwort->successful()) {
            throw new RuntimeException('Die Schrift konnte nicht geladen werden (HTTP '.$antwort->status().').');
        }

        $inhalt = $antwort->body();
        if (! hash_equals(strtolower($quelle['sha256']), hash('sha256', $inhalt))) {
            throw new RuntimeException('Die geladene Datei stimmt nicht mit der erwarteten Prüfsumme überein – sie wurde nicht übernommen.');
        }

        $this->ablegen($inhalt, null);
        $this->einstellen($quelle['name'] ?? $this->schriftName($this->pfad()) ?? 'Schulausgangsschrift', 'playwrite');

        return $quelle['name'] ?? 'Schulausgangsschrift';
    }

    /** Eigene (lizenzierte) Schulausgangsschrift der Schule übernehmen. */
    public function hochladen(UploadedFile $normal, ?UploadedFile $fett = null): string
    {
        $inhalt = (string) file_get_contents($normal->getRealPath());
        $fettInhalt = $fett ? (string) file_get_contents($fett->getRealPath()) : null;
        foreach (array_filter([$inhalt, $fettInhalt], fn ($i) => $i !== null) as $datei) {
            if (! $this->istTrueType($datei)) {
                throw new RuntimeException('Bitte eine TrueType-Schrift (.ttf) hochladen.');
            }
        }

        $this->ablegen($inhalt, $fettInhalt);
        $name = $this->schriftName($this->pfad()) ?? 'Schulausgangsschrift';
        $this->einstellen($name, 'eigene');

        return $name;
    }

    public function entfernen(): void
    {
        foreach ([$this->pfad(), $this->pfad(true)] as $pfad) {
            if (is_file($pfad)) {
                @unlink($pfad);
            }
        }
        $this->einstellen('', '');
    }

    /** Familienname aus der name-Tabelle der Schrift (z. B. „Playwrite DE SAS“). */
    public function schriftName(string $pfad): ?string
    {
        try {
            $font = Font::load($pfad);
            if (! $font) {
                return null;
            }
            $font->parse();
            $name = trim((string) $font->getFontName());
            $font->close();

            return $name !== '' ? $name : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function istTrueType(string $inhalt): bool
    {
        return strlen($inhalt) > 1000 && in_array(substr($inhalt, 0, 4), ["\x00\x01\x00\x00", 'true'], true);
    }

    private function ablegen(string $normal, ?string $fett): void
    {
        $ordner = $this->ordner();
        if ($ordner === '' || (! is_dir($ordner) && ! @mkdir($ordner, 0755, true) && ! is_dir($ordner))) {
            throw new RuntimeException('Der Schriftordner '.$ordner.' kann nicht angelegt werden.');
        }
        if (! $this->istTrueType($normal)) {
            throw new RuntimeException('Die Datei ist keine TrueType-Schrift.');
        }
        if (file_put_contents($this->pfad(), $normal) === false) {
            throw new RuntimeException('Die Schrift kann nicht nach '.$ordner.' geschrieben werden.');
        }
        // ein fetter Schnitt gehört immer zur selben Schrift – alte Datei nie stehen lassen
        if (is_file($this->pfad(true))) {
            @unlink($this->pfad(true));
        }
        if ($fett !== null) {
            file_put_contents($this->pfad(true), $fett);
        }
        $this->domPdfCacheLeeren();
    }

    /** DomPDF merkt sich Schriften unter ihrer Familie – nach einem Wechsel neu einlesen. */
    private function domPdfCacheLeeren(): void
    {
        $cache = (string) config('dompdf.options.font_cache', storage_path('fonts'));
        foreach (glob(rtrim($cache, '/').'/[wW]p[sS]chulschrift*') ?: [] as $datei) {
            @unlink($datei);
        }
        $installiert = rtrim($cache, '/').'/installed-fonts.json';
        if (is_file($installiert)) {
            $liste = json_decode((string) file_get_contents($installiert), true);
            if (is_array($liste) && isset($liste['wpschulschrift'])) {
                unset($liste['wpschulschrift']);
                file_put_contents($installiert, json_encode($liste, JSON_PRETTY_PRINT));
            }
        }
    }

    private function einstellen(string $name, string $quelle): void
    {
        foreach ([self::NAME_SETTING => $name, self::QUELLE_SETTING => $quelle] as $schluessel => $wert) {
            Setting::updateOrCreate(['setting' => $schluessel], [
                'module' => 'Wochenplan',
                'setting_name' => $schluessel,
                'type' => 'hidden',
                'value' => $wert,
            ]);
            Cache::forget('setting_'.$schluessel);
        }
        Cache::forget('settings');
    }
}
