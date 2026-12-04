<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Room extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['name', 'room_number', 'indiware_shortname', 'feed_token', 'feed_expires_at', 'bookable'];

    /** @var array<string, array{typ: ?string, bis: int}> A/B-Woche je Montag (kurzer Prozess-Cache) */
    protected static array $wochenTypen = [];

    /** Heutige Buchungen (je Instanz, für Frei/Belegt und nächste Belegung) */
    protected ?Collection $heuteGeladen = null;

    protected $casts = [
        'feed_expires_at' => 'datetime',
        'bookable' => 'boolean',
    ];

    public function bookings(){
        return $this->hasMany(RoomBooking::class, 'room_id');
    }

    public function hasBooking($weekday, $time, $week = null, $date = null){

        $bookings = Cache::remember('bookings_'.$this->name, 6, function (){
           return $this->bookings;
        });

        // VP-Stornierungen für dieses Datum vorab aus der gecachten Collection filtern
        $vpCancellations = $date
            ? $bookings->filter(fn($b) => $b->cancelled && $b->source === 'indiware_vp'
                && $b->booking_date && $b->booking_date->isSameDay($date))
            : collect();

        $booking = $bookings->filter(function ($booking) use ($weekday, $time, $week, $date, $vpCancellations){

            // Stornierte Buchungen nie als "belegt" werten
            if ($booking->cancelled) {
                return false;
            }

            // Wenn Datum angegeben ist, prüfe individuelle Buchungen
            if ($date && !$booking->is_recurring && $booking->booking_date) {
                if (!$booking->booking_date->isSameDay($date)) {
                    return false;
                }
            } elseif ($booking->weekday != $weekday) {
                return false;
            }

            $start = Carbon::parse($booking->start);
            $end = Carbon::parse($booking->end);

            if (Carbon::parse($time)->betweenIncluded($start, $end) && Carbon::parse($time) != $end) {
                // Prüfe Woche für wiederkehrende Buchungen
                if ($booking->is_recurring && ($booking->week == null || $week == $booking->week)) {
                    // Bei konkretem Datum: Prüfen ob VP diese Stunde storniert hat
                    if ($date && $vpCancellations->isNotEmpty()) {
                        $isCancelledByVp = $vpCancellations->first(function ($c) use ($start, $end) {
                            return Carbon::parse($c->start)->eq($start) && Carbon::parse($c->end)->eq($end);
                        });
                        if ($isCancelledByVp) {
                            return false;
                        }
                    }
                    return true;
                }
                // Individuelle Buchungen
                if (!$booking->is_recurring) {
                    return true;
                }
            }

            return false;
        });

        return $booking->first();
    }

    /**
     * Prüft, ob eine neue Buchung mit einer bestehenden kollidiert, und liefert die erste Kollision.
     *
     * Mit Datum (Einzeltermin): Einzeltermine des Tages und wiederkehrende Buchungen des Wochentags,
     * die in der A/B-Woche des Datums stattfinden ($week, sonst laut Vertretungsplan; unbekannte
     * Woche → A- und B-Buchungen zählen). VP-Stornierungen geben den Raum frei – wie in der Raumsuche.
     *
     * Ohne Datum (wiederkehrende Buchung): wiederkehrende Buchungen des Wochentags – „jede Woche“
     * ($week = null) kollidiert mit A-, B- und wöchentlichen Buchungen – sowie künftige manuelle
     * Einzeltermine an diesem Wochentag in einer passenden Woche.
     *
     * $ohneIds: Buchungen, die bewusst nicht zählen (überschriebener Serientermin, bestehende Überlagerungen).
     */
    public function hasBookingCollision($start, $end, $weekday = null, $date = null, $week = null, $excludeBookingId = null, array $ohneIds = [])
    {
        $von = Carbon::parse($start)->format('H:i');
        $bis = Carbon::parse($end)->format('H:i');
        $week = in_array($week, ['A', 'B'], true) ? $week : null;

        $ueberschneidet = fn (RoomBooking $b) => $von < self::uhrzeit($b->end) && $bis > self::uhrzeit($b->start);

        if ($date) {
            $datum = Carbon::parse($date)->startOfDay();

            return $this->buchungenAm($datum, $week ?? self::wochenTypAm($datum), $excludeBookingId)
                ->reject(fn (RoomBooking $b) => in_array($b->id, $ohneIds))
                ->first($ueberschneidet);
        }

        $wiederkehrend = $this->bookings()
            ->where('id', '!=', $excludeBookingId ?? 0)
            ->where('cancelled', false)
            ->where('is_recurring', true)
            ->where('weekday', $weekday)
            ->when($ohneIds !== [], fn ($q) => $q->whereNotIn('id', $ohneIds))
            ->when($week !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('week')->orWhere('week', $week)))
            ->get()
            ->sortBy(fn (RoomBooking $b) => self::uhrzeit($b->start))
            ->first($ueberschneidet);

        if ($wiederkehrend) {
            return $wiederkehrend;
        }

        // Künftige Einzeltermine an diesem Wochentag (VP-Einträge sind kurzfristig und werden übersteuert)
        return $this->bookings()
            ->where('id', '!=', $excludeBookingId ?? 0)
            ->where('cancelled', false)
            ->where('is_recurring', false)
            ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', 'indiware_vp'))
            ->when($ohneIds !== [], fn ($q) => $q->whereNotIn('id', $ohneIds))
            ->whereDate('booking_date', '>=', Carbon::today()->toDateString())
            ->orderBy('booking_date')
            ->get()
            ->filter(fn (RoomBooking $b) => $b->booking_date && $b->booking_date->dayOfWeek == $weekday)
            ->filter(function (RoomBooking $b) use ($week) {
                $typ = $week === null ? null : self::wochenTypAm($b->booking_date);

                return $week === null || $typ === null || $typ === $week;
            })
            ->first($ueberschneidet);
    }

    /**
     * Künftige Einzeltermine, die eine wiederkehrende Buchung schon jetzt überlagern
     * (z. B. „für dieses Datum überschrieben“). Beim Bearbeiten der Serie dürfen sie nicht blockieren.
     *
     * @return int[]
     */
    public function ueberlagerndeEinzeltermine(RoomBooking $serie): array
    {
        if (!$serie->is_recurring) {
            return [];
        }

        $von = self::uhrzeit($serie->start);
        $bis = self::uhrzeit($serie->end);

        return $this->bookings()
            ->where('is_recurring', false)
            ->where('cancelled', false)
            ->whereDate('booking_date', '>=', Carbon::today()->toDateString())
            ->get()
            ->filter(fn (RoomBooking $b) => $b->booking_date && $b->booking_date->dayOfWeek == $serie->weekday)
            ->filter(fn (RoomBooking $b) => $von < self::uhrzeit($b->end) && $bis > self::uhrzeit($b->start))
            ->filter(function (RoomBooking $b) use ($serie) {
                $typ = $serie->week === null ? null : self::wochenTypAm($b->booking_date);

                return $serie->week === null || $typ === null || $typ === $serie->week;
            })
            ->pluck('id')
            ->all();
    }

    /**
     * Aktive Buchungen, die an einem Datum stattfinden (nach Startzeit sortiert):
     * Einzeltermine des Tages und wiederkehrende Buchungen inkl. A/B-Woche
     * (unbekannte Woche → beide Wochen), ohne stornierte und ohne vom Vertretungsplan freigegebene.
     */
    public function buchungenAm(Carbon $datum, ?string $wochenTyp = null, $excludeBookingId = null): Collection
    {
        $datum = $datum->copy()->startOfDay();

        $buchungen = $this->bookings()
            ->where('id', '!=', $excludeBookingId ?? 0)
            ->where(function ($q) use ($datum) {
                $q->where(fn ($e) => $e->where('is_recurring', false)->whereDate('booking_date', $datum->toDateString()))
                    ->orWhere(fn ($w) => $w->where('is_recurring', true)->where('weekday', $datum->dayOfWeek));
            })
            ->get();

        $stornos = $buchungen->filter(fn (RoomBooking $b) => $b->cancelled && $b->source === 'indiware_vp');

        return $buchungen
            ->reject(fn (RoomBooking $b) => $b->cancelled)
            ->filter(fn (RoomBooking $b) => !$b->is_recurring || $wochenTyp === null
                || $b->week === null || $b->week === $wochenTyp)
            ->reject(fn (RoomBooking $b) => $b->is_recurring && $stornos->contains(
                fn (RoomBooking $s) => self::uhrzeit($s->start) === self::uhrzeit($b->start)
                    && self::uhrzeit($s->end) === self::uhrzeit($b->end)
            ))
            ->sortBy(fn (RoomBooking $b) => self::uhrzeit($b->start))
            ->values();
    }

    /** A/B-Woche eines Datums laut Vertretungsplan (null = nicht hinterlegt), je Anfrage zwischengespeichert. */
    public static function wochenTypAm(Carbon $datum): ?string
    {
        $montag = $datum->copy()->startOfWeek()->toDateString();

        // Kurz zwischenspeichern: in einer Anfrage oft gebraucht, in langlebigen Workern nicht veralten lassen
        $eintrag = self::$wochenTypen[$montag] ?? null;
        if ($eintrag === null || $eintrag['bis'] < time()) {
            $eintrag = self::$wochenTypen[$montag] = [
                'typ' => VertretungsplanWeek::query()->whereDate('week', $montag)->value('type'),
                'bis' => time() + 60,
            ];
        }

        return $eintrag['typ'];
    }

    /** Zwischenspeicher leeren (Tests, nach VP-Import). */
    public static function wochenTypenVergessen(): void
    {
        self::$wochenTypen = [];
    }

    protected static function uhrzeit($wert): string
    {
        return Carbon::parse($wert)->format('H:i');
    }

    /** Heute gerade aktive Buchung (null = Raum ist frei). */
    public function aktuelleBuchung(): ?RoomBooking
    {
        $jetzt = Carbon::now()->format('H:i');

        return $this->heutigeBuchungen()
            ->first(fn (RoomBooking $b) => self::uhrzeit($b->start) <= $jetzt && $jetzt < self::uhrzeit($b->end));
    }

    public function availability() : Attribute
    {
        return new Attribute(get: fn () => $this->aktuelleBuchung() === null);
    }

    /** Nächste Buchung, die heute noch beginnt (null = heute nichts mehr). */
    public function nextBooking(): ?RoomBooking
    {
        $jetzt = Carbon::now()->format('H:i');

        return $this->heutigeBuchungen()
            ->first(fn (RoomBooking $b) => self::uhrzeit($b->start) > $jetzt);
    }

    protected function heutigeBuchungen(): Collection
    {
        if ($this->heuteGeladen === null) {
            $heute = Carbon::today();
            $this->heuteGeladen = $this->buchungenAm($heute, self::wochenTypAm($heute));
        }

        return $this->heuteGeladen;
    }

    /**
     * Generates and persists a new feed token. Optionally set an expiry DateTime.
     */
    public function generateFeedToken(?\DateTimeInterface $expiresAt = null)
    {
        $this->feed_token = Str::random(48);
        $this->feed_expires_at = $expiresAt ? Carbon::instance($expiresAt) : null;
        $this->save();
        return $this->feed_token;
    }

    /**
     * Invalidates the current feed token.
     */
    public function revokeFeedToken()
    {
        $this->feed_token = null;
        $this->feed_expires_at = null;
        $this->save();
    }

    /**
     * Returns the public feed URL for this room (if token exists).
     */
    public function getFeedUrlAttribute()
    {
        if (!$this->feed_token) return null;
        return url('/rooms/'.$this->id.'/calendar/'.$this->feed_token.'.ics');
    }

}
