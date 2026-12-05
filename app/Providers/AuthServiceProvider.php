<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array
     */
    protected $policies = [
        // 'App\Model' => 'App\Policies\ModelPolicy',
        \App\Models\DiagnosticSession::class => \App\Policies\DiagnosticPolicy::class,
        \App\Models\DiagnosticArea::class => \App\Policies\DiagnosticAreaPolicy::class,
        \App\Models\GradingDocumentationSession::class => \App\Policies\GradingDocumentationSessionPolicy::class,
        \App\Models\Meeting::class => \App\Policies\MeetingPolicy::class,
        \App\Models\Theme::class => \App\Policies\ThemePolicy::class,
        \App\Models\RoomBooking::class => \App\Policies\RoomBookingPolicy::class,
        \App\Models\Ticket::class => \App\Policies\TicketPolicy::class,
        \App\Models\Post::class => \App\Policies\PostPolicy::class,
        \App\Models\Umfragen\Umfrage::class => \App\Policies\UmfragePolicy::class,
        \App\Models\Ergebnisboard::class => \App\Policies\ErgebnisboardPolicy::class,
        \App\Models\Wochenplan\WpPlan::class => \App\Policies\WpPlanPolicy::class,
        \App\Models\WikiSeite::class => \App\Policies\WikiSeitePolicy::class,
        \App\Models\Arbeitsblaetter\AngepasstesBlatt::class => \App\Policies\AngepasstesBlattPolicy::class,
        \App\Models\Arbeitsblaetter\Sehprofil::class => \App\Policies\SehprofilPolicy::class,

        // API v1 (Pädagogen-App)
        \App\Models\Schueler::class       => \App\Policies\StudentPolicy::class,
        \App\Models\PaedDiaryEntry::class => \App\Policies\PaedDiaryPolicy::class,
        \App\Models\PaedDiaryElterngespraech::class => \App\Policies\PaedDiaryElterngespraechPolicy::class,

        // Prozesse (Phase 1)
        \App\Models\Procedure::class         => \App\Policies\ProcedurePolicy::class,
        \App\Models\Procedure_Step::class    => \App\Policies\ProcedureStepPolicy::class,
        \App\Models\ProcedureTemplate::class => \App\Policies\ProcedureTemplatePolicy::class,

        // Personal-Modul (Phase 1)
        \App\Models\personal\Employment::class => \App\Policies\Personal\EmploymentPolicy::class,
        // Personal-Modul (Phase 2)
        \App\Models\personal\PersonalDocument::class => \App\Policies\Personal\PersonalDocumentPolicy::class,
        \App\Models\personal\Training::class         => \App\Policies\Personal\TrainingPolicy::class,
        // Zeitwirtschaft
        \App\Models\personal\Holiday::class   => \App\Policies\Personal\HolidayPolicy::class,
        \App\Models\personal\Timesheet::class => \App\Policies\Personal\TimesheetPolicy::class,
        \App\Models\personal\Roster::class    => \App\Policies\Personal\RosterPolicy::class,
        // Policies für zukünftige Phase-3+ Modelle
        // \App\Models\personal\EmployeeReview::class   => \App\Policies\Personal\EmployeeReviewPolicy::class,
        // \App\Models\personal\BemCase::class          => \App\Policies\Personal\BemCasePolicy::class,
        // \App\Models\personal\ChangeRequest::class    => \App\Policies\Personal\ChangeRequestPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        // Caching user
        Auth::provider('cache-user', function () {
            return resolve(CacheUserProvider::class);
        });
    }
}
