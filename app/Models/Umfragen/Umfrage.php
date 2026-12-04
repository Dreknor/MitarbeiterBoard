<?php

namespace App\Models\Umfragen;

use App\Models\Meeting;
use App\Models\Theme;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Umfrage an einem Thema (Gruppe oder Meeting). Regeln: UmfrageService, Zugriff: UmfragePolicy.
 *
 * @property bool $anonym
 * @property string $namen_sichtbar      alle|ersteller (nur namentliche Umfragen)
 * @property string $ergebnisse_sichtbar sofort|nach_antwort|nach_ende
 */
class Umfrage extends Model
{
    protected $table = 'umfragen';

    public const NAMEN_ALLE = 'alle';
    public const NAMEN_ERSTELLER = 'ersteller';

    public const ERGEBNISSE_SOFORT = 'sofort';
    public const ERGEBNISSE_NACH_ANTWORT = 'nach_antwort';
    public const ERGEBNISSE_NACH_ENDE = 'nach_ende';

    /** Ergebnisse anonymer Umfragen erst ab dieser Zahl von Teilnahmen. */
    public const MINDEST_ANTWORTEN = 3;

    public const NAMEN_OPTIONEN = [
        self::NAMEN_ALLE => 'Alle Teilnehmenden sehen, wer wie geantwortet hat',
        self::NAMEN_ERSTELLER => 'Nur ich (Ersteller:in) sehe die Namen',
    ];

    public const ERGEBNISSE_OPTIONEN = [
        self::ERGEBNISSE_NACH_ANTWORT => 'nach der eigenen Antwort',
        self::ERGEBNISSE_SOFORT => 'sofort für alle',
        self::ERGEBNISSE_NACH_ENDE => 'erst nach dem Ende',
    ];

    protected $fillable = [
        'theme_id', 'meeting_id', 'titel', 'beschreibung', 'anonym', 'namen_sichtbar',
        'ergebnisse_sichtbar', 'start_at', 'ende_at', 'created_by',
    ];

    protected $casts = [
        'anonym' => 'boolean',
        'start_at' => 'datetime',
        'ende_at' => 'datetime',
        'beendet_at' => 'datetime',
        'start_gemeldet_at' => 'datetime',
        'vorab_erinnert_at' => 'datetime',
        'erinnert_at' => 'datetime',
        'version' => 'integer',
        'ausgewertet' => 'integer',
        'texte_geaendert_at' => 'datetime',
    ];

    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class);
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function ersteller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function texteGeaendertVon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'texte_geaendert_von')->withTrashed();
    }

    public function fragen(): HasMany
    {
        return $this->hasMany(UmfrageFrage::class)->orderBy('sortierung')->orderBy('id');
    }

    public function antworten(): HasMany
    {
        return $this->hasMany(UmfrageAntwort::class);
    }

    /** Personen, die teilgenommen haben (ohne Bezug zu ihren Antworten bei anonymen Umfragen). */
    public function teilnehmende(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'umfrage_teilnahmen')->withPivot('beantwortet_at');
    }

    /* ---------------- Status ---------------- */

    public function hatBegonnen(): bool
    {
        return $this->start_at !== null && $this->start_at->lessThanOrEqualTo(now());
    }

    public function istBeendet(): bool
    {
        return $this->beendet_at !== null || ($this->ende_at !== null && $this->ende_at->lessThanOrEqualTo(now()));
    }

    public function laeuft(): bool
    {
        return $this->hatBegonnen() && ! $this->istBeendet();
    }

    /** geplant|laeuft|beendet */
    public function status(): string
    {
        if ($this->istBeendet()) {
            return 'beendet';
        }

        return $this->hatBegonnen() ? 'laeuft' : 'geplant';
    }

    public function statusLabel(): string
    {
        return ['geplant' => 'Geplant', 'laeuft' => 'Läuft', 'beendet' => 'Beendet'][$this->status()];
    }

    /** Tatsächliches Ende (manuell oder geplant) */
    public function endeZeitpunkt(): ?\Carbon\CarbonInterface
    {
        return $this->beendet_at ?? $this->ende_at;
    }

    public function modusLabel(): string
    {
        return $this->anonym ? 'Anonym' : 'Namentlich';
    }

    public function scopeLaufend(Builder $query): Builder
    {
        return $query->where('start_at', '<=', now())
            ->whereNull('beendet_at')
            ->where(fn (Builder $q) => $q->whereNull('ende_at')->orWhere('ende_at', '>', now()));
    }

    /**
     * Vorfilter in SQL: Umfragen an Themen eigener Gruppen oder an Themen von Meetings,
     * an denen die Person teilnimmt. Die genaue Prüfung macht UmfrageService::darfTeilnehmen().
     */
    public function scopeFuerPerson(Builder $query, User $user): Builder
    {
        $groupIds = $user->groups_rel()->pluck('groups.id')->all();
        $meetingIds = Meeting::query()->visibleTo($user)->pluck('id')->all();

        return $query->where(function (Builder $q) use ($groupIds, $meetingIds, $user) {
            $q->where('created_by', $user->id)
                ->orWhereHas('theme', function (Builder $t) use ($groupIds, $meetingIds) {
                    $t->whereIn('group_id', $groupIds ?: [0])
                        ->orWhereHas('meetings', fn (Builder $m) => $m->whereIn('meetings.id', $meetingIds ?: [0]));
                });
        });
    }
}
