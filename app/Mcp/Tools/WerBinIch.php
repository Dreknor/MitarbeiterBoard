<?php

namespace App\Mcp\Tools;

use App\Mcp\MitarbeiterBoardServer;
use App\Mcp\Support\McpAntwort;
use App\Models\User;
use Laravel\Mcp\Server\Tool;

/**
 * Wer fragt an? Name, Rollen und die für diese Person freigeschalteten Tools.
 */
class WerBinIch extends McpTool
{
    protected string $name = 'wer_bin_ich';

    protected string $title = 'Wer bin ich?';

    protected string $description = 'Zeigt, in wessen Namen dieser Zugang liest (Name, Rollen) und welche Tools freigeschaltet sind.';

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $tools = collect(MitarbeiterBoardServer::TOOLS)
            ->map(fn (string $klasse) => app($klasse))
            ->filter(fn (Tool $tool) => $tool->eligibleForRegistration())
            ->map(fn (Tool $tool) => $tool->name())
            ->values()
            ->all();

        return [
            'name' => $user->name,
            'rollen' => $user->getRoleNames()->values()->all(),
            'tools' => $tools,
            'hinweis' => 'Nur lesender Zugriff. Es werden nur Daten geliefert, die diese Person auch in der Weboberfläche sieht.',
        ];
    }
}
