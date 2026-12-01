<?php

namespace App\Models\Arbeitsblaetter;

use App\Models\Schueler;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Mit einem Kind gekoppeltes Gerät (iPad) für die Schulbegleitung. Kein Personen-Account:
 * das Gerät weist sich per Cookie-Token aus ({@see \App\Http\Middleware\AbGeraetAuth}).
 * Logik nur in {@see \App\Services\Arbeitsblaetter\AbGeraetService}.
 */
class AbGeraet extends Model
{
    public const COOKIE = 'ab_geraet';

    /** Gültigkeit des QR-Codes zum Koppeln. */
    public const KOPPLUNG_MINUTEN = 15;

    protected $table = 'ab_geraete';

    protected $fillable = [
        'schueler_id', 'gekoppelt_von', 'name', 'kopplung_hash', 'kopplung_bis',
        'token_hash', 'gekoppelt_at', 'zuletzt_genutzt_at', 'geloest_at',
    ];

    protected $hidden = ['kopplung_hash', 'token_hash'];

    protected $casts = [
        'kopplung_bis' => 'datetime',
        'gekoppelt_at' => 'datetime',
        'zuletzt_genutzt_at' => 'datetime',
        'geloest_at' => 'datetime',
    ];

    public function schueler()
    {
        return $this->belongsTo(Schueler::class, 'schueler_id');
    }

    public function verantwortlich()
    {
        return $this->belongsTo(User::class, 'gekoppelt_von');
    }

    public function istGekoppelt(): bool
    {
        return $this->token_hash !== null && $this->geloest_at === null;
    }

    public function wartetAufKopplung(): bool
    {
        return $this->token_hash === null && $this->geloest_at === null && $this->kopplung_bis?->isFuture();
    }
}
