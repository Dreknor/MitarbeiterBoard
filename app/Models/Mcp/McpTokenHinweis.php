<?php

namespace App\Models\Mcp;

use Illuminate\Database\Eloquent\Model;

/**
 * Beim Erstellen eines MCP-Tokens bestätigter Datenschutz-Hinweis (Wortlaut + Zeitpunkt).
 */
class McpTokenHinweis extends Model
{
    protected $table = 'mcp_token_hinweise';

    protected $fillable = ['personal_access_token_id', 'user_id', 'hinweis_text', 'bestaetigt_at'];

    protected $casts = [
        'bestaetigt_at' => 'datetime',
    ];
}
