<?php

namespace App\Models\Umfragen;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Eine abgegebene Antwort auf eine Frage.
 *
 * Bewusst ohne Zeitstempel und mit zufälliger UUID v4 (nicht HasUuids – dessen
 * UUID v7 enthält die Uhrzeit): Bei anonymen Umfragen darf weder die Reihenfolge
 * noch der Zeitpunkt eine Zuordnung zur Teilnahme erlauben. `user_id` ist nur bei
 * namentlichen Umfragen gesetzt.
 */
class UmfrageAntwort extends Model
{
    protected $table = 'umfrage_antworten';

    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['umfrage_id', 'frage_id', 'option_id', 'wert', 'sonstiges', 'user_id'];

    protected $casts = ['sonstiges' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (self $antwort) {
            $antwort->id ??= (string) Str::uuid();
        });
    }

    public function frage(): BelongsTo
    {
        return $this->belongsTo(UmfrageFrage::class, 'frage_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(UmfrageOption::class, 'option_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
