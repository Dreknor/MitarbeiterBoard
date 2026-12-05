<?php

namespace App\Models;

use App\Notifications\ThemaErstellt;
use App\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Theme extends Model implements HasMedia
{
    use HasFactory;
    use InteractsWithMedia;

    protected $fillable = ['memory','duration', 'theme', 'information', 'goal', 'type_id', 'completed', 'creator_id', 'group_id', 'created_at', 'updated_at', 'date', 'assigned_to'];

    protected $casts = [
      'memory'  => 'boolean',
        'change_protokoll' => 'boolean',
        'date' => 'date'

    ];

    public function ersteller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function zugewiesen_an(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(Type::class, 'type_id');
    }

    public function priorities(): HasMany
    {
        return $this->hasMany(Priority::class, 'theme_id');
    }

    public function protocols(): HasMany
    {
        return $this->hasMany(Protocol::class, 'theme_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function getInformationHtmlAttribute(): string
    {
        return HtmlSanitizer::clean($this->information);
    }

    public function getPriorityAttribute(): float|int|null
    {
        if ($this->priorities->count() > 0) {

            if ($this->priorities->sum('priority') == 100){
                return 99 / $this->priorities->count();

            }

            return $this->priorities->sum('priority') / $this->priorities->count();
        }


        return null;
    }

    public function share(): HasOne
    {
        return $this->hasOne(Share::class);
    }

    /**
     * Get all the subscriptions.
     */
    public function subscriptionable(): MorphMany
    {
        return $this->morphMany(Subscription::class, 'subscriptionable');
    }

    public function umfragen(): HasMany
    {
        return $this->hasMany(\App\Models\Umfragen\Umfrage::class);
    }

    public function meetings()
    {
        return $this->belongsToMany(Meeting::class, 'meeting_themes', 'theme_id', 'meeting_id')
            ->withPivot('id', 'created_at', 'updated_at')
            ->withTimestamps();
    }

    /**
     * Link zum Thema: Gruppen-Thema oder (bei freien Themen) über das letzte Meeting.
     */
    public function url(): ?string
    {
        if ($this->group) {
            return url($this->group->name.'/themes/'.$this->id);
        }

        $meeting = $this->meetings()->orderByDesc('date')->first();

        return $meeting ? route('meetings.themes.show', [$meeting, $this]) : null;
    }

    /**
     * Themen, die eine Person sehen darf: Themen ihrer Gruppen (User::groups()) und
     * Themen auf der Tagesordnung von Meetings, an denen sie teilnimmt (Meeting::scopeVisibleTo()).
     * Grundlage der ThemePolicy und des MCP-Servers.
     */
    public function scopeSichtbarFuer(Builder $query, User $user): Builder
    {
        $gruppenIds = $user->groups()->pluck('id')->filter()->map(fn ($id) => (int) $id)->values()->all();

        return $query->where(function (Builder $q) use ($user, $gruppenIds) {
            $q->when($gruppenIds !== [], fn (Builder $q) => $q->whereIn('group_id', $gruppenIds))
                ->orWhereHas('meetings', fn (Builder $m) => $m->visibleTo($user));
        });
    }

    /**
     * Freies Thema ohne Gruppe (nur über Meetings erreichbar).
     */
    public function isFree(): bool
    {
        return $this->group_id === null;
    }

    //Events
    protected static function booted()
    {
        static::created(function ($theme) {
            $group = $theme->group;

            // Freie Meeting-Themen haben keine Gruppen-Abonnements
            if (! $group) {
                return;
            }

            foreach ($group->subscriptionable as $subscription) {
                $subscription->user?->notify(new ThemaErstellt($theme));
            }
        });
    }
}
