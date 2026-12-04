<?php

namespace App\Models\Arbeitsblaetter;

use Illuminate\Database\Eloquent\Model;

/**
 * Eine Begutachtung durch den KI-Gutachter – Grundlage, um Erkennung und Prompt weiterzuentwickeln
 * (`php artisan arbeitsblaetter:gutachten-auswerten`). Aufbewahrung: `arbeitsblaetter.ki.gutachten_log_tage`.
 */
class AbGutachtenLog extends Model
{
    public const UPDATED_AT = null;

    public const KORRIGIERT = 'korrigiert';

    public const OK = 'ok';

    public const VERWORFEN = 'verworfen';

    public const FEHLER = 'fehler';

    protected $table = 'ab_gutachten_log';

    protected $fillable = [
        'blatt_id', 'anbieter', 'erkennung_modell', 'gutachter_modell', 'erkennung_prompt', 'gutachter_prompt', 'seiten',
        'ergebnis', 'befunde_kritisch', 'befunde_wichtig', 'befunde_klein', 'befunde', 'bausteine_vorher', 'bausteine_nachher',
        'struktur_vorher', 'struktur_nachher', 'kosten_cent', 'dauer_ms', 'fehler',
    ];

    protected $casts = [
        'befunde' => 'array',
        'struktur_vorher' => 'array',
        'struktur_nachher' => 'array',
        'kosten_cent' => 'float',
        'seiten' => 'integer',
        'dauer_ms' => 'integer',
    ];

    public function blatt()
    {
        return $this->belongsTo(AngepasstesBlatt::class, 'blatt_id')->withTrashed();
    }

    /** Einträge der letzten `$tage` Tage, optional nur einer Erkennungs-Prompt-Version – Grundlage für Auswertung und Export. */
    public static function zeitraum(int $tage, ?string $prompt = null): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->where('created_at', '>=', now()->subDays(max(1, $tage)))
            ->when($prompt, fn ($q, $p) => $q->where('erkennung_prompt', $p))
            ->orderBy('id');
    }

    /** Eine JSONL-Zeile des Exports (Befehl `arbeitsblaetter:gutachten-auswerten --export` und Download in den Einstellungen). */
    public function exportZeile(bool $mitStruktur = true): string
    {
        $zeile = $this->only(['id', 'blatt_id', 'created_at', 'anbieter', 'erkennung_modell', 'gutachter_modell', 'erkennung_prompt', 'gutachter_prompt',
            'seiten', 'ergebnis', 'befunde', 'bausteine_vorher', 'bausteine_nachher', 'kosten_cent', 'dauer_ms', 'fehler']);
        $zeile['created_at'] = $this->created_at?->toIso8601String();
        if ($mitStruktur) {
            $zeile['struktur_vorher'] = $this->struktur_vorher;
            $zeile['struktur_nachher'] = $this->struktur_nachher;
        }

        return json_encode($zeile, JSON_UNESCAPED_UNICODE)."\n";
    }

    /** Einträge älter als die Aufbewahrungsfrist löschen (tägliche Aufräumaufgabe). */
    public static function bereinigen(): int
    {
        $tage = max(1, (int) config('arbeitsblaetter.ki.gutachten_log_tage', 365));

        return static::where('created_at', '<', now()->subDays($tage))->delete();
    }
}
