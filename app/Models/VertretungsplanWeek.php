<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VertretungsplanWeek extends Model
{
    use HasFactory;

    protected $fillable = ['week', 'type'];

    protected $casts = [
        'week' => 'date'
    ];

    protected static function booted(): void
    {
        // Raumbelegung liest die A/B-Woche zwischengespeichert – nach Änderungen sofort neu laden
        static::saved(fn () => Room::wochenTypenVergessen());
        static::deleted(fn () => Room::wochenTypenVergessen());
    }

    public function getDateAttribute(){
        return $this->week->format('d.m.Y').' - '.$this->week->endOfWeek()->format('d.m.Y');
    }

}
