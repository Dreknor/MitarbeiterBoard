<?php

namespace App\Models\Mcp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zugriffsprotokoll des MCP-Servers: ein Eintrag je Tool-Aufruf oder abgelehnter Anfrage.
 * Enthält Parameter und gelieferte IDs, nie Inhalte. Geschrieben nur von McpProtokollService –
 * immer über die reguläre Verbindung, auch wenn die Tools über die Leseverbindung laufen.
 */
class McpProtokoll extends Model
{
    protected $table = 'mcp_protokoll';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'token_id', 'tool', 'status', 'meldung', 'parameter', 'ergebnis', 'anzahl', 'datei', 'ip', 'dauer_ms'];

    protected $casts = [
        'parameter' => 'array',
        'ergebnis' => 'array',
        'datei' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
