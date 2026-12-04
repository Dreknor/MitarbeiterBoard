<?php

namespace App\Models;

use App\Notifications\ProtokollErstellt;
use App\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Protocol extends Model implements HasMedia, \OwenIt\Auditing\Contracts\Auditable
{
    use HasFactory;
    use InteractsWithMedia;
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;


    protected $fillable = ['theme_id', 'creator_id', 'protocol', 'created_at', 'updated_at'];

    public function setProtocolAttribute($protocol){
        $protocol = str_replace('&amp;', ' und ',$protocol);
        $protocol = str_replace('  ', ' ',$protocol);
        $this->attributes['protocol'] = $protocol;
    }

    /**
     * Hochgeladene Dateien an das Protokoll hängen (Kurzprotokoll, Protokollseite, Bearbeiten, Meetings).
     *
     * @param  array<\Illuminate\Http\UploadedFile>|\Illuminate\Http\UploadedFile|null  $dateien
     */
    public function dateienAnhaengen($dateien): int
    {
        $anzahl = 0;
        foreach (array_filter((array) $dateien) as $datei) {
            if ($datei instanceof \Illuminate\Http\UploadedFile && $datei->isValid()) {
                $this->addMedia($datei)->toMediaCollection();
                $anzahl++;
            }
        }

        return $anzahl;
    }

    /**
     * Ausgewählte Anhänge beim Bearbeiten entfernen – nur eigene Medien dieses Protokolls.
     */
    public function dateienEntfernen($ids): int
    {
        $ids = array_map('intval', array_filter((array) $ids));
        if ($ids === []) {
            return 0;
        }

        $medien = $this->media()->whereIn('id', $ids)->get();
        $medien->each->delete();

        return $medien->count();
    }

    /**
     * Darf die Person das Protokoll noch bearbeiten? Ersteller:in innerhalb der Bearbeitungszeit
     * oder Thema mit "Protokoll änderbar".
     */
    public function bearbeitbarDurch(?User $user): bool
    {
        if (! $user || ! $this->theme || $this->theme->completed) {
            return false;
        }

        if ($this->theme->change_protokoll) {
            return true;
        }

        return (int) $this->creator_id === (int) $user->id
            && $this->created_at
            && $this->created_at->greaterThan(now()->subMinutes((int) config('config.protocols.editableTime', 60)));
    }

    public function getProtocolHtmlAttribute(): string
    {
        return HtmlSanitizer::clean($this->protocol);
    }

    public function ersteller()
    {
        return $this->belongsTo(User::class, 'creator_id')->withDefault([
            'name' => 'System / gelöschter Benutzer',
        ]);
    }

    public function theme()
    {
        return $this->belongsTo(Theme::class, 'theme_id');
    }

    public function isMemory(){
        return ($this->attributes['protocol'] == "Thema aktiviert" or $this->attributes['protocol']=="Thema in Themenspeicher verschoben")? true : false;
    }
    public function isClosed(){
        return (bool) Str::contains($this->attributes['protocol'], "Thema geschlossen");
    }
    public function isChanged(){
        return (bool) Str::contains($this->attributes['protocol'], "Verschoben zum ");

    }

    //Events
    protected static function booted()
    {
        static::created(function ($protocol) {
            $theme = $protocol->theme;

            // Freie Meeting-Themen: Abonnements laufen nicht über Gruppen-Links
            if (! $theme?->group) {
                return;
            }

            foreach ($theme->subscriptionable as $subscription) {
                if ($subscription->user && (int) $subscription->user->id !== (int) $protocol->creator_id) {
                    $subscription->user->notify(new ProtokollErstellt($protocol, $protocol->ersteller?->name ?? 'Jemand'));
                }
            }
        });
    }
}
