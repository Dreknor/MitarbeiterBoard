<?php

namespace App\View\Composers;

use App\Services\Umfragen\UmfrageService;
use Illuminate\View\View;

/**
 * Dashboard-Karte „Offene Umfragen“: laufende Umfragen, an denen die Person noch nicht teilgenommen hat.
 */
class UmfragenComposer
{
    public function __construct(private UmfrageService $umfragen)
    {
    }

    public function compose(View $view): void
    {
        $user = auth()->user();

        $view->with('offeneUmfragen', $user ? $this->umfragen->offeneFuer($user) : collect());
    }
}
