<?php

namespace App\Models\Umfragen;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UmfrageOption extends Model
{
    protected $table = 'umfrage_optionen';

    public $timestamps = false;

    protected $fillable = ['text', 'sortierung'];

    protected $casts = ['sortierung' => 'integer'];

    public function frage(): BelongsTo
    {
        return $this->belongsTo(UmfrageFrage::class, 'frage_id');
    }
}
