<?php

namespace App\Models\Umfragen;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UmfrageFrage extends Model
{
    protected $table = 'umfrage_fragen';

    public const TEXT = 'text';
    public const EINFACH = 'einfach';
    public const MEHRFACH = 'mehrfach';
    public const SKALA = 'skala';
    public const JANEIN = 'janein';

    public const TYPEN = [
        self::EINFACH => 'Auswahl (eine Antwort)',
        self::MEHRFACH => 'Auswahl (mehrere Antworten)',
        self::TEXT => 'Freitext',
        self::SKALA => 'Skala 1–5',
        self::JANEIN => 'Ja / Nein / Enthaltung',
    ];

    /** Feste Optionen der Ja/Nein-Frage */
    public const JANEIN_OPTIONEN = ['Ja', 'Nein', 'Enthaltung'];

    public const SKALA_WERTE = [1, 2, 3, 4, 5];

    protected $fillable = ['typ', 'text', 'hinweis', 'pflicht', 'sonstiges', 'skala_min', 'skala_max', 'sortierung'];

    protected $casts = [
        'pflicht' => 'boolean',
        'sonstiges' => 'boolean',
        'sortierung' => 'integer',
        'beantwortet' => 'integer',
    ];

    public function umfrage(): BelongsTo
    {
        return $this->belongsTo(Umfrage::class);
    }

    public function optionen(): HasMany
    {
        return $this->hasMany(UmfrageOption::class, 'frage_id')->orderBy('sortierung')->orderBy('id');
    }

    public function antworten(): HasMany
    {
        return $this->hasMany(UmfrageAntwort::class, 'frage_id');
    }

    public function hatOptionen(): bool
    {
        return in_array($this->typ, [self::EINFACH, self::MEHRFACH, self::JANEIN], true);
    }

    /** „Sonstiges“ ist nur bei frei formulierten Auswahlfragen möglich. */
    public function erlaubtSonstiges(): bool
    {
        return $this->sonstiges && in_array($this->typ, [self::EINFACH, self::MEHRFACH], true);
    }

    public function typLabel(): string
    {
        return self::TYPEN[$this->typ] ?? $this->typ;
    }
}
