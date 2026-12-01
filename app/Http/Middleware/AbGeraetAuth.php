<?php

namespace App\Http\Middleware;

use App\Models\Arbeitsblaetter\AbGeraet;
use App\Services\Arbeitsblaetter\AbGeraetService;
use Closure;
use Illuminate\Http\Request;

/**
 * Gekoppeltes iPad (Angepasste Arbeitsblätter, Schulbegleitung): weist sich per Cookie-Token aus.
 * Ohne gültige Kopplung oder ohne aktives Sehprofil des Kindes → neutrale Hinweisseite (bzw. 403 JSON).
 * Das Gerät steht danach als Request-Attribut `abGeraet` bereit.
 */
class AbGeraetAuth
{
    public function __construct(private AbGeraetService $geraete)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $geraet = $this->geraete->ausToken($request->cookie(AbGeraet::COOKIE));
        $grund = $geraet ? $this->geraete->sperrgrund($geraet) : 'nicht_eingerichtet';

        if ($grund !== null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Dieses iPad ist nicht (mehr) eingerichtet – bitte eine Lehrkraft ansprechen.'], 403);
            }

            return response()->view('arbeitsblaetter.geraet.hinweis', ['grund' => $grund], 403);
        }

        $this->geraete->genutzt($geraet);
        $request->attributes->set('abGeraet', $geraet);

        return $next($request);
    }
}
