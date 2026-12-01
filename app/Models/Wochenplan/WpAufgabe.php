<?php

namespace App\Models\Wochenplan;

use App\Models\PaedDiaryTask;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WpAufgabe extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'wp_aufgaben';

    /**
     * Schnellauswahl für das optionale Aufgaben-Symbol (Arbeitsform/Material). Alle Zeichen haben eine
     * Strichzeichnung in {@see WpFach::emojiToSvgDataUri()}, damit DomPDF sie drucken kann.
     */
    public const SYMBOLE = [
        '✏️' => 'schreiben',
        '📖' => 'lesen',
        '📄' => 'Arbeitsblatt',
        '📒' => 'Heft',
        '✂️' => 'ausschneiden',
        '🎨' => 'malen',
        '🔢' => 'rechnen',
        '👂' => 'zuhören',
        '🗣️' => 'sprechen',
        '👥' => 'mit Partner',
        '🧩' => 'Lernspiel',
        '💻' => 'Computer/Tablet',
        '⭐' => 'Stern',
    ];

    protected $fillable = [
        'wp_plan_fach_id', 'aufgabe', 'symbol', 'dauer', 'niveau', 'link', 'freiwillig', 'freiarbeit', 'sort_order',
        'synced_from_id', 'angepasst', 'paed_diary_task_id',
    ];

    protected $casts = [
        'niveau' => 'integer',
        'sort_order' => 'integer',
        'angepasst' => 'boolean',
        'freiwillig' => 'boolean',
        'freiarbeit' => 'boolean',
        'synced_from_id' => 'integer',
        'paed_diary_task_id' => 'integer',
        'wp_plan_fach_id' => 'integer',
    ];

    /** Pflicht- und freiwillige Aufgaben (ohne Empfehlungen für die Freiarbeit). */
    public function scopeArbeitsauftraege($query)
    {
        return $query->where('freiarbeit', false);
    }

    public function planFach()
    {
        return $this->belongsTo(WpPlanFach::class, 'wp_plan_fach_id');
    }

    public function syncedFrom()
    {
        return $this->belongsTo(self::class, 'synced_from_id');
    }

    public function paedDiaryTask()
    {
        return $this->belongsTo(PaedDiaryTask::class, 'paed_diary_task_id');
    }

    public function statusEintraege()
    {
        return $this->hasMany(WpAufgabeStatus::class, 'wp_aufgabe_id');
    }

    /** Leeres Symbol → null, sonst getrimmt (höchstens 40 Zeichen, validiert im Request). */
    public static function symbolBereinigen(?string $symbol): ?string
    {
        $symbol = trim((string) $symbol);

        return $symbol === '' ? null : mb_substr($symbol, 0, 40);
    }

    /**
     * Symbol für DomPDF: bekannte Emojis als einfarbige Zeichnung, sonst als Text.
     * Statisch, damit auch die Beispiel-Aufgaben der Formatvorlagen-Vorschau (stdClass) es nutzen können.
     */
    public static function symbolAlsPdfHtml(?string $symbol, int $groesse = 18): string
    {
        $symbol = trim((string) $symbol);

        return $symbol === '' ? '' : WpFach::zeichenAlsPdfHtml($symbol, null, $groesse);
    }

    public function isSynced(): bool
    {
        return $this->synced_from_id !== null && ! $this->angepasst;
    }
}
