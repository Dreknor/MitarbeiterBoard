<?php

use App\Http\Controllers\AbsenceController;
use App\Http\Controllers\KrankmeldungController;
use App\Http\Controllers\Auth\ExpiredPasswordController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DailyNewsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\Inventory\ItemsController;
use App\Http\Controllers\Inventory\LocationController;
use App\Http\Controllers\Inventory\LocationTypeController;
use App\Http\Controllers\KlasseController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\PaedDiaryWeekDisplayController;
use App\Http\Controllers\Personal\AddressController;
use App\Http\Controllers\Personal\EmployeController;
use App\Http\Controllers\Personal\HolidayController;
use App\Http\Controllers\Personal\RosterCheckController;
use App\Http\Controllers\Personal\RosterController;
use App\Http\Controllers\Personal\RosterEventsController;
use App\Http\Controllers\Personal\RosterNewsController;
use App\Http\Controllers\Personal\TimeRecordingController;
use App\Http\Controllers\Personal\TimesheetController;
use App\Http\Controllers\Personal\HortPlanungController;
use App\Http\Controllers\Personal\WorkingTimeController;
use App\Http\Controllers\PositionsController;
use App\Http\Controllers\PostsController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\PriorityController;
use App\Http\Controllers\ProcedureController;
use App\Http\Controllers\ProtocolController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\BenachrichtigungController;
use App\Http\Controllers\RecurringProcedureController;
use App\Http\Controllers\RecurringThemeController;
use App\Http\Controllers\RolesController;
use App\Http\Controllers\RoomCalendarController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UmfrageController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TerminListen\ListenController;
use App\Http\Controllers\TerminListen\ListenTerminController;

use App\Http\Controllers\ThemeController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VertretungController;
use App\Http\Controllers\VertretungsplanAbsenceController;
use App\Http\Controllers\VertretungsplanController;
use App\Http\Controllers\VertretungsplanWeekController;
use App\Http\Controllers\Wiki\WikiAnhangController;
use App\Http\Controllers\Wiki\WikiBearbeitungController;
use App\Http\Controllers\Wiki\WikiController;
use App\Http\Controllers\Wiki\WikiVerwaltungController;
use App\Http\Controllers\Wochenplan\WpPlanController;
use App\Http\Controllers\Wochenplan\WpInhaltController;
use App\Http\Controllers\Wochenplan\WpDateiController;
use App\Http\Controllers\Wochenplan\WpExportController;
use App\Http\Controllers\Wochenplan\WpFortschrittController;
use App\Http\Controllers\Wochenplan\WpVorlageController;
use App\Http\Controllers\Wochenplan\WpBibliothekController;
use App\Http\Controllers\Wochenplan\WpEinstellungenController;
use App\Http\Controllers\Wochenplan\WpFormatvorlageController;
use App\Http\Controllers\Wochenplan\WpFachController;
use App\Http\Controllers\SchuelerController; // hinzugefügt
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ShareController;
use Laravel\Socialite\Facades\Socialite;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/auth/redirect', [\App\Http\Controllers\Auth\KeycloakLoginController::class,'login']);

Route::get('display-week/{secret?}', [PaedDiaryWeekDisplayController::class, 'displayWeek'])->middleware('throttle:60,1');

Route::get('/auth/callback', [\App\Http\Controllers\Auth\KeycloakLoginController::class,'auth']);

if (config('config.auth.auth_local')){
    Auth::routes(['register' => false]);
} else {

    Auth::routes(['register' => false]);


    Route::post('login', function(){
        return redirect()->back()->with(['type' => 'warning', 'Meldung' => 'Login nicht gestattet']);
    });
}

Route::get('image/{media_id}', [ImageController::class, 'getImage'])->name('image.get');

Route::get('/vertretungsplan/withkey/{key}', [VertretungsplanController::class, 'allowAllIndex']);

// Öffentliche Schüler-Dokumentation via QR-Code (ohne Anmeldung)
Route::get('/paed-diary/documentation/public/{token}', [\App\Http\Controllers\GradingDocumentationController::class, 'showPublicStudentSession'])->name('gradingDocumentation.publicStudentSession');
Route::post('/paed-diary/documentation/public/student-answer', [\App\Http\Controllers\GradingDocumentationController::class, 'savePublicStudentAnswer'])->name('gradingDocumentation.savePublicStudentAnswer');


Route::get('/vertretungsplan/{key}/{gruppen?}', [VertretungsplanController::class, 'index'])->where('gruppen','.+');
Route::get('/vertretungsplan/{gruppen?}', [VertretungsplanController::class, 'index'])->where('gruppen','.+');
Route::get('/api/absences/{key}/', [VertretungsplanController::class, 'absencesToJSON']);
Route::get('/api/vertretungsplan/{key}/{gruppen?}', [VertretungsplanController::class, 'toJSON'])->where('gruppen','.+');

Route::get('share/{uuid}', [\App\Http\Controllers\ShareController::class,'getShare']);
Route::post('share/{share}/protocol', [ShareController::class,'protocol']);

Route::get('inventory/item/{uuid}', [ItemsController::class,'scan']);
Route::post('inventory/item/{uuid}', [ItemsController::class,'scanUpdate']);

/*
* digitale Arbeitszeiterfassung
*/
Route::prefix('time_recording')->middleware('time_recording.terminal')->group(callback: function (){
    Route::get('start', [TimeRecordingController::class, 'start'])->name('time_recording.start');
    Route::post('start', [TimeRecordingController::class, 'read_key'])->middleware('throttle:20,1')->name('time_recording.read_key');
    Route::post('login', [TimeRecordingController::class, 'login'])->middleware('throttle:10,1')->name('time_recording.login');
    Route::get('logout', [TimeRecordingController::class, 'logout'])->name('time_recording.logout');

    Route::post('storeSecret', [TimeRecordingController::class, 'storeSecret'])->middleware('throttle:10,1')->name('time_recording.storeSecret');
});

/*
 * Angepasste Arbeitsblätter auf dem gekoppelten iPad eines Kindes (Schulbegleitung ohne Board-Zugang).
 * Kopplung per QR-Code (kurzlebig), danach Cookie-Token → Middleware `ab.geraet`.
 */
Route::get('ab-ipad/koppeln/{token}', [\App\Http\Controllers\Arbeitsblaetter\AbGeraetController::class, 'koppeln'])
    ->where('token', '[A-Za-z0-9]{20,100}')->middleware('throttle:10,1')->name('ab-geraet.koppeln');
Route::prefix('ab-ipad')->name('ab-geraet.')->middleware(['ab.geraet', 'throttle:300,1'])->group(function () {
    $g = \App\Http\Controllers\Arbeitsblaetter\AbGeraetController::class;
    Route::get('/', [$g, 'start'])->name('start');
    Route::post('blaetter', [$g, 'store'])->name('store');
    Route::get('fassungen/{fassung}', [$g, 'fassung'])->whereNumber('fassung')->name('fassung');
    Route::prefix('blaetter/{blatt}')->whereNumber('blatt')->group(function () use ($g) {
        Route::get('/', [$g, 'blatt'])->name('blatt');
        Route::get('daten', [$g, 'daten'])->name('daten');
        Route::put('/', [$g, 'speichern'])->name('speichern');
        Route::post('fertig', [$g, 'fertig'])->name('fertig');
        Route::post('erkennen/ausfuehren', [$g, 'erkennenAusfuehren'])->name('ausfuehren');
        Route::post('abbildungen', [$g, 'abbildungStore'])->name('abbildung.store');
        Route::get('abbildungen/{media}', [$g, 'abbildung'])->whereNumber('media')->name('abbildung');
        Route::get('originale/{media}', [$g, 'original'])->whereNumber('media')->name('original');
    });
});


Route::group([
    'middleware' => ['auth'],
],
    function () {
        Route::get('password/expired', [ExpiredPasswordController::class,'expired'])
            ->name('password.expired');
        Route::post('password/post_expired', [ExpiredPasswordController::class,'postExpired'])
            ->name('password.post_expired');

        Route::group([
            'middleware' => ['password_expired'],
        ],
            function () {

                /*
                 * Routes for edit dashboard
                 */
                Route::get('dashboard/{dashBoardUser}/up', [DashboardController::class, 'up']);
                Route::get('dashboard/{dashBoardUser}/down', [DashboardController::class, 'down']);
                Route::get('dashboard/{dashBoardUser}/left', [DashboardController::class, 'left']);
                Route::get('dashboard/{dashBoardUser}/right', [DashboardController::class, 'right']);
                Route::get('dashboard/{dashBoardUser}/toggle', [DashboardController::class, 'toggle']);

                /*
                 * Dashboard v2 API-Routen
                 */
                Route::put('dashboard/layout', [DashboardController::class, 'updateLayout']);
                Route::post('dashboard/layout/reset', [DashboardController::class, 'resetLayout']);
                Route::get('dashboard/hilfe', [DashboardController::class, 'hilfe'])->name('dashboard.hilfe');
                Route::get('dashboard/card/{dashBoardUser}', [DashboardController::class, 'loadCard']);
                Route::post('notifications/mark-all-read', [DashboardController::class, 'markNotificationsRead'])->name('notifications.markAllRead');

                /*
                 * Benachrichtigungen (Glocke, Verlauf, Einstellungen, Tagesübersicht) – nur eigene
                 */
                Route::prefix('benachrichtigungen')->name('benachrichtigungen.')->group(function () {
                    Route::get('/', [BenachrichtigungController::class, 'index'])->name('index');
                    Route::get('neueste', [BenachrichtigungController::class, 'neueste'])->name('neueste');
                    Route::post('gelesen', [BenachrichtigungController::class, 'alleGelesen'])->name('gelesen');
                    Route::get('einstellungen', [BenachrichtigungController::class, 'einstellungen'])->name('einstellungen');
                    Route::put('einstellungen', [BenachrichtigungController::class, 'einstellungenSpeichern'])->name('einstellungen.speichern');
                    Route::get('tag/{datum?}', [BenachrichtigungController::class, 'tag'])->where('datum', '\d{4}-\d{2}-\d{2}')->name('tag');
                    Route::get('{id}/oeffnen', [BenachrichtigungController::class, 'oeffnen'])->whereUuid('id')->name('oeffnen');
                });

                /*
                 * Dashboard v2 – Schnellzugriff (Quicklinks)
                 */
                Route::post('dashboard/quicklinks', [DashboardController::class, 'storeQuicklink'])->name('dashboard.quicklinks.store');
                Route::delete('dashboard/quicklinks/{quicklink}', [DashboardController::class, 'destroyQuicklink'])->name('dashboard.quicklinks.destroy');

                /*
                 * Routes for Wiki
                 */
                Route::middleware(['permission:view wiki'])->group(function () {
                    // Lesen
                    Route::get('wiki', [WikiController::class, 'index'])->name('wiki');
                    Route::get('wiki/suche', [WikiController::class, 'suche'])->name('wiki.suche');
                    Route::get('wiki/alle', [WikiController::class, 'alle'])->name('wiki.alle');
                    Route::get('wiki/aenderungen', [WikiController::class, 'aenderungen'])->name('wiki.aenderungen');
                    Route::get('wiki/tags', [WikiVerwaltungController::class, 'tags'])->name('wiki.tags');
                    Route::get('wiki/tags/vorschlaege', [WikiBearbeitungController::class, 'tagVorschlaege'])->name('wiki.tags.vorschlaege');
                    Route::get('wiki/tag/{tag:slug}', [WikiVerwaltungController::class, 'tag'])->name('wiki.tag');
                    Route::get('wiki/anhang/{media}', [WikiAnhangController::class, 'show'])->name('wiki.anhang');
                    Route::post('wiki/seiten/{seite}/favorit', [WikiController::class, 'favorit'])->name('wiki.favorit');

                    // Anlegen und Bearbeiten (Rechte über WikiSeitePolicy)
                    Route::get('wiki/neu', [WikiBearbeitungController::class, 'create'])->name('wiki.create');
                    Route::post('wiki/seiten', [WikiBearbeitungController::class, 'store'])->name('wiki.store');
                    Route::put('wiki/seiten/{seite}', [WikiBearbeitungController::class, 'update'])->name('wiki.update');
                    Route::post('wiki/seiten/{seite}/bearbeitung', [WikiBearbeitungController::class, 'bearbeitung'])->name('wiki.bearbeitung');
                    Route::post('wiki/seiten/{seite}/revisionen/{revision}/wiederherstellen', [WikiBearbeitungController::class, 'wiederherstellen'])->name('wiki.wiederherstellen');
                    Route::post('wiki/seiten/{seite}/anhaenge', [WikiAnhangController::class, 'store'])->name('wiki.anhaenge.store');
                    Route::delete('wiki/seiten/{seite}/anhaenge/{media}', [WikiAnhangController::class, 'destroy'])->name('wiki.anhaenge.destroy');

                    // Verwaltung (`manage wiki`)
                    Route::get('wiki/seiten/{seite}/einstellungen', [WikiVerwaltungController::class, 'einstellungen'])->name('wiki.einstellungen');
                    Route::post('wiki/seiten/{seite}/schutz', [WikiVerwaltungController::class, 'schutz'])->name('wiki.schutz');
                    Route::post('wiki/seiten/{seite}/einschraenkung', [WikiVerwaltungController::class, 'einschraenkung'])->name('wiki.einschraenkung');
                    Route::delete('wiki/seiten/{seite}', [WikiVerwaltungController::class, 'loeschen'])->name('wiki.loeschen');
                    Route::get('wiki/papierkorb', [WikiVerwaltungController::class, 'papierkorb'])->name('wiki.papierkorb');
                    Route::post('wiki/papierkorb/{id}', [WikiVerwaltungController::class, 'ausPapierkorb'])->whereNumber('id')->name('wiki.papierkorb.wiederherstellen');
                    Route::get('wiki/struktur', [WikiVerwaltungController::class, 'struktur'])->name('wiki.struktur');
                    Route::post('wiki/struktur', [WikiVerwaltungController::class, 'strukturSpeichern'])->name('wiki.struktur.speichern');
                    Route::post('wiki/struktur/alphabetisch', [WikiVerwaltungController::class, 'alphabetisch'])->name('wiki.struktur.alphabetisch');
                    Route::put('wiki/tags/{tag}', [WikiVerwaltungController::class, 'tagUmbenennen'])->name('wiki.tags.umbenennen');
                    Route::post('wiki/tags/{tag}/zusammenfuehren', [WikiVerwaltungController::class, 'tagZusammenfuehren'])->name('wiki.tags.zusammenfuehren');
                    Route::delete('wiki/tags/{tag}', [WikiVerwaltungController::class, 'tagLoeschen'])->name('wiki.tags.loeschen');

                    // Seiten über ihren Slug (zuletzt, damit die festen Pfade oben Vorrang haben)
                    Route::get('wiki/create/{slug}', fn (string $slug) => redirect()->route('wiki.create', ['titel' => str_replace('-', ' ', $slug)]));
                    Route::get('wiki/{slug}/bearbeiten', [WikiBearbeitungController::class, 'edit'])->name('wiki.edit');
                    Route::get('wiki/{slug}/verlauf', [WikiController::class, 'verlauf'])->name('wiki.verlauf');
                    Route::get('wiki/{slug}/verlauf/{revision}', [WikiController::class, 'revision'])->name('wiki.revision');
                    Route::get('wiki/{slug}/vergleich', [WikiController::class, 'vergleich'])->name('wiki.vergleich');
                    Route::get('wiki/{slug}/pdf', [WikiController::class, 'pdf'])->name('wiki.pdf');
                    Route::get('wiki/{slug}/{alteVersion?}', [WikiController::class, 'show'])->where('alteVersion', '[0-9]+')->name('wiki.show');

                });

                /*
                 * Routes for Ticketsystem
                 */
                Route::middleware(['permission:view tickets'])->group(callback: function () {
                    Route::get('/Ticketsystem/themes', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'index']);

                    Route::prefix('tickets')->group(function () {
                        Route::resource('categories', \App\Http\Controllers\Ticketsystem\TicketCategoryController::class)->middleware('permission:edit tickets')->only(['index', 'store', 'destroy']);
                        Route::post('comments/{ticket}', [\App\Http\Controllers\Ticketsystem\TicketCommentController::class, 'store'])->name('tickets.comments.store');
                    });
                    Route::get('import/tickets/group/{group}', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'createTicketsFromThemes'])->middleware('permission:edit tickets');
                    Route::get('tickets/archiv', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'archived'])->name('tickets.archive');
                    Route::get('tickets/archiv/{ticket}', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'showClosedTicket'])->name('tickets.archiveTicket');
                    Route::resource('tickets', \App\Http\Controllers\Ticketsystem\TicketController::class)->only('index', 'show', 'store', 'update');
                    Route::post('tickets/{ticket}/close', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'close'])->name('tickets.close');
                    Route::post('tickets/{ticket}/reopen', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'reopen'])->name('tickets.reopen');
                    Route::get('tickets/{ticket}/files/{media}', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'file'])->name('tickets.files');
                    Route::post('tickets/{ticket}/assign', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'assign'])->name('tickets.assign');
                    /*Pin a Ticket (Umschalter)*/
                    Route::post('tickets/{ticket}/pin', [\App\Http\Controllers\Ticketsystem\TicketController::class, 'pin'])->name('tickets.pin');
                });


                /*
                 * Edit Employes
                 */
                Route::get('/employes/self', [EmployeController::class, 'show_self'])->name('employes.self');
                Route::put('/employes/self', [EmployeController::class, 'update_self'])->name('employes.self.update');
                Route::post('/employes/photo', [EmployeController::class, 'photo'])->name('employes.self.photo');


                Route::middleware(['permission:edit employe'])->group(function () {
                    // Vorgesetzte & Stellvertretungen (Zuständigkeit für Urlaub und Arbeitszeitnachweise)
                    Route::get('personal/vorgesetzte', [\App\Http\Controllers\Personal\VorgesetzteController::class, 'index'])->name('personal.vorgesetzte.index');
                    Route::post('personal/vorgesetzte', [\App\Http\Controllers\Personal\VorgesetzteController::class, 'update'])->name('personal.vorgesetzte.update');
                    Route::post('personal/vorgesetzte/{leitung}/stellvertretungen', [\App\Http\Controllers\Personal\VorgesetzteController::class, 'addDeputy'])->name('personal.vorgesetzte.deputies.store');
                    Route::delete('personal/vorgesetzte/{leitung}/stellvertretungen/{deputy}', [\App\Http\Controllers\Personal\VorgesetzteController::class, 'removeDeputy'])->name('personal.vorgesetzte.deputies.destroy');

                    // Stammdaten bearbeiten – Unterseite der Personalakte (/personal/mitarbeiter/{employe})
                    Route::get('personal/mitarbeiter/{employe}/stammdaten', [EmployeController::class, 'stammdaten'])->whereNumber('employe')->middleware('personal.audit')->name('personal.personalakte.stammdaten');

                    // Bulk-Update für Urlaubsanspruch nach Gruppen (muss vor resource Route stehen)
                    Route::get('employes/bulk-holiday-claim', [EmployeController::class, 'bulkHolidayClaimForm'])->name('employes.bulk-holiday-claim');
                    Route::post('employes/bulk-holiday-claim', [EmployeController::class, 'bulkUpdateHolidayClaim'])->name('employes.bulk-holiday-claim.update');

                    Route::resource('employes', EmployeController::class)->names([
                        'show' => 'employes.show',
                        'index' => 'employes.index',
                    ])->only(['index', 'show', 'update']);
                    Route::put('employes/{employe}/data/update', [EmployeController::class, 'updateData'])->name('employes.data.update');
                    Route::put('employes/{employe}/anschrift', [AddressController::class, 'update'])->name('employes.address.update');
                });


                /*
                 * Zeitwirtschaft – Urlaub, Arbeitszeitnachweis, Dienstplan
                 * Alle schreibenden Aktionen sind POST/PUT/DELETE (CSRF-geschützt).
                 * Rechte: HolidayPolicy, TimesheetPolicy, RosterPolicy.
                 */

                //Urlaubsverwaltung
                Route::middleware(['permission:has holidays|approve holidays'])->group(function () {
                    // Spezifische Routen zuerst (vor parametrisierten Routen)
                    Route::get('holidays/manage', [HolidayController::class, 'manage'])->name('holidays.manage');
                    Route::get('holidays/preview', [HolidayController::class, 'preview'])->name('holidays.preview');
                    Route::get('holidays/export/{year?}/{group?}', [HolidayController::class, 'export'])->whereNumber('year')->name('holidays.export');
                    Route::get('holidays/konto/{employe}/{year?}', [HolidayController::class, 'account'])->whereNumber(['employe', 'year'])->name('holidays.account');
                    Route::post('holidays/konto/{employe}/buchungen', [HolidayController::class, 'storeAccountEntry'])->name('holidays.account.entries.store');
                    Route::delete('holidays/konto/buchungen/{entry}', [HolidayController::class, 'destroyAccountEntry'])->name('holidays.account.entries.destroy');

                    Route::post('holidays', [HolidayController::class, 'store'])->name('holidays.store');
                    Route::post('holidays/{holiday}/approve', [HolidayController::class, 'approve'])->name('holidays.approve');
                    Route::post('holidays/{holiday}/reject', [HolidayController::class, 'reject'])->name('holidays.reject');
                    Route::post('holidays/{holiday}/cancel', [HolidayController::class, 'requestCancellation'])->name('holidays.cancel');
                    Route::post('holidays/{holiday}/cancel-decision', [HolidayController::class, 'decideCancellation'])->name('holidays.cancel-decision');
                    Route::put('holidays/{holiday}/correct', [HolidayController::class, 'correct'])->name('holidays.correct');
                    Route::delete('holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');

                    Route::get('holidays/{month?}/{year?}', [HolidayController::class, 'index'])->whereNumber(['month', 'year'])->name('holidays.index');
                });


                //Timesheets – Arbeitszeitnachweise
                Route::get('timesheets', [TimesheetController::class, 'index'])->name('timesheets.index');
                Route::get('timesheets/select/employe', [TimesheetController::class, 'index']);
                Route::post('timesheets/stempeln', [TimeRecordingController::class, 'checkin_checkout'])->middleware(['permission:has timesheet', 'throttle:10,1'])->name('timesheets.stamp');
                Route::get('timesheets/overview/{user}', [TimesheetController::class, 'overviewTimesheetsUser'])->whereNumber('user')->name('timesheets.overview');
                Route::post('timesheets/recalculate/{user}', [TimesheetController::class, 'updateTimesheets'])->whereNumber('user')->name('timesheets.recalculate-all');

                Route::get('timesheets/day/{timesheetDay}/edit', [TimesheetController::class, 'editDay'])->name('timesheets.day.edit');
                Route::put('timesheets/day/{timesheetDay}', [TimesheetController::class, 'updateDay'])->name('timesheets.day.update');
                Route::delete('timesheets/day/{timesheetDay}', [TimesheetController::class, 'deleteDay'])->name('timesheets.day.destroy');

                // {timesheet} muss zu {user} gehören (verhindert Zugriff auf fremde Nachweise über die eigene ID)
                Route::prefix('timesheets/{user}/{timesheet}')->whereNumber(['user', 'timesheet'])->scopeBindings()->group(function () {
                    Route::get('export', [TimesheetController::class, 'export'])->name('timesheets.export');
                    Route::post('recalculate', [TimesheetController::class, 'updateSheet'])->name('timesheets.recalculate');
                    Route::post('apply-roster', [TimesheetController::class, 'applyRosterMonth'])->name('timesheets.plan-month');
                    Route::post('submit', [TimesheetController::class, 'submit'])->name('timesheets.submit');
                    Route::post('lock', [TimesheetController::class, 'lock'])->name('timesheets.lock');
                    Route::post('return', [TimesheetController::class, 'returnToEmploye'])->name('timesheets.return');
                    Route::post('unlock', [TimesheetController::class, 'unlock'])->name('timesheets.unlock');

                    Route::get('{date}/add', [TimesheetController::class, 'addDay'])->where('date', '\d{4}-\d{2}-\d{2}')->name('timesheets.day.create');
                    Route::post('{date}', [TimesheetController::class, 'storeDay'])->where('date', '\d{4}-\d{2}-\d{2}')->name('timesheets.day.store');
                    Route::post('{date}/absence', [TimesheetController::class, 'addFromAbsence'])->where('date', '\d{4}-\d{2}-\d{2}')->name('timesheets.day.absence');
                    Route::post('{date}/apply-roster', [TimesheetController::class, 'applyRosterSuggestion'])->where('date', '\d{4}-\d{2}-\d{2}')->name('timesheets.day.plan');
                });

                Route::get('timesheets/{user}/{date?}', [TimesheetController::class, 'show'])->whereNumber('user')->where('date', '\d{4}-\d{2}')->name('timesheets.show');

                // Anstellungen: siehe personal.contracts.* (ContractController)
                // Anschrift: siehe employes.address.update (Gruppe "edit employe")


                // Dienstplan – Ansicht für Mitarbeitende
                Route::get('mein-dienstplan', [RosterController::class, 'mine'])->name('roster.mine');
                Route::post('mein-dienstplan/abo', [RosterController::class, 'feedToken'])->name('roster.feed-token');
                Route::get('roster/{roster}/export/pdf', [RosterController::class, 'exportPDF'])->name('roster.export.pdf');
                Route::get('roster/{roster}/exportEmploye/{employe}/pdf', [RosterController::class, 'exportPdfEmploye'])->name('roster.export.employe.pdf');

                Route::middleware(['permission:create roster'])->group(function () {
                    //Roster - Dienstpläne
                    Route::get('roster', [RosterController::class, 'index'])->name('roster.index');
                    Route::post('roster', [RosterController::class, 'store'])->name('roster.store');
                    Route::get('roster/create/{department}', [RosterController::class, 'create'])->name('roster.create');
                    Route::put('roster/department/{department}/settings', [RosterController::class, 'updateSettings'])->name('roster.department.settings');
                    //Create Checks
                    Route::post('roster/checks', [RosterCheckController::class, 'storeCheck'])->name('roster.checks.store');
                    Route::delete('roster/checks/{check}', [RosterCheckController::class, 'destroy'])->name('roster.checks.destroy');
                    Route::delete('roster/news/{news}', [RosterNewsController::class, 'destroy'])->name('roster.news.delete');
                    Route::put('roster/task-requirements/{requirement}', [\App\Http\Controllers\Personal\RosterTaskRequirementController::class, 'update'])->name('roster.taskRequirements.update');
                    Route::delete('roster/task-requirements/{requirement}', [\App\Http\Controllers\Personal\RosterTaskRequirementController::class, 'destroy'])->name('roster.taskRequirements.destroy');

                    Route::get('roster/{roster}', [RosterController::class, 'show'])->whereNumber('roster')->name('roster.show');
                    Route::get('roster/{roster}/data', [RosterController::class, 'data'])->name('roster.data');
                    Route::delete('roster/{roster}', [RosterController::class, 'destroy'])->name('roster.delete');
                    Route::post('roster/{roster}/publish', [RosterController::class, 'publish'])->name('roster.publish');
                    Route::post('roster/{roster}/unpublish', [RosterController::class, 'unpublish'])->name('roster.unpublish');
                    Route::post('roster/{roster}/revert', [RosterController::class, 'revertChanges'])->name('roster.revert');
                    Route::post('roster/{roster}/notify-changes', [RosterController::class, 'notifyChanges'])->name('roster.notify-changes');
                    Route::post('roster/{roster}/copy', [RosterController::class, 'copy'])->name('roster.copy');
                    Route::post('roster/{roster}/export/mail', [RosterController::class, 'sendRosterMail'])->name('roster.export.mail');
                    Route::post('roster/{roster}/export/nextcloud', [RosterController::class, 'sendRosterToNextcloudTalk'])->name('roster.export.nextcloud');
                    Route::post('roster/{roster}/news/add', [RosterNewsController::class, 'store'])->name('roster.news.add');

                    // Auto-Umplanung
                    Route::get('roster/{roster}/auto-plan', [RosterController::class, 'autoPlan'])->name('roster.autoPlan');
                    Route::post('roster/{roster}/auto-plan/apply', [RosterController::class, 'applyAutoPlan'])->name('roster.autoPlan.apply');
                    Route::post('roster/{roster}/auto-plan/undo', [RosterController::class, 'undoAutoPlan'])->name('roster.autoPlan.undo');

                    // Kalender-Import
                    Route::get('roster/{roster}/import-calendar', [RosterEventsController::class, 'importFromCalendarPreview'])->name('roster.importCalendar.preview');
                    Route::post('roster/{roster}/import-calendar', [RosterEventsController::class, 'importFromCalendar'])->name('roster.importCalendar.store');

                    // Task Requirements
                    Route::post('roster/{roster}/task-requirements', [\App\Http\Controllers\Personal\RosterTaskRequirementController::class, 'store'])->name('roster.taskRequirements.store');

                    Route::post('working_time', [WorkingTimeController::class, 'store'])->name('roster.working-time.store');
                    Route::delete('roster/{roster}/trashDay', [RosterEventsController::class, 'trashDay'])->name('roster.trash-day');
                    //events
                    Route::patch('tasks/update', [RosterEventsController::class, 'dropUpdate'])->name('roster.events.drop');
                    Route::post('tasks/{roster}', [RosterEventsController::class, 'store'])->name('roster.events.store');
                    Route::post('tasks/{event}/remember', [RosterEventsController::class, 'remember'])->name('roster.events.remember');
                    Route::put('tasks/{rosterEvent}', [RosterEventsController::class, 'update'])->name('roster.events.update');
                    Route::delete('tasks/{rosterEvent}', [RosterEventsController::class, 'destroy'])->name('roster.events.destroy');
                });

                // ── Hortstunden-Planung ───────────────────────────────────────────────
                Route::prefix('hort-planung')->middleware('permission:view hort planung')->group(function () {
                    Route::get('/', [HortPlanungController::class, 'index'])->name('hort-planung.index');

                    // ⚠ Statische Routen VOR der {planung}-Wildcard!
                    Route::middleware('permission:manage hort planung')->group(function () {
                        Route::get('/create', [HortPlanungController::class, 'create'])->name('hort-planung.create');
                        Route::post('/', [HortPlanungController::class, 'store'])->name('hort-planung.store');
                        Route::post('/import', [HortPlanungController::class, 'importExcel'])->name('hort-planung.import');
                        Route::post('/import/parse', [HortPlanungController::class, 'importParse'])->name('hort-planung.importParse');
                    });

                    // Parametrisierte Lese-Routen
                    Route::get('/{planung}', [HortPlanungController::class, 'show'])->name('hort-planung.show');
                    Route::get('/{planung}/export', [HortPlanungController::class, 'export'])->name('hort-planung.export');
                    Route::get('/{planung}/berechnungen', [HortPlanungController::class, 'berechnungen'])->name('hort-planung.berechnungen');
                    Route::get('/{planung}/trend', [HortPlanungController::class, 'trend'])->name('hort-planung.trend');
                    Route::get('/{planung}/rueckblick', [HortPlanungController::class, 'rueckblick'])->name('hort-planung.rueckblick');
                    Route::get('/{planung}/vertragsaenderungen', [HortPlanungController::class, 'vertragsaenderungen'])->name('hort-planung.vertragsaenderungen');
                    Route::get('/{planung}/vertragsaenderungen/export', [HortPlanungController::class, 'exportVertragsaenderungen'])->name('hort-planung.exportVertragsaenderungen');
                    Route::get('/{planung}/vergleich/{other}', [HortPlanungController::class, 'vergleich'])->name('hort-planung.vergleich');

                    // Schreib-Routen (manage-Permission)
                    Route::middleware('permission:manage hort planung')->group(function () {
                        Route::get('/{planung}/edit', [HortPlanungController::class, 'edit'])->name('hort-planung.edit');
                        Route::put('/{planung}', [HortPlanungController::class, 'update'])->name('hort-planung.update');
                        Route::delete('/{planung}', [HortPlanungController::class, 'destroy'])->name('hort-planung.destroy');
                        Route::put('/{planung}/monat/{monat}', [HortPlanungController::class, 'updateMonat'])->name('hort-planung.updateMonat');
                        Route::put('/{planung}/person/{person}', [HortPlanungController::class, 'updatePerson'])->name('hort-planung.updatePerson');
                        Route::put('/{planung}/person/{user}/bulk', [HortPlanungController::class, 'bulkUpdatePerson'])->name('hort-planung.bulkUpdatePerson');
                        Route::post('/{planung}/person', [HortPlanungController::class, 'addPerson'])->name('hort-planung.addPerson');
                        Route::delete('/{planung}/person/{user}', [HortPlanungController::class, 'removePerson'])->name('hort-planung.removePerson');

                        // Faktoren-CRUD
                        Route::post('/{planung}/faktor', [HortPlanungController::class, 'storeFaktor'])->name('hort-planung.storeFaktor');
                        Route::put('/{planung}/faktor/{faktor}', [HortPlanungController::class, 'updateFaktor'])->name('hort-planung.updateFaktor');
                        Route::delete('/{planung}/faktor/{faktor}', [HortPlanungController::class, 'deleteFaktor'])->name('hort-planung.deleteFaktor');
                        Route::post('/{planung}/faktor/{faktor}/wert', [HortPlanungController::class, 'storeFaktorWert'])->name('hort-planung.storeFaktorWert');
                        Route::delete('/{planung}/faktor-wert/{wert}', [HortPlanungController::class, 'deleteFaktorWert'])->name('hort-planung.deleteFaktorWert');

                        // Zusatzstunden-Typen-CRUD
                        Route::post('/{planung}/zusatztyp', [HortPlanungController::class, 'storeZusatzTyp'])->name('hort-planung.storeZusatzTyp');
                        Route::put('/{planung}/zusatztyp/{typ}', [HortPlanungController::class, 'updateZusatzTyp'])->name('hort-planung.updateZusatzTyp');
                        Route::delete('/{planung}/zusatztyp/{typ}', [HortPlanungController::class, 'deleteZusatzTyp'])->name('hort-planung.deleteZusatzTyp');
                        Route::put('/{planung}/monat/{monat}/zusatz/{typ}', [HortPlanungController::class, 'updateMonatZusatz'])->name('hort-planung.updateMonatZusatz');

                        // Import / Sync / Szenarien
                        Route::post('/{planung}/import-employments', [HortPlanungController::class, 'importEmployments'])->name('hort-planung.importEmployments');
                        Route::post('/{planung}/sync-vertrag', [HortPlanungController::class, 'syncVertrag'])->name('hort-planung.syncVertrag');
                        Route::post('/{planung}/duplicate', [HortPlanungController::class, 'duplicate'])->name('hort-planung.duplicate');
                        Route::post('/{planung}/vertragsaenderungen/apply', [HortPlanungController::class, 'applyVertragsaenderungen'])->name('hort-planung.applyVertragsaenderungen');
                        Route::post('/{planung}/snapshot', [HortPlanungController::class, 'snapshot'])->name('hort-planung.snapshot');
                        Route::get('/{planung}/snapshot/{snapshot}/export', [HortPlanungController::class, 'exportSnapshot'])->name('hort-planung.exportSnapshot');
                        Route::post('/{planung}/snapshot/{snapshot}/restore', [HortPlanungController::class, 'restoreSnapshot'])->name('hort-planung.restoreSnapshot');
                        Route::delete('/{planung}/snapshot/{snapshot}', [HortPlanungController::class, 'deleteSnapshot'])->name('hort-planung.deleteSnapshot');
                    });
                });
                Route::prefix('rooms')->middleware('permission:view roomBooking')->group(function () {
                    Route::get('rooms/{room}/edit', [RoomController::class, 'edit'])->middleware('permission:manage rooms');
                    Route::get('rooms/{room}/export', [RoomController::class, 'export']);
                    Route::get('rooms/{room}/{week?}/{date?}', [RoomController::class, 'show'])->name('rooms.show.week');
                    Route::post('bookings', [RoomController::class, 'storeBooking']);
                    Route::get('availability/{room}', [RoomController::class, 'availability'])->name('rooms.availability');
                    Route::get('booking/{booking}', [RoomController::class, 'editBooking']);
                    Route::delete('booking/{booking}', [RoomController::class, 'deleteBooking']);
                    Route::put('bookings/{booking}', [RoomController::class, 'updateBooking']);
                    Route::post('import', [RoomController::class, 'import'])->middleware('permission:manage rooms');

                    // Resource-Route zuletzt
                    Route::resource('rooms', RoomController::class)->except('create', 'show');

                    // Admin: generate/revoke calendar feed token for a room
                    Route::post('rooms/{room}/feed/generate', [RoomController::class, 'generateFeedToken'])->middleware('permission:manage rooms')->name('rooms.feed.generate');
                    Route::post('rooms/{room}/feed/revoke', [RoomController::class, 'revokeFeedToken'])->middleware('permission:manage rooms')->name('rooms.feed.revoke');
                });


                // ─── Wochenplan (/wp) ─────────────────────────────────────────────────────
                // Zugriff pro Plan über WpPlanPolicy (Klassenregel); Editor-Endpunkte liefern JSON.
                Route::prefix('wp')->name('wp.')->group(function () {
                    Route::pattern('wpPlan', '[0-9]+');
                    Route::pattern('wpPlanFach', '[0-9]+');
                    Route::pattern('wpAufgabe', '[0-9]+');
                    Route::pattern('wpDatei', '[0-9]+');
                    Route::pattern('wpTaeglicheUebung', '[0-9]+');
                    Route::pattern('wpBaustein', '[0-9]+');

                    // Lesen
                    Route::middleware('permission:view wochenplan|create wochenplan')->group(function () {
                        Route::get('/', [WpPlanController::class, 'index'])->name('index');
                        Route::get('/klasse/{klasse}', [WpPlanController::class, 'indexKlasse'])->name('index.klasse');
                        Route::get('/hilfe', [WpPlanController::class, 'hilfe'])->name('hilfe');
                        Route::get('/{wpPlan}', [WpPlanController::class, 'edit'])->name('show');
                        Route::get('/{wpPlan}/daten', [WpPlanController::class, 'daten'])->name('daten');
                        Route::get('/dateien/{wpDatei}', [WpDateiController::class, 'show'])->name('dateien.show');

                        Route::prefix('export')->name('export.')->group(function () {
                            Route::get('{wpPlan}/pdf', [WpExportController::class, 'pdf'])->name('pdf');
                            Route::get('{wpPlan}/word', [WpExportController::class, 'word'])->name('word');
                            Route::get('{wpPlan}/vorschau', [WpExportController::class, 'vorschau'])->name('vorschau');
                            Route::get('{wpPlan}/kinderplaene-pdf', [WpExportController::class, 'kinderplaenePdf'])->name('kinderplaene.pdf');
                            Route::get('{wpPlan}/kinderplaene-zip', [WpExportController::class, 'kinderplaeneZip'])->name('kinderplaene.zip');
                        });

                        // Status je Kind (Matrix; Tagebuch-Anbindung)
                        Route::get('/{wpPlan}/fortschritt', [WpFortschrittController::class, 'matrix'])->name('fortschritt');
                        Route::get('/{wpPlan}/fortschritt/daten', [WpFortschrittController::class, 'matrixDaten'])->name('fortschritt.daten');
                        Route::post('/{wpPlan}/fortschritt/mehrere', [WpFortschrittController::class, 'mehrere'])->name('fortschritt.mehrere');
                        Route::post('/status', [WpFortschrittController::class, 'setzen'])->name('status.setzen');
                        Route::get('/schueler/{schueler}/woche', [WpFortschrittController::class, 'schuelerWoche'])->name('schueler.woche');
                        Route::get('/klasse/{klasse}/woche', [WpFortschrittController::class, 'klasseWoche'])->name('klasse.woche');
                    });

                    // Schreiben (create wochenplan)
                    Route::middleware('permission:create wochenplan')->group(function () {
                        Route::get('/create', [WpPlanController::class, 'create'])->name('create');
                        // Import von Word-Wochenplänen (.docx nach der Papiervorlage)
                        Route::get('/import', [\App\Http\Controllers\Wochenplan\WpImportController::class, 'formular'])->name('import');
                        Route::post('/import', [\App\Http\Controllers\Wochenplan\WpImportController::class, 'vorschau'])->name('import.vorschau');
                        Route::get('/import/{token}', [\App\Http\Controllers\Wochenplan\WpImportController::class, 'anzeigen'])->name('import.anzeigen')->where('token', '[A-Za-z0-9]{24}');
                        Route::post('/import/{token}', [\App\Http\Controllers\Wochenplan\WpImportController::class, 'importieren'])->name('import.ausfuehren')->where('token', '[A-Za-z0-9]{24}');
                        Route::post('/', [WpPlanController::class, 'store'])->name('store');
                        Route::get('/{wpPlan}/edit', [WpPlanController::class, 'edit'])->name('edit');
                        Route::put('/{wpPlan}', [WpPlanController::class, 'update'])->name('update');
                        Route::delete('/{wpPlan}', [WpPlanController::class, 'destroy'])->name('destroy');

                        Route::post('/{wpPlan}/duplizieren', [WpPlanController::class, 'duplizieren'])->name('duplizieren');
                        Route::post('/{wpPlan}/fortschreiben', [WpPlanController::class, 'fortschreiben'])->name('fortschreiben');
                        Route::get('/{wpPlan}/schuelerplan/create', [WpPlanController::class, 'createSchuelerplan'])->name('schuelerplan.create');
                        Route::post('/{wpPlan}/schuelerplan', [WpPlanController::class, 'storeSchuelerplan'])->name('schuelerplan.store');

                        // Fächer
                        Route::post('/{wpPlan}/faecher', [WpInhaltController::class, 'fachHinzufuegen'])->name('fach.add');
                        Route::post('/{wpPlan}/faecher/sortieren', [WpInhaltController::class, 'faecherSortieren'])->name('fach.reorder');
                        Route::put('/{wpPlan}/faecher/{wpPlanFach}', [WpInhaltController::class, 'fachAendern'])->name('fach.update');
                        Route::delete('/{wpPlan}/faecher/{wpPlanFach}', [WpInhaltController::class, 'fachEntfernen'])->name('fach.remove');

                        // Aufgaben
                        Route::post('/{wpPlan}/faecher/{wpPlanFach}/aufgaben', [WpInhaltController::class, 'aufgabeAnlegen'])->name('aufgabe.store');
                        Route::post('/{wpPlan}/faecher/{wpPlanFach}/tagebuch', [WpInhaltController::class, 'tagebuchUebernehmen'])->name('aufgabe.from-diary');
                        Route::post('/{wpPlan}/aufgaben/sortieren', [WpInhaltController::class, 'aufgabenSortieren'])->name('aufgabe.reorder');
                        Route::put('/{wpPlan}/aufgaben/{wpAufgabe}', [WpInhaltController::class, 'aufgabeAendern'])->name('aufgabe.update');
                        Route::delete('/{wpPlan}/aufgaben/{wpAufgabe}', [WpInhaltController::class, 'aufgabeLoeschen'])->name('aufgabe.destroy');
                        Route::post('/{wpPlan}/aufgaben/{wpAufgabe}/bibliothek', [WpBibliothekController::class, 'ausAufgabe'])->name('aufgabe.bibliothek');

                        // Tägliche Übungen
                        Route::post('/{wpPlan}/uebungen/schalten', [WpInhaltController::class, 'uebungenSchalten'])->name('taegliche-uebungen.toggle');
                        Route::post('/{wpPlan}/uebungen/sortieren', [WpInhaltController::class, 'uebungenSortieren'])->name('taegliche-uebungen.reorder');
                        Route::post('/{wpPlan}/uebungen', [WpInhaltController::class, 'uebungAnlegen'])->name('taegliche-uebungen.store');
                        Route::put('/{wpPlan}/uebungen/{wpTaeglicheUebung}', [WpInhaltController::class, 'uebungAendern'])->name('taegliche-uebungen.update');
                        Route::delete('/{wpPlan}/uebungen/{wpTaeglicheUebung}', [WpInhaltController::class, 'uebungLoeschen'])->name('taegliche-uebungen.destroy');

                        // Abgleich Kinderplan ↔ Klassenplan
                        Route::get('/{wpPlan}/abgleich', [WpInhaltController::class, 'abgleichVorschau'])->name('abgleich.vorschau');
                        Route::post('/{wpPlan}/abgleich', [WpInhaltController::class, 'abgleichen'])->name('abgleich');

                        // Arbeitsblätter (Nextcloud)
                        Route::post('/{wpPlan}/dateien', [WpDateiController::class, 'store'])->name('dateien.store');
                        Route::delete('/{wpPlan}/dateien/{wpDatei}', [WpDateiController::class, 'destroy'])->name('dateien.destroy');
                        // Angepasste Arbeitsblätter: Fassung für Kinder mit Sehprofil erzeugen
                        Route::post('/{wpPlan}/dateien/{wpDatei}/anpassen', [WpDateiController::class, 'anpassen'])->name('dateien.anpassen');
                        Route::post('/{wpPlan}/ablage/erneut', [WpDateiController::class, 'erneut'])->name('ablage.erneut');
                        Route::get('/{wpPlan}/nextcloud', [WpDateiController::class, 'nextcloudListe'])->name('nextcloud.liste');
                        Route::post('/{wpPlan}/nextcloud', [WpDateiController::class, 'nextcloudVerknuepfen'])->name('nextcloud.verknuepfen');

                        // Vorlagen
                        Route::prefix('vorlagen')->name('vorlagen.')->group(function () {
                            Route::get('/', [WpVorlageController::class, 'index'])->name('index');
                            Route::post('/{wpPlan}/speichern', [WpVorlageController::class, 'alsVorlageSpeichern'])->name('speichern');
                            Route::post('/{wpPlan}/erstellen', [WpVorlageController::class, 'vonVorlageErstellen'])->name('erstellen');
                            Route::delete('/{wpPlan}', [WpVorlageController::class, 'destroy'])->name('destroy');
                        });

                        // Aufgaben-Bibliothek
                        Route::get('/bibliothek', [WpBibliothekController::class, 'index'])->name('bibliothek.index');
                        Route::post('/bibliothek', [WpBibliothekController::class, 'store'])->name('bibliothek.store');
                        Route::delete('/bibliothek/{wpBaustein}', [WpBibliothekController::class, 'destroy'])->name('bibliothek.destroy');
                    });

                    // Einstellungen (Nextcloud-Ablage, Tagebuch-Anbindung)
                    Route::middleware('permission:edit settings')->prefix('einstellungen')->group(function () {
                        Route::get('/', [WpEinstellungenController::class, 'index'])->name('einstellungen');
                        Route::post('/', [WpEinstellungenController::class, 'update'])->name('einstellungen.update');
                        Route::post('/vorschau', [WpEinstellungenController::class, 'vorschau'])->name('einstellungen.vorschau');
                        Route::post('/neu-ablegen', [WpEinstellungenController::class, 'neuAblegen'])->name('einstellungen.neu-ablegen');
                        Route::post('/schulschrift/laden', [WpEinstellungenController::class, 'schulschriftLaden'])->name('einstellungen.schulschrift.laden');
                        Route::post('/schulschrift', [WpEinstellungenController::class, 'schulschriftHochladen'])->name('einstellungen.schulschrift.hochladen');
                        Route::delete('/schulschrift', [WpEinstellungenController::class, 'schulschriftEntfernen'])->name('einstellungen.schulschrift.entfernen');
                        Route::get('/schulschrift/probe', [WpEinstellungenController::class, 'schulschriftProbe'])->name('einstellungen.schulschrift.probe');
                    });

                    // Fächer-Katalog (manage wochenplan-faecher)
                    Route::middleware('permission:manage wochenplan-faecher')
                        ->prefix('faecher')->name('faecher.')->group(function () {
                            Route::get('/', [WpFachController::class, 'index'])->name('index');
                            Route::post('/', [WpFachController::class, 'store'])->name('store');
                            Route::post('/{wpFach}', [WpFachController::class, 'update'])->name('update');
                            Route::delete('/{wpFach}', [WpFachController::class, 'destroy'])->name('destroy');
                        });

                    // Formatvorlagen (manage wochenplan-formatvorlagen)
                    Route::middleware('permission:manage wochenplan-formatvorlagen')
                        ->prefix('formatvorlagen')->name('formatvorlagen.')->group(function () {
                            Route::get('/', [WpFormatvorlageController::class, 'index'])->name('index');
                            Route::get('/create', [WpFormatvorlageController::class, 'create'])->name('create');
                            Route::post('/', [WpFormatvorlageController::class, 'store'])->name('store');
                            Route::get('/{wpFormatvorlage}/edit', [WpFormatvorlageController::class, 'edit'])->name('edit');
                            Route::put('/{wpFormatvorlage}', [WpFormatvorlageController::class, 'update'])->name('update');
                            Route::delete('/{wpFormatvorlage}', [WpFormatvorlageController::class, 'destroy'])->name('destroy');
                            Route::get('/{wpFormatvorlage}/vorschau', [WpFormatvorlageController::class, 'vorschau'])->name('vorschau');
                            Route::post('/vorschau-html', [WpFormatvorlageController::class, 'vorschauHtml'])->name('vorschau-html');
                            Route::post('/{wpFormatvorlage}/kopieren', [WpFormatvorlageController::class, 'kopieren'])->name('kopieren');
                        });
                });

                //Klassen
                Route::group(['middleware' => ['permission:edit klassen']], function () {
                    Route::resource('klassen', KlasseController::class);
                    // Schüler Verwaltung
                    Route::get('schueler/import', [SchuelerController::class, 'importForm'])->name('schueler.import.form');
                    Route::post('schueler/import', [SchuelerController::class, 'import'])->name('schueler.import');
                    Route::post('klassen/{klasse}/schueler', [SchuelerController::class, 'store'])->name('schueler.store');
                    Route::get('schueler/{schueler}/edit', [SchuelerController::class, 'edit'])->name('schueler.edit');
                    Route::put('schueler/{schueler}', [SchuelerController::class, 'update'])->name('schueler.update');
                    Route::delete('schueler/{schueler}', [SchuelerController::class, 'destroy'])->name('schueler.destroy');
                });

                // Zeitraster-Verwaltung (TODO-10)
                Route::middleware('permission:manage zeitraster')->group(function () {
                    Route::resource('zeitraster', \App\Http\Controllers\ZeitrasterController::class)
                        ->except('show');
                    Route::post('zeitraster/{zeitraster}/standard',
                        [\App\Http\Controllers\ZeitrasterController::class, 'markStandard'])
                        ->name('zeitraster.markStandard');
                });

                //absences
                Route::middleware(['permission:view absences'])->group(function () {
                    Route::get('absences', [AbsenceController::class, 'index'])->middleware(['permission:view old absences'])->name('absences.index');
                    Route::post('absences', [AbsenceController::class, 'store'])->name('absences.store');
                    Route::get('absences/export', [AbsenceController::class, 'export'])->middleware(['permission:export absence'])->name('absences.export');
                    // Löschen nur per DELETE (früher GET-Link ohne CSRF-Schutz)
                    Route::delete('absences/serie/{serie}', [AbsenceController::class, 'destroySerie'])->name('absences.serie.destroy');
                    Route::delete('absences/{absence}', [AbsenceController::class, 'destroy'])->name('absences.destroy');
                    // Früheres Abwesenheits-Abo → Benachrichtigungs-Einstellungen (alte Links/Lesezeichen)
                    Route::get('absences/abo/{type}', fn () => redirect()->route('benachrichtigungen.einstellungen'));
                });

                // Krankmeldungen: Krankenscheine, Auswertungen, Export (Änderungen nur per POST/DELETE)
                Route::middleware(['permission:manage sick_notes'])->group(function () {
                    Route::get('sick_notes', [KrankmeldungController::class, 'index'])->name('sick_notes.index');
                    Route::get('sick_notes/export', [KrankmeldungController::class, 'export'])->name('sick_notes.export');
                    Route::get('sick_notes/export/user/{user}', [KrankmeldungController::class, 'exportPerson'])->name('sick_notes.export.user');
                    Route::post('sick_notes/{absence}/schein', [KrankmeldungController::class, 'scheinErfassen'])->name('sick_notes.schein');
                    Route::delete('sick_notes/{absence}/schein', [KrankmeldungController::class, 'scheinEntfernen'])->name('sick_notes.schein.entfernen');
                    Route::post('sick_notes/{absence}/pflicht', [KrankmeldungController::class, 'pflicht'])->name('sick_notes.pflicht');
                });

                //Inventar
                Route::prefix('inventory')->middleware(['permission:edit inventar'])->group(function () {
                    Route::get('locations/import', [LocationController::class, 'showImport']);
                    Route::post('locations/import', [LocationController::class, 'import']);
                    Route::post('locations/print', [LocationController::class, 'print']);

                    Route::post('items/search', [ItemsController::class, 'index']);
                    Route::post('items/print', [ItemsController::class, 'print']);
                    Route::post('items/import', [ItemsController::class, 'import']);

                    Route::get('items/import', [ItemsController::class, 'showImport']);

                    Route::resource('locations', LocationController::class);
                    Route::resource('lieferanten', \App\Http\Controllers\Inventory\LieferantController::class);
                    Route::resource('items', ItemsController::class);
                    Route::resource('categories', \App\Http\Controllers\Inventory\CategoryController::class)->names([
                        'index' => 'inventory.categories.index',
                        'store' => 'inventory.categories.store',
                        'show' => 'inventory.categories.show',
                        'update' => 'inventory.categories.update',
                        'destroy' => 'inventory.categories.destroy',
                    ]);
                    Route::resource('locationtype', LocationTypeController::class);

                });

                //Vertretungen planen
                Route::group(['middleware' => ['permission:edit vertretungen']], function () {
                    Route::get('vertretungen', [VertretungController::class, 'edit']);
                    Route::get('vertretungen/archiv/{dateStart?}/{dateEnd?}', [VertretungController::class, 'archiv']);
                    Route::post('vertretungen', [VertretungController::class, 'store']);
                    Route::post('vertretungen/createPDF', [VertretungController::class, 'exportPDF']);
                    Route::post('export/vertretungen', [VertretungController::class, 'export']);
                    Route::get('vertretungen/{vertretung}/copy', [VertretungController::class, 'copy']);
                    Route::get('vertretungen/{vertretung}/edit', [VertretungController::class, 'edit']);
                    Route::put('vertretungen/{vertretung}', [VertretungController::class, 'update']);
                    Route::delete('vertretungen/{vertretung}', [VertretungController::class, 'destroy']);
                    Route::get('vertretungen/{date}/generate-doc', [VertretungController::class, 'generateDoc']);
                    Route::get('vertretungen/{startDate}/generate-pdf/{endDate?}', [VertretungController::class, 'generatePDF']);
                    Route::post('dailyNews', [DailyNewsController::class, 'store']);
                    Route::get('dailyNews', [DailyNewsController::class, 'index']);
                    Route::delete('dailyNews/{dailyNews}', [DailyNewsController::class, 'destroy']);
                    Route::get('weeks', [VertretungsplanWeekController::class, 'index']);
                    Route::get('weeks/change/{week}', [VertretungsplanWeekController::class, 'update']);
                    Route::delete('weeks/delete/{week}', [VertretungsplanWeekController::class, 'destroy']);

                    //Abwesenheiten Vertretungsplan
                    Route::get('abwesenheiten', [VertretungsplanAbsenceController::class, 'index'])->name('vertretungsplan.absences.index');
                    Route::post('abwesenheiten', [VertretungsplanAbsenceController::class, 'store']);
                    Route::delete('vertretungsplan/abwesenheit/{absence}/delete', [VertretungsplanAbsenceController::class, 'destroy']);
                });

                //Subscriptions
                Route::get('subscription/{type}/{id}', [SubscriptionController::class, 'add']);
                Route::get('subscription/{type}/{id}/remove', [SubscriptionController::class, 'remove']);

                Route::get('/home', [HomeController::class, 'index'])->name('home');
                Route::get('/', [HomeController::class, 'index']);
                Route::post('cards/disable', [DashboardController::class, 'disableCard']);

                // Nachrichten (Dashboard + Gruppen, Lesebestätigung) – Zugriff über PostPolicy
                Route::resource('posts', PostsController::class)->whereNumber('post');
                Route::prefix('posts/{post}')->whereNumber('post')->name('posts.')->group(function () {
                    Route::post('release', [PostsController::class, 'release'])->name('release');
                    Route::post('archive', [PostsController::class, 'archive'])->name('archive');
                    Route::post('restore', [PostsController::class, 'restore'])->name('restore');
                    Route::post('confirm', [PostsController::class, 'confirm'])->name('confirm');
                    Route::post('remind', [PostsController::class, 'remind'])->name('remind');
                    Route::get('bestaetigungen', [PostsController::class, 'confirmations'])->name('confirmations');
                    Route::get('bestaetigungen/excel', [PostsController::class, 'confirmationsExcel'])->name('confirmations.excel');
                    Route::get('bestaetigungen/pdf', [PostsController::class, 'confirmationsPdf'])->name('confirmations.pdf');
                    Route::get('dateien/{media}', [PostsController::class, 'file'])->whereNumber('media')->name('files');
                    Route::delete('dateien/{media}', [PostsController::class, 'removeFile'])->whereNumber('media')->name('files.destroy');
                });


                //globale Suche
                Route::post('search/search', [SearchController::class, 'searchGlobal']);
                Route::get('search', [SearchController::class, 'globalSearch']);


                // Meetings gruppenübergreifend (Gruppen-Meetings + freie Besprechungen).
                // Muss vor den {groupname}-Routen stehen, sonst greifen z. B. {groupname}/archive.
                Route::prefix('meetings')->where(['meeting' => '[0-9]+', 'theme' => '[0-9]+', 'task' => '[0-9]+', 'protocol' => '[0-9]+'])->group(function () {
                    Route::get('/', [\App\Http\Controllers\Meetings\MeetingOverviewController::class, 'index'])->name('meetings.overview');
                    Route::get('archive', [\App\Http\Controllers\Meetings\MeetingOverviewController::class, 'archive'])->name('meetings.archive');
                    Route::post('/', [\App\Http\Controllers\Meetings\MeetingOverviewController::class, 'store'])->name('meetings.create');

                    Route::get('{meeting}', [\App\Http\Controllers\Meetings\MeetingDetailController::class, 'show'])->name('meetings.show');
                    Route::put('{meeting}', [\App\Http\Controllers\Meetings\MeetingDetailController::class, 'update'])->name('meetings.details.update');
                    Route::delete('{meeting}', [\App\Http\Controllers\Meetings\MeetingDetailController::class, 'destroy'])->name('meetings.details.destroy');
                    Route::post('{meeting}/cancel', [\App\Http\Controllers\Meetings\MeetingDetailController::class, 'cancel'])->name('meetings.details.cancel');
                    Route::post('{meeting}/reactivate', [\App\Http\Controllers\Meetings\MeetingDetailController::class, 'reactivate'])->name('meetings.details.reactivate');
                    Route::post('{meeting}/invite', [\App\Http\Controllers\Meetings\MeetingDetailController::class, 'invite'])->name('meetings.details.invite');
                    Route::post('{meeting}/roles', [\App\Http\Controllers\Meetings\MeetingDetailController::class, 'storeTask'])->name('meetings.details.tasks.store');
                    Route::delete('{meeting}/roles/{task}', [\App\Http\Controllers\Meetings\MeetingDetailController::class, 'destroyTask'])->name('meetings.details.tasks.destroy');

                    Route::post('{meeting}/agenda', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'store'])->name('meetings.agenda.store');
                    Route::delete('{meeting}/agenda/{theme}', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'remove'])->name('meetings.agenda.remove');
                    Route::get('{meeting}/agenda/{theme}', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'show'])->name('meetings.themes.show');
                    Route::put('{meeting}/agenda/{theme}/group', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'move'])->name('meetings.themes.move');
                    Route::post('{meeting}/agenda/{theme}/protocols', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'storeProtocol'])->name('meetings.themes.protocols.store');
                    Route::put('{meeting}/agenda/{theme}/protocols/{protocol}', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'updateProtocol'])->name('meetings.themes.protocols.update');
                    Route::post('{meeting}/agenda/{theme}/tasks', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'storeTask'])->name('meetings.themes.tasks.store');
                    Route::put('{meeting}/agenda/{theme}', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'update'])->name('meetings.themes.update');
                    Route::post('{meeting}/agenda/{theme}/reopen', [\App\Http\Controllers\Meetings\MeetingThemeController::class, 'reopen'])->name('meetings.themes.reopen');

                    Route::post('{meeting}/presence', [\App\Http\Controllers\Meetings\MeetingPresenceController::class, 'store'])->name('meetings.presence.store');
                    Route::post('{meeting}/presence/guests', [\App\Http\Controllers\Meetings\MeetingPresenceController::class, 'addGuest'])->name('meetings.presence.guests.store');
                    Route::delete('{meeting}/presence/{presence}', [\App\Http\Controllers\Meetings\MeetingPresenceController::class, 'deleteGuest'])->whereNumber('presence')->name('meetings.presence.guests.destroy');

                    Route::get('{meeting}/protocol', [\App\Http\Controllers\Meetings\MeetingProtocolController::class, 'show'])->name('meetings.protocol.show');
                    Route::post('{meeting}/protocol/pdf', [\App\Http\Controllers\Meetings\MeetingProtocolController::class, 'pdf'])->name('meetings.protocol.pdf');

                });

                //recurring Themes
                Route::middleware('permission:manage recurring themes')->group(function () {
                    Route::resource('{groupname}/themes/recurring', RecurringThemeController::class)->except('show');
                    Route::get('{groupname}/themes/recurring/file/{media}/delete', [ImageController::class, 'removeImage']);
                    Route::get('themes/recurring/start/{now?}', [RecurringThemeController::class, 'createNewThemes']);
                });

                //Meetings
                Route::get('{group}/meetings', [MeetingController::class, 'index'])->name('meetings.index');
                Route::post('{group}/meetings/store', [MeetingController::class, 'store'])->name('meetings.store');
                Route::get('{group}/meetings/{meeting}/edit', [MeetingController::class, 'edit'])->name('meetings.edit');
                Route::put('{group}/meetings/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
                Route::post('{group}/meetings/{meeting}/cancel', [MeetingController::class, 'cancelMeeting'])->name('meetings.cancel');
                Route::post('{group}/meetings/{meeting}/reactivate', [MeetingController::class, 'reactivateMeeting'])->name('meetings.reactivate');
                Route::delete('{group}/meetings/{meeting}', [MeetingController::class, 'destroy'])->name('meetings.destroy');
                Route::get('{groupname}/meetings/past', [\App\Http\Controllers\MeetingController::class, 'past'])->name('meetings.past');

                //Meeting-Themen anlegen/zuweisen
                Route::post('{group}/meetings/{meeting}/themes', [App\Http\Controllers\MeetingController::class, 'storeTheme'])->name('meetings.themes.store');
                // Thema von Meeting entfernen
                Route::delete('{group}/meetings/{meeting}/themes/{theme}', [App\Http\Controllers\MeetingController::class, 'removeTheme'])->name('meetings.themes.remove');
                Route::post('{group}/meetings/{meeting}/invite', [App\Http\Controllers\MeetingController::class, 'sendInvitation'])->name('meetings.invite');

                // Aufgaben-Management für Meetings
                Route::get('{group}/meetings/{meeting}/tasks', [MeetingController::class, 'tasks'])->name('meetings.tasks');
                Route::post('{group}/meetings/{meeting}/tasks', [MeetingController::class, 'addTask'])->name('meetings.tasks.add');
                Route::put('{group}/meetings/{meeting}/tasks/{task}', [MeetingController::class, 'updateTask'])->name('meetings.tasks.update');
                Route::delete('{group}/meetings/{meeting}/tasks/{task}', [MeetingController::class, 'deleteTask'])->name('meetings.tasks.delete');
                Route::post('{group}/assign-themes/{meeting}', [\App\Http\Controllers\MeetingController::class, 'assignAllThemesForDate'])->name('meetings.assignThemes');


                //Themes
                // Verwaltung archivierter (soft-gelöschter) Theme-Dateien (vor der Resource registrieren!)
                Route::middleware('permission:unarchive theme')->group(function () {
                    Route::get('themes/archived-files', [ThemeController::class, 'archivedFiles'])->name('themes.archivedFiles');
                    Route::put('themes/archived-files/{media}/restore', [ThemeController::class, 'restoreFile'])->name('themes.files.restore');
                    Route::delete('themes/archived-files/{media}', [ThemeController::class, 'forceDeleteFile'])->name('themes.files.forceDelete');
                });
                Route::resource('{groupname}/themes', ThemeController::class);
                Route::get('{groupname}/themes/create/{speicher?}', [ThemeController::class, 'create']);
                Route::post('{groupname}/move/themes', [ThemeController::class, 'moveAllThemes']);
                Route::get('{groupname}/move/theme/{theme}/{newDate}/{redirect}', [ThemeController::class, 'move']);
                Route::get('{groupname}/memory/{theme}', [ThemeController::class, 'memoryTheme']);
                Route::get('{groupname}/memory', [ThemeController::class, 'memory']);
                Route::get('{groupname}/view/{viewType}', [ThemeController::class, 'setView']);
                Route::get('{groupname}/archive/{month?}', [ThemeController::class, 'archive']);
                Route::get('unarchiv/{theme}', [ThemeController::class, 'unArchive'])->middleware('permission:unarchive theme');
                Route::post('{groupname}/themes/{theme}/close', [ThemeController::class, 'closeTheme'])->name('themes.close');
                Route::post('{groupname}/themes/{theme}/reopen', [ThemeController::class, 'reopen'])->name('themes.reopen');
                Route::get('{groupname}/themes/{theme}/activate', [ThemeController::class, 'activate']);
                // Datei eines Themas archivieren (Soft-Löschen) + Protokollvermerk
                Route::delete('{groupname}/themes/{theme}/files/{media}', [ThemeController::class, 'archiveFile'])->name('themes.files.archive');
                Route::post('share/{theme}', [ShareController::class, 'shareTheme']);
                Route::get('theme/{theme}/assign/{user}', [ThemeController::class, 'assgin_to']);
                Route::get('theme/{theme}/change/group/{group}', [ThemeController::class, 'change_group']);
                Route::delete('share/{theme}', [ShareController::class, 'removeShare']);

                // Umfragen in Themen (Gruppen- und Meeting-Themen), Regeln: UmfrageService
                Route::get('themen/{theme}/umfragen/neu', [UmfrageController::class, 'create'])->name('umfragen.create');
                Route::post('themen/{theme}/umfragen', [UmfrageController::class, 'store'])->name('umfragen.store');
                Route::get('umfragen/{umfrage}', [UmfrageController::class, 'show'])->name('umfragen.show');
                Route::get('umfragen/{umfrage}/bearbeiten', [UmfrageController::class, 'edit'])->name('umfragen.edit');
                Route::put('umfragen/{umfrage}', [UmfrageController::class, 'update'])->name('umfragen.update');
                Route::delete('umfragen/{umfrage}', [UmfrageController::class, 'destroy'])->name('umfragen.destroy');
                Route::post('umfragen/{umfrage}/antworten', [UmfrageController::class, 'antworten'])->name('umfragen.antworten');
                Route::post('umfragen/{umfrage}/beenden', [UmfrageController::class, 'beenden'])->name('umfragen.beenden');
                Route::post('umfragen/{umfrage}/zuruecksetzen', [UmfrageController::class, 'zuruecksetzen'])->name('umfragen.zuruecksetzen');
                Route::post('umfragen/{umfrage}/erinnern', [UmfrageController::class, 'erinnern'])->name('umfragen.erinnern');
                Route::get('umfragen/{umfrage}/export/{format}', [UmfrageController::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->name('umfragen.export');
                // Alte Links (vor dem Neubau) auf die übernommene Umfrage umleiten
                Route::get('{groupname}/themes/{theme}/survey/{survey}', [UmfrageController::class, 'altlink'])->whereNumber('survey');

                //Anwesenheit
                Route::get('{groupname}/presence/{date?}', [PresenceController::class, 'index']);
                Route::post('{groupname}/presences/add', [PresenceController::class, 'store']);
                Route::post('{groupname}/presences/addGuest', [PresenceController::class, 'addGuest']);
                Route::get('{groupname}/presences/{presence}/deleteGuest', [PresenceController::class, 'deleteGuest']);

                //Prioritäten
                Route::post('priorities', [PriorityController::class, 'store']);
                Route::get('priorities/{theme}', [PriorityController::class, 'delete'])->name('priorities.delete');

                //Protocols
                Route::get('{groupname}/protocols/{theme}', [ProtocolController::class, 'create']);
                Route::post('{groupname}/protocols/{theme}', [ProtocolController::class, 'store']);
                Route::get('{groupname}/protocols/{protocol}/edit', [ProtocolController::class, 'edit']);
                Route::get('{groupname}/export/{date?}/', [ProtocolController::class, 'showDailyProtocol']);
                Route::post('{groupname}/export/{date}/download', [ProtocolController::class, 'createSheet']);
                Route::post('{groupname}/export/{date}/pdf', [ProtocolController::class, 'exportPdf']);
                Route::put('{groupname}/protocols/{protocol}/', [ProtocolController::class, 'update']);

                Route::post('{groupname}/search', [SearchController::class, 'search']);
                Route::get('{groupname}/search', [SearchController::class, 'show']);
                Route::get('{groupname}/nachrichten', [PostsController::class, 'gruppe'])->name('groups.posts');


                Route::delete('image/{media}', [ImageController::class, 'removeImageFromPost']);

                //Roles and permissions
                Route::group(['middleware' => ['permission:edit permissions']], function () {
                    Route::get('roles', [RolesController::class, 'edit']);
                    Route::get('roles/{role_id}/remove/{rolename}', [RolesController::class, 'delete']);
                    Route::put('roles', [RolesController::class, 'update']);
                    Route::post('roles', [RolesController::class, 'store']);
                    Route::post('roles/permission', [RolesController::class, 'storePermission']);
                    Route::post('roles/assign-to-group', [RolesController::class, 'assignToGroup']);

                    Route::get('user', [UserController::class, 'index']);
                });

                //themeTypes
                Route::group(['middleware' => ['permission:create types']], function () {
                    Route::get('types', [\App\Http\Controllers\TypController::class, 'index']);
                    Route::post('types', [\App\Http\Controllers\TypController::class, 'store']);
                });

                // Geburtstage aus Excel übernehmen (vor der Resource-Route registrieren)
                Route::get('users/import/geburtstage', [\App\Http\Controllers\GeburtstagImportController::class, 'index'])->name('users.geburtstage.index');
                Route::get('users/import/geburtstage/vorlage', [\App\Http\Controllers\GeburtstagImportController::class, 'vorlage'])->name('users.geburtstage.vorlage');
                Route::post('users/import/geburtstage', [\App\Http\Controllers\GeburtstagImportController::class, 'vorschau'])->name('users.geburtstage.vorschau');
                Route::get('users/import/geburtstage/{token}', [\App\Http\Controllers\GeburtstagImportController::class, 'show'])->where('token', '[A-Za-z0-9]{32}')->name('users.geburtstage.show');
                Route::post('users/import/geburtstage/{token}', [\App\Http\Controllers\GeburtstagImportController::class, 'store'])->where('token', '[A-Za-z0-9]{32}')->name('users.geburtstage.store');
                //User-Route
                Route::resource('users', UserController::class);
                Route::get('importuser', [UserController::class, 'importFromElternInfoBoard']);
                Route::post('import/users', [UserController::class, 'importFromXLS']);
                Route::get('import/users/file', [UserController::class, 'downloadImportFile']);
                Route::get('import/users', [UserController::class, 'import']);

                Route::get('users/restore/{user_id}', [UserController::class, 'restore']);

                // Löschkonzept: Übergabe und Deaktivierung (Stufe 1)
                Route::middleware('permission:edit users')->group(function () {
                    Route::get('users/{user_id}/deactivate', [\App\Http\Controllers\UserDeletionController::class, 'deactivateForm']);
                    Route::post('users/{user_id}/deactivate', [\App\Http\Controllers\UserDeletionController::class, 'deactivate']);
                });

                // Löschkonzept: Ausgeschiedene Mitarbeiter, Anonymisierung (Stufe 2) und endgültige Löschung (Stufe 3)
                Route::prefix('user-deletion')->group(function () {
                    Route::get('/', [\App\Http\Controllers\UserDeletionController::class, 'index'])
                        ->middleware('permission:manage user deletion|view archived personal');

                    Route::middleware('permission:manage user deletion')->group(function () {
                        Route::get('{user_id}/stage/{stage}', [\App\Http\Controllers\UserDeletionController::class, 'confirm'])->whereIn('stage', ['2', '3']);
                        Route::post('{user_id}/anonymize', [\App\Http\Controllers\UserDeletionController::class, 'anonymize']);
                        Route::post('{user_id}/purge', [\App\Http\Controllers\UserDeletionController::class, 'purge']);
                        Route::post('{user_id}/keep', [\App\Http\Controllers\UserDeletionController::class, 'keep']);
                        Route::post('{user_id}/legal-hold', [\App\Http\Controllers\UserDeletionController::class, 'legalHold']);
                    });
                });


                //Gruppen-Route
                Route::get('groups', [GroupController::class, 'index']);
                Route::get('groups/{group}/edit', [GroupController::class, 'edit']);
                Route::post('groups', [GroupController::class, 'store']);
                Route::patch('groups/{group}', [GroupController::class, 'update']);
                Route::put('{groupname}/addUser', [GroupController::class, 'addUser']);
                Route::delete('{groupname}/removeUser', [GroupController::class, 'removeUser']);


                //Tasks
                Route::post('{groupname}/{theme}/tasks', [TaskController::class, 'store'])->name('themes.tasks.store');
                Route::get('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
                Route::delete('theme-tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');

                //Push-Notification
                Route::post('push', [PushController::class, 'store'])->name('push.store');
                Route::delete('push', [PushController::class, 'destroy'])->name('push.destroy');
                Route::post('push/test', [PushController::class, 'test'])->middleware('throttle:5,1')->name('push.test');

                Route::group(['middlewareGroups' => ['role:Admin']], function () {
                    Route::get('showUser/{id}', [UserController::class, 'loginAsUser']);
                });

                Route::get('logoutAsUser', function () {
                    if (session()->has('ownID')) {
                        \Illuminate\Support\Facades\Auth::loginUsingId(session()->pull('ownID'));
                    }

                    return redirect(url('/'));
                });

                //Terminlisten
                Route::get('listen', [ListenController::class, 'index']);
                Route::post('listen', [ListenController::class, 'store']);
                Route::get('listen/create', [ListenController::class, 'create']);
                Route::get('listen/{terminListe}', [ListenController::class, 'show']);
                Route::get('listen/{terminListe}/edit', [ListenController::class, 'edit']);
                Route::put('listen/{terminListe}', [ListenController::class, 'update']);
                Route::get('listen/{liste}/activate', [ListenController::class, 'activate']);
                Route::get('listen/{liste}/refresh', [ListenController::class, 'refresh']);
                Route::get('listen/{liste}/archiv', [ListenController::class, 'archiv']);
                Route::get('listen/{liste}/deactivate', [ListenController::class, 'deactivate']);
                Route::get('listen/{liste}/export', [ListenController::class, 'pdf']);
                Route::get('listen/{terminListe}/auswahl', [ListenController::class, 'auswahl']);
                Route::post('eintragungen/{liste}/store', [ListenTerminController::class, 'store']);
                Route::put('eintragungen/{listen_termine}', [ListenTerminController::class, 'update']);
                Route::delete('eintragungen/{listen_termine}', [ListenTerminController::class, 'destroy']);
                Route::delete('eintragungen/absagen/{listen_termine}', [ListenTerminController::class, 'absagen']);

                //Prozesse
                Route::prefix('procedure')->group(function () {
                    Route::get('/', [ProcedureController::class, 'index']);

                    // ─── Phase 4: Legacy-URLs → HTTP-Redirect (kein JS-Umweg mehr) ───
                    Route::get('/template',   fn() => redirect(url('procedure') . '#templates'));
                    Route::get('/recurring',  fn() => redirect(url('procedure') . '#automation'));
                    Route::get('/positions',  fn() => redirect(url('procedure') . '#automation'));

                    Route::post('/recurring', [RecurringProcedureController::class, 'store']);
                    Route::delete('/recurring/{recurringProcedure}', [RecurringProcedureController::class, 'destroy']);

                    //Procedures
                    Route::post('create/template', [ProcedureController::class, 'storeTemplate']);
                    Route::get('{procedure}/edit', [ProcedureController::class, 'edit']);
                    Route::get('{procedure}/start', [ProcedureController::class, 'start']);
                    // ─── Phase 4: GET-Mutation entfernt – jetzt POST ─────────────────
                    Route::post('{procedure}/end', [ProcedureController::class, 'endProcedure']);
                    Route::post('{procedure}/start', [ProcedureController::class, 'startNow']);
                    Route::put('{procedure}/update', [ProcedureController::class, 'updateProcedure']);
                    Route::get('step/{step}/edit', [ProcedureController::class, 'editStep']);
                    Route::delete('step/{step}/delete', [ProcedureController::class, 'destroy']);
                    Route::put('step/{step}', [ProcedureController::class, 'storeStep']);
                    Route::post('step/addUser', [ProcedureController::class, 'addUser']);

                    //Step
                    Route::post('{procedure}/step', [ProcedureController::class, 'addStep']);
                    Route::put('step/{step}/done', [ProcedureController::class, 'done']);
                    // Phase 4: GET /stepMail entfernt – Erinnerung läuft nur via Scheduler

                    // REST-konforme Routen (Phase 1 – jetzt primär)
                    Route::delete('{procedure}', [ProcedureController::class, 'delete']);
                    Route::delete('step/{step}/users/{user}', [ProcedureController::class, 'removeUser']);
                    Route::post('recurring/{recurringProcedure}/trigger', [RecurringProcedureController::class, 'start']);

                    //positions – GET /positions ist jetzt Redirect (oben definiert)
                    Route::post('/positions/{position}/add', [PositionsController::class, 'addUser']);
                    // Phase 4: GET /positions/remove → DELETE
                    Route::delete('/positions/{positions}/remove/{users}', [PositionsController::class, 'removeUser']);

                    //Categories
                    Route::post('categories', [CategoryController::class, 'store']); //Categories
                    Route::post('position', [PositionsController::class, 'store']);

                    // ─── Phase 1: JSON-API (Read-only, für neues Tailwind/Alpine-Frontend) ───
                    Route::prefix('api')->group(function () {
                        Route::get('templates',  [\App\Http\Controllers\Procedure\ProcedureApiController::class, 'templates']);
                        Route::get('active',     [\App\Http\Controllers\Procedure\ProcedureApiController::class, 'active']);
                        Route::get('categories', [\App\Http\Controllers\Procedure\ProcedureApiController::class, 'categories']);
                        Route::get('positions',  [\App\Http\Controllers\Procedure\ProcedureApiController::class, 'positions']);
                        Route::get('recurring',  [\App\Http\Controllers\Procedure\ProcedureApiController::class, 'recurring']);
                        Route::get('steps/{step}/history', [\App\Http\Controllers\Procedure\ProcedureApiController::class, 'stepHistory']);
                    });

                    // ─── Phase 1: Kommentare an Schritten (§8.3) ───────────────
                    Route::get('steps/{step}/comments',         [\App\Http\Controllers\Procedure\ProcedureStepCommentController::class, 'index']);
                    Route::post('steps/{step}/comments',        [\App\Http\Controllers\Procedure\ProcedureStepCommentController::class, 'store']);
                    Route::delete('steps/{step}/comments/{comment}', [\App\Http\Controllers\Procedure\ProcedureStepCommentController::class, 'destroy']);

                    // ─── Phase 1: Kategorie-Verwaltung (B-23/B-24) ─────────────
                    Route::put('categories/{category}',    [\App\Http\Controllers\Procedure\ProcedureCategoryController::class, 'update']);
                    Route::delete('categories/{category}', [\App\Http\Controllers\Procedure\ProcedureCategoryController::class, 'destroy']);

                    // ─── Phase 1: Wiederkehrende Prozesse – Pause/Aktivieren (B-30) ───
                    Route::patch('recurring/{recurringProcedure}/toggle', [RecurringProcedureController::class, 'toggle']);

                    // ─── Phase 3: Schritt AJAX (complete/reopen/move/reorder) ──────
                    Route::post('steps/{step}/complete', [\App\Http\Controllers\Procedure\ProcedureStepController::class, 'complete']);
                    Route::post('steps/{step}/reopen',   [\App\Http\Controllers\Procedure\ProcedureStepController::class, 'reopen']);
                    Route::patch('steps/{step}/move',    [\App\Http\Controllers\Procedure\ProcedureStepController::class, 'move']);
                    Route::post('steps/reorder',         [\App\Http\Controllers\Procedure\ProcedureStepController::class, 'reorder']);

                    // ─── Phase 3: Vorlage duplizieren (B-05) ─────────────────────
                    Route::post('templates/{procedure}/clone', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'clone']);
                });

                /*
                 * Edit Settings
                 */
                Route::middleware(['permission:edit settings'])->group(callback: function () {
                    Route::get('settings/{modulname}', [SettingController::class, 'index']);


                    Route::resource('settings', SettingController::class)->only(['index', 'store']);

                    // MCP-Server (read-only) – Oberfläche im Reiter settings/MCP
                    Route::post('mcp/einstellungen', [\App\Http\Controllers\McpEinstellungenController::class, 'update'])->name('mcp.einstellungen.update');

                    // Monitoring (Systemstatus) – Oberfläche im Reiter settings/Monitoring
                    Route::prefix('monitoring')->name('monitoring.')->group(function () {
                        Route::post('einstellungen', [\App\Http\Controllers\MonitoringController::class, 'update'])->name('einstellungen.update');
                        Route::post('token', [\App\Http\Controllers\MonitoringController::class, 'token'])->name('token');
                        Route::post('pruefen', [\App\Http\Controllers\MonitoringController::class, 'pruefen'])->name('pruefen');
                        Route::post('dienste', [\App\Http\Controllers\MonitoringController::class, 'dienstAnlegen'])->name('dienste.anlegen');
                        Route::delete('dienste/{dienst}', [\App\Http\Controllers\MonitoringController::class, 'dienstLoeschen'])->name('dienste.loeschen');
                    });
                });

                // MCP-Server: Zugriffsprotokoll aller Personen
                Route::get('mcp/protokoll', [\App\Http\Controllers\McpEinstellungenController::class, 'protokoll'])
                    ->middleware('permission:view mcp log')->name('mcp.protokoll');

                // Monitoring: Statusleiste neu laden (Sichtbarkeit nach Rollen prüft der Controller)
                Route::get('monitoring/statusleiste', [\App\Http\Controllers\MonitoringController::class, 'statusleiste'])->name('monitoring.statusleiste');

                /*
                 * Klassenraum-Tools (Lautstärke-Szenen, Timer) – Vollbildseiten für Beamer/Tafel
                 */
                Route::prefix('klassenraum')->name('klassenraum.')->middleware('permission:use classroom tools')->group(function () {
                    Route::get('/', [\App\Http\Controllers\KlassenraumToolsController::class, 'index'])->name('index');
                    Route::get('{tool}', [\App\Http\Controllers\KlassenraumToolsController::class, 'show'])
                        ->where('tool', '[a-z0-9-]+')
                        ->name('show');
                });

                /*
                 * Ergebnisboards (Matrix, SWOT, Fahrplan, Kanban …) – Zugriff je Board über ErgebnisboardPolicy
                 */
                Route::prefix('ergebnisboards')->name('ergebnisboards.')->middleware('permission:view result boards')->group(function () {
                    $c = \App\Http\Controllers\Ergebnisboards\ErgebnisboardController::class;
                    Route::get('/', [$c, 'index'])->name('index');
                    Route::get('neu', [$c, 'create'])->name('create');
                    Route::post('/', [$c, 'store'])->name('store');

                    // Vorlagen-Editor (manage result boards, Prüfung im Controller)
                    $v = \App\Http\Controllers\Ergebnisboards\ErgebnisVorlageController::class;
                    Route::get('vorlagen', [$v, 'index'])->name('vorlagen.index');
                    Route::get('vorlagen/neu', [$v, 'create'])->name('vorlagen.create');
                    Route::post('vorlagen', [$v, 'store'])->name('vorlagen.store');
                    Route::get('vorlagen/{vorlage}', [$v, 'edit'])->whereNumber('vorlage')->name('vorlagen.edit');
                    Route::put('vorlagen/{vorlage}', [$v, 'update'])->whereNumber('vorlage')->name('vorlagen.update');
                    Route::delete('vorlagen/{vorlage}', [$v, 'destroy'])->whereNumber('vorlage')->name('vorlagen.destroy');
                    Route::post('{board}/als-vorlage', [$v, 'ausBoard'])->whereNumber('board')->name('als-vorlage');

                    Route::prefix('{board}')->whereNumber('board')->scopeBindings()->group(function () use ($c) {
                        Route::get('/', [$c, 'show'])->name('show');
                        Route::get('daten', [$c, 'daten'])->name('daten');
                        Route::put('/', [$c, 'update'])->name('update');
                        Route::delete('/', [$c, 'destroy'])->name('destroy');
                        Route::put('bereiche', [$c, 'bereiche'])->name('bereiche');
                        Route::post('zugriffe', [$c, 'zugriffe'])->name('zugriffe');
                        Route::post('duplizieren', [$c, 'duplicate'])->name('duplicate');
                        Route::post('archivieren', [$c, 'archive'])->name('archive');
                        Route::get('pdf', [$c, 'pdf'])->name('pdf');
                        Route::post('sortierung', [$c, 'sortierung'])->name('sortierung');
                        Route::get('verlauf', [$c, 'verlauf'])->name('verlauf');
                        Route::put('abstimmung', [$c, 'abstimmung'])->name('abstimmung');
                        Route::post('abstimmung/zuruecksetzen', [$c, 'abstimmungZuruecksetzen'])->name('abstimmung.zuruecksetzen');
                        Route::post('karten/{karte}/stimme', [$c, 'stimme'])->whereNumber('karte')->name('karten.stimme');
                        Route::post('karten/{geloeschteKarte}/wiederherstellen', [$c, 'karteWiederherstellen'])->whereNumber('geloeschteKarte')->name('karten.wiederherstellen');

                        // Kommentare (Board und Karten) – ändern die Board-Version nicht
                        $k = \App\Http\Controllers\Ergebnisboards\ErgebnisKommentarController::class;
                        Route::get('kommentare', [$k, 'index'])->name('kommentare.index');
                        Route::post('kommentare', [$k, 'store'])->name('kommentare.store');
                        Route::put('kommentare/{kommentar}', [$k, 'update'])->whereNumber('kommentar')->name('kommentare.update');
                        Route::delete('kommentare/{kommentar}', [$k, 'destroy'])->whereNumber('kommentar')->name('kommentare.destroy');

                        Route::post('karten', [$c, 'karteStore'])->name('karten.store');
                        Route::put('karten/{karte}', [$c, 'karteUpdate'])->whereNumber('karte')->name('karten.update');
                        Route::delete('karten/{karte}', [$c, 'karteDestroy'])->whereNumber('karte')->name('karten.destroy');
                        Route::post('karten/{karte}/aufgabe', [$c, 'aufgabeStore'])->whereNumber('karte')->name('karten.aufgabe');
                        Route::post('karten/{karte}/aufgabe/erledigen', [$c, 'aufgabeErledigen'])->whereNumber('karte')->name('karten.aufgabe.erledigen');
                        Route::post('karten/{karte}/dateien', [$c, 'dateiStore'])->whereNumber('karte')->name('karten.dateien.store');
                        Route::get('karten/{karte}/dateien/{media}', [$c, 'dateiShow'])->whereNumber(['karte', 'media'])->name('karten.dateien.show');
                        Route::delete('karten/{karte}/dateien/{media}', [$c, 'dateiDestroy'])->whereNumber(['karte', 'media'])->name('karten.dateien.destroy');
                    });
                });

                /*
                 * Angepasste Arbeitsblätter (Sehbehinderung) – Bibliothek, Erfassung, Prüf-Editor, Ausgabe,
                 * Sehprofile und Einstellungen. Zugriff je Blatt über AngepasstesBlattPolicy/SehprofilPolicy.
                 */
                Route::prefix('arbeitsblaetter')->name('arbeitsblaetter.')
                    ->middleware('permission:create adapted worksheets|manage visual profiles|edit settings')
                    ->group(function () {
                        $b = \App\Http\Controllers\Arbeitsblaetter\AbBlattController::class;
                        $a = \App\Http\Controllers\Arbeitsblaetter\AbAusgabeController::class;
                        $p = \App\Http\Controllers\Arbeitsblaetter\AbProfilController::class;
                        $e = \App\Http\Controllers\Arbeitsblaetter\AbEinstellungenController::class;

                        Route::get('/', [$b, 'index'])->name('index');
                        Route::get('neu', [$b, 'create'])->name('create');
                        Route::post('/', [$b, 'store'])->name('store');
                        Route::post('schnell', [$b, 'schnellStore'])->name('schnell.store');
                        Route::get('schrift/{schrift}/{schnitt}', [$b, 'schrift'])->where(['schrift' => '[a-z]+', 'schnitt' => 'normal|fett'])->name('schrift');

                        Route::get('profile', [$p, 'index'])->name('profile');
                        Route::post('profile/vorschau', [$p, 'vorschau'])->name('profile.vorschau');
                        Route::put('profile/kinder/{schueler}', [$p, 'speichern'])->whereNumber('schueler')->name('profile.speichern');
                        Route::delete('profile/kinder/{schueler}', [$p, 'entfernen'])->whereNumber('schueler')->name('profile.entfernen');
                        Route::get('profile/kinder/{schueler}/geraete', [$p, 'geraete'])->whereNumber('schueler')->name('profile.geraete');
                        Route::post('profile/kinder/{schueler}/geraete', [$p, 'geraetKoppeln'])->whereNumber('schueler')->name('profile.geraete.koppeln');
                        Route::delete('geraete/{geraet}', [$p, 'geraetLoesen'])->whereNumber('geraet')->name('geraete.loesen');
                        Route::post('profile/vorlagen', [$p, 'vorlageSpeichern'])->name('profile.vorlagen.store');
                        Route::put('profile/vorlagen/{vorlage}', [$p, 'vorlageSpeichern'])->whereNumber('vorlage')->name('profile.vorlagen.update');
                        Route::delete('profile/vorlagen/{vorlage}', [$p, 'vorlageLoeschen'])->whereNumber('vorlage')->name('profile.vorlagen.destroy');

                        Route::get('einstellungen', [$e, 'index'])->name('einstellungen');
                        Route::put('einstellungen', [$e, 'update'])->name('einstellungen.update');
                        Route::post('einstellungen/vorschau', [$e, 'vorschau'])->name('einstellungen.vorschau');
                        Route::post('einstellungen/pruefen', [$e, 'pruefen'])->name('einstellungen.pruefen');
                        Route::post('einstellungen/schriften', [$e, 'schriften'])->name('einstellungen.schriften');
                        Route::get('einstellungen/gutachten-export', [$e, 'gutachtenExport'])->name('einstellungen.gutachten-export');

                        Route::prefix('{blatt}')->whereNumber('blatt')->group(function () use ($b, $a) {
                            Route::get('/', [$b, 'edit'])->name('edit');
                            Route::get('schnell', [$b, 'schnell'])->name('schnell');
                            Route::post('schnell/fertig', [$b, 'schnellFertig'])->name('schnell.fertig');
                            Route::get('daten', [$b, 'daten'])->name('daten');
                            Route::put('/', [$b, 'update'])->name('update');
                            Route::delete('/', [$b, 'destroy'])->name('destroy');
                            Route::post('vorschau', [$b, 'vorschau'])->name('vorschau');
                            Route::post('freigeben', [$b, 'freigeben'])->name('freigeben');
                            Route::post('erkennen', [$b, 'erkennen'])->name('erkennen');
                            Route::post('erkennen/abbrechen', [$b, 'erkennenAbbrechen'])->name('erkennen.abbrechen');
                            Route::post('erkennen/ausfuehren', [$b, 'erkennenAusfuehren'])->name('erkennen.ausfuehren');
                            Route::get('ki-protokoll', [$b, 'kiProtokoll'])->name('ki-protokoll');
                            Route::post('duplizieren', [$b, 'duplizieren'])->name('duplizieren');
                            Route::get('originale/{media}', [$b, 'original'])->whereNumber('media')->name('originale.show');
                            Route::get('abbildungen/{media}', [$b, 'abbildung'])->whereNumber('media')->name('abbildungen.show');
                            Route::post('abbildungen', [$b, 'abbildungStore'])->name('abbildungen.store');

                            Route::get('ausgabe', [$a, 'show'])->name('ausgabe');
                            Route::post('ausgabe', [$a, 'erzeugen'])->name('ausgabe.erzeugen');
                            Route::get('fassungen/{fassung}/{art}', [$a, 'datei'])->whereNumber('fassung')->where('art', 'pdf|docx')->name('fassungen.datei');
                        });
                    });

                /*
                 * Online-Updater (Permission "make updates" im Controller)
                 */
                Route::prefix('updater')->name('updater.')->group(function () {
                    Route::get('/', [\App\Http\Controllers\UpdateController::class, 'index'])->name('index');
                    Route::get('status', [\App\Http\Controllers\UpdateController::class, 'status'])->name('status');
                    Route::post('check', [\App\Http\Controllers\UpdateController::class, 'check'])->name('check');
                    Route::post('/', [\App\Http\Controllers\UpdateController::class, 'update'])->name('update');
                });


                /*
                 * Routes for Logs
                 */
                Route::middleware(['permission:view logs'])->group(function () {
                    Route::get('logs', [LogController::class, 'index']);
                    Route::get('logs/download', [LogController::class, 'download'])->name('logs.download');
                    Route::get('logs/set_filter/{filter}', [LogController::class, 'set_filter'])->name('logs.set_filter');
                    Route::get('logs/set_category/{category}', [LogController::class, 'set_category'])->name('logs.set_category');
                });

                // Pädagogisches Tagebuch
                Route::middleware(['permission:view paed diary'])->group(function () {
                    // Wochenansicht (Blade + Alpine.js)
                    Route::get('paed-diary/', [\App\Http\Controllers\PaedDiaryController::class, 'indexV2'])->name('paedDiary.index');

                   Route::get('paed-diary/week', [\App\Http\Controllers\PaedDiaryController::class, 'weekData'])->name('paedDiary.week');
                    Route::get('paed-diary/schueler/{schueler}', [\App\Http\Controllers\PaedDiaryController::class, 'schuelerView'])->name('paedDiary.schueler.view');
                    Route::get('paed-diary/schueler/{schueler}/data', [\App\Http\Controllers\PaedDiaryController::class, 'schuelerData'])->name('paedDiary.schueler.data');
                    Route::get('paed-diary/schueler/{schueler}/export/excel', [\App\Http\Controllers\PaedDiaryController::class, 'exportSchuelerExcel'])->name('paedDiary.schueler.export.excel');
                    Route::get('paed-diary/schueler/{schueler}/dossier.pdf', [\App\Http\Controllers\PaedDiaryDossierController::class, 'pdf'])->name('paedDiary.schueler.dossier.pdf');
                    Route::post('paed-diary/entry', [\App\Http\Controllers\PaedDiaryController::class, 'storeEntry'])->name('paedDiary.entry.store');
                    Route::post('paed-diary/entry/{entry}', [\App\Http\Controllers\PaedDiaryController::class, 'updateEntry'])->name('paedDiary.entry.update');
                    Route::post('paed-diary/entry/{entry}/complete', [\App\Http\Controllers\PaedDiaryController::class, 'completeEntry'])->name('paedDiary.entry.complete');
                    Route::post('paed-diary/entry/{entry}/pause-day', [\App\Http\Controllers\PaedDiaryController::class, 'pauseEntryDay'])->name('paedDiary.entry.pause');
                    Route::post('paed-diary/entry/{entry}/unpause-day', [\App\Http\Controllers\PaedDiaryController::class, 'unpauseEntryDay'])->name('paedDiary.entry.unpause');
                    Route::delete('paed-diary/entry/{entry}', [\App\Http\Controllers\PaedDiaryController::class, 'destroyEntry'])->name('paedDiary.entry.destroy');

                    // Ziele ("Ziel an dem ich arbeiten möchte") mit Historie
                    Route::post('paed-diary/schueler/{schueler}/goals', [\App\Http\Controllers\PaedDiaryController::class, 'storeGoal'])->name('paedDiary.goal.store');
                    Route::put('paed-diary/goals/{goal}/achieve', [\App\Http\Controllers\PaedDiaryController::class, 'achieveGoal'])->name('paedDiary.goal.achieve');

                    // Elterngespräche (Planung, Vorbereitung, Protokoll) → PaedDiaryElterngespraechController
                    Route::get('paed-diary/schueler/{schueler}/gespraeche', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'index'])->name('paedDiary.gespraeche.index');
                    Route::post('paed-diary/schueler/{schueler}/gespraeche', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'store'])->name('paedDiary.gespraeche.store');
                    Route::put('paed-diary/gespraeche/{gespraech}', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'update'])->middleware('throttle:120,1')->name('paedDiary.gespraeche.update');
                    Route::post('paed-diary/gespraeche/{gespraech}/abschliessen', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'abschliessen'])->name('paedDiary.gespraeche.abschliessen');
                    Route::post('paed-diary/gespraeche/{gespraech}/wieder-oeffnen', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'wiederOeffnen'])->name('paedDiary.gespraeche.wiederOeffnen');
                    Route::post('paed-diary/gespraeche/{gespraech}/absagen', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'absagen'])->name('paedDiary.gespraeche.absagen');
                    Route::delete('paed-diary/gespraeche/{gespraech}', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'destroy'])->name('paedDiary.gespraeche.destroy');
                    Route::post('paed-diary/gespraeche/vereinbarungen/{vereinbarung}/uebernehmen', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'uebernehmen'])->name('paedDiary.gespraeche.uebernehmen');
                    Route::get('paed-diary/gespraeche/{gespraech}/protokoll.pdf', [\App\Http\Controllers\PaedDiaryElterngespraechController::class, 'pdf'])->name('paedDiary.gespraeche.pdf');

                    // Tages-Pause für gesamte Klasse/Gruppe (Veranstaltungen, Ferienüberschreibung)
                    Route::post('paed-diary/day/pause', [\App\Http\Controllers\PaedDiaryController::class, 'pauseClassDay'])->name('paedDiary.day.pause');
                    Route::post('paed-diary/day/unpause', [\App\Http\Controllers\PaedDiaryController::class, 'unpauseClassDay'])->name('paedDiary.day.unpause');

                    // Spalten-Verwaltung → PaedDiaryColumnController
                    Route::post('paed-diary/column', [\App\Http\Controllers\PaedDiaryColumnController::class, 'storeColumn'])->name('paedDiary.column.store');
                    Route::delete('paed-diary/column/{column}', [\App\Http\Controllers\PaedDiaryColumnController::class, 'destroyColumn'])->name('paedDiary.column.destroy');
                    Route::post('paed-diary/column/value', [\App\Http\Controllers\PaedDiaryColumnController::class, 'storeColumnValue'])->name('paedDiary.column.value');
                    Route::post('paed-diary/column/{column}/category', [\App\Http\Controllers\PaedDiaryColumnController::class, 'updateColumnCategory'])->name('paedDiary.column.updateCategory');
                    Route::get('paed-diary/column/{column}/bearbeiten', [\App\Http\Controllers\PaedDiaryColumnController::class, 'editColumn'])->name('paedDiary.column.edit');
                    Route::post('paed-diary/column/{column}', [\App\Http\Controllers\PaedDiaryColumnController::class, 'updateColumn'])->name('paedDiary.column.update');
                    Route::post('paed-diary/column/{column}/restore', [\App\Http\Controllers\PaedDiaryColumnController::class, 'restoreColumn'])->name('paedDiary.column.restore');
                    Route::post('paed-diary/column/{column}/copy', [\App\Http\Controllers\PaedDiaryColumnController::class, 'copyColumn'])->name('paedDiary.column.copy');
                    Route::get('paed-diary/columns/all', [\App\Http\Controllers\PaedDiaryColumnController::class, 'columnsAll'])->name('paedDiary.columns.all');

                    Route::post('paed-diary/change-stage', [\App\Http\Controllers\PaedDiaryController::class, 'changeSchuelerStage'])->name('paedDiary.changeStage');
                    Route::get('paed-diary/klasse/{klasse}/stages', [\App\Http\Controllers\PaedDiaryController::class, 'getClassStages'])->name('paedDiary.klasse.stages');
                    Route::get('paed-diary/klasse/{klasse}/schueler', [\App\Http\Controllers\PaedDiaryController::class, 'getClassSchueler'])->name('paedDiary.klasse.schueler');

                    // Aufgaben → PaedDiaryTaskController
                    Route::post('paed-diary/task', [\App\Http\Controllers\PaedDiaryTaskController::class, 'store'])->name('paedDiary.task.store');
                    Route::put('paed-diary/task/{task}', [\App\Http\Controllers\PaedDiaryTaskController::class, 'updateTask'])->name('paedDiary.task.update');
                    Route::post('paed-diary/task/{task}/close', [\App\Http\Controllers\PaedDiaryTaskController::class, 'closeTask'])->name('paedDiary.task.close');

                    Route::get('export/paed-diary/excel', [\App\Http\Controllers\PaedDiaryController::class, 'exportExcel'])->name('paedDiary.export.excel');
                    Route::post('paed-diary/absence', [\App\Http\Controllers\PaedDiaryController::class, 'toggleAbsence'])->name('paedDiary.absence.toggle');

                    // Kategorieverwaltung – neuer PaedDiaryCategoryController
                    // Spezifische Routen MÜSSEN vor parametrisierten stehen
                    Route::get('paed-diary/categories/manage', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'manageView'])->name('paedDiary.categories.manage');
                    Route::get('paed-diary/categories/hidden', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'getHiddenCategories'])->name('paedDiary.categories.hidden');
                    Route::get('paed-diary/categories', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'getCategories'])->name('paedDiary.categories.index');
                    Route::post('paed-diary/categories', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'storeCategory'])->name('paedDiary.categories.store');
                    Route::put('paed-diary/categories/{category}/rename', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'renameCategory'])->name('paedDiary.categories.rename');
                    Route::delete('paed-diary/categories/{category}', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'deleteCategory'])->name('paedDiary.categories.delete');
                    Route::post('paed-diary/categories/{category}/toggle-hidden', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'toggleHidden'])->name('paedDiary.categories.toggleHidden');
                    Route::get('paed-diary/column-groups', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'getColumnGroups'])->name('paedDiary.columnGroups.index');
                    // Globale Kategorien + Spaltengruppen-Rename brauchen zusätzliche Permission
                    Route::middleware(['permission:manage global paed diary categories'])->group(function () {
                        Route::post('paed-diary/categories/global', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'storeGlobalCategory'])->name('paedDiary.categories.storeGlobal');
                        Route::put('paed-diary/categories/global/{category}', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'updateGlobalCategory'])->name('paedDiary.categories.updateGlobal');
                        Route::delete('paed-diary/categories/global/{category}', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'deleteGlobalCategory'])->name('paedDiary.categories.deleteGlobal');
                        Route::post('paed-diary/column-groups/rename', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'renameColumnGroup'])->name('paedDiary.columnGroups.rename');
                        Route::post('paed-diary/column-groups/bis-wochenende', [\App\Http\Controllers\PaedDiaryCategoryController::class, 'setColumnGroupBisWochenende'])->name('paedDiary.columnGroups.bisWochenende');
                    });
                    Route::post('paed-diary/settings/show-categories', [\App\Http\Controllers\PaedDiaryController::class, 'updateShowCategoriesSetting'])->name('paedDiary.settings.showCategories');
                    // Persönliche Darstellung (bisherige/neue Ansicht, Layout, Schrift, Tour)
                    Route::post('paed-diary/settings/darstellung', [\App\Http\Controllers\PaedDiaryController::class, 'updateDarstellung'])->name('paedDiary.settings.darstellung');

                    // Klassen-Gruppen → PaedDiaryClassGroupController (TODO 16)
                    Route::get('paed-diary/class-groups', [\App\Http\Controllers\PaedDiaryClassGroupController::class, 'index'])->name('paedDiary.classGroups.index');
                    Route::post('paed-diary/class-groups', [\App\Http\Controllers\PaedDiaryClassGroupController::class, 'store'])->name('paedDiary.classGroups.store');
                    Route::put('paed-diary/class-groups/{group}', [\App\Http\Controllers\PaedDiaryClassGroupController::class, 'update'])->name('paedDiary.classGroups.update');
                    Route::delete('paed-diary/class-groups/{group}', [\App\Http\Controllers\PaedDiaryClassGroupController::class, 'destroy'])->name('paedDiary.classGroups.destroy');

                    // Termine → PaedDiaryAppointmentController (TODO 16)
                    Route::get('paed-diary/appointments', [\App\Http\Controllers\PaedDiaryAppointmentController::class, 'index'])->name('paedDiary.appointments.index');
                    Route::post('paed-diary/appointments', [\App\Http\Controllers\PaedDiaryAppointmentController::class, 'store'])->name('paedDiary.appointments.store');
                    Route::put('paed-diary/appointments/{appointment}', [\App\Http\Controllers\PaedDiaryAppointmentController::class, 'update'])->name('paedDiary.appointments.update');
                    Route::post('paed-diary/appointments/{appointment}/toggle-pause', [\App\Http\Controllers\PaedDiaryAppointmentController::class, 'togglePause'])->name('paedDiary.appointments.togglePause');
                    Route::delete('paed-diary/appointments/{appointment}', [\App\Http\Controllers\PaedDiaryAppointmentController::class, 'destroy'])->name('paedDiary.appointments.destroy');


                    // Admin: Verwaltung der Graduierungssysteme und Stufen
                    Route::middleware(['permission:manage grading systems'])->prefix('admin/grading')->group(function () {
                        Route::get('/', [\App\Http\Controllers\GradingAdminController::class, 'index'])->name('admin.grading.index');
                        Route::post('/system', [\App\Http\Controllers\GradingAdminController::class, 'storeSystem'])->name('admin.grading.system.store');
                        Route::post('/system/{system}/delete', [\App\Http\Controllers\GradingAdminController::class, 'destroySystem'])->name('admin.grading.system.delete');
                        Route::post('/system/{system}/stage', [\App\Http\Controllers\GradingAdminController::class, 'storeStage'])->name('admin.grading.stage.store');
                        Route::post('/stage/{stage}/update', [\App\Http\Controllers\GradingAdminController::class, 'updateStage'])->name('admin.grading.stage.update');
                        Route::post('/stage/{stage}/delete', [\App\Http\Controllers\GradingAdminController::class, 'destroyStage'])->name('admin.grading.stage.delete');
                        // Reorder stages via AJAX
                        Route::post('/system/{system}/stages/order', [\App\Http\Controllers\GradingAdminController::class, 'reorderStages'])->name('admin.grading.stage.reorder');


                        // Fragen-Verwaltung
                        Route::post('/system/{system}/question', [\App\Http\Controllers\GradingAdminController::class, 'storeQuestion'])->name('admin.grading.question.store');
                        Route::post('/question/{question}/update', [\App\Http\Controllers\GradingAdminController::class, 'updateQuestion'])->name('admin.grading.question.update');
                        Route::post('/question/{question}/delete', [\App\Http\Controllers\GradingAdminController::class, 'destroyQuestion'])->name('admin.grading.question.delete');
                        Route::post('/system/{system}/questions/order', [\App\Http\Controllers\GradingAdminController::class, 'reorderQuestions'])->name('admin.grading.question.reorder');
                    });

                    // Graduierungssystem-Dokumentation
                    Route::prefix('paed-diary/documentation')->name('gradingDocumentation.')->group(function () {
                        Route::get('/', [\App\Http\Controllers\GradingDocumentationController::class, 'index'])->name('index');
                        Route::post('start-group', [\App\Http\Controllers\GradingDocumentationController::class, 'startGroupSession'])->name('startGroup');
                        Route::post('start-individual', [\App\Http\Controllers\GradingDocumentationController::class, 'startIndividualSession'])->name('startIndividual');
                        Route::get('session/{session}/group', [\App\Http\Controllers\GradingDocumentationController::class, 'showGroupSession'])->name('groupSession');
                        Route::get('session/{session}/individual', [\App\Http\Controllers\GradingDocumentationController::class, 'showIndividualSession'])->name('individualSession');
                        Route::get('session/{session}/teacher-assessment', [\App\Http\Controllers\GradingDocumentationController::class, 'showTeacherAssessment'])->name('teacherAssessment');
                        Route::post('student-answer', [\App\Http\Controllers\GradingDocumentationController::class, 'saveStudentAnswer'])->name('saveStudentAnswer');
                        Route::post('teacher-assessment', [\App\Http\Controllers\GradingDocumentationController::class, 'saveTeacherAssessment'])->name('saveTeacherAssessment');
                        Route::post('coaching-note', [\App\Http\Controllers\GradingDocumentationController::class, 'saveCoachingNote'])->name('saveCoachingNote');
                        Route::post('session/{session}/answer-order-mode', [\App\Http\Controllers\GradingDocumentationController::class, 'updateAnswerOrderMode'])->name('updateAnswerOrderMode');
                        Route::post('session/{session}/complete', [\App\Http\Controllers\GradingDocumentationController::class, 'completeSession'])->name('completeSession');
                        Route::post('session/{session}/cancel', [\App\Http\Controllers\GradingDocumentationController::class, 'cancelSession'])->name('cancelSession');
                        Route::post('session/{session}/reopen', [\App\Http\Controllers\GradingDocumentationController::class, 'reopenSession'])->name('reopenSession');
                        Route::get('session/{session}/data', [\App\Http\Controllers\GradingDocumentationController::class, 'getSessionData'])->name('sessionData');
                        Route::get('schueler/{schueler}/documentations', [\App\Http\Controllers\GradingDocumentationController::class, 'showSchuelerDocumentations'])->name('schuelerDocumentations');

                        // QR-Code Token für öffentlichen Schüler-Zugriff
                        Route::post('session/{session}/student/{schueler}/qr-token', [\App\Http\Controllers\GradingDocumentationController::class, 'generateStudentQRToken'])->name('generateQRToken');
                    });

                    // Diagnosebögen System
                    Route::middleware(['permission:view diagnostics'])->prefix('diagnostics')->name('diagnostic.')->group(function () {
                        Route::get('/', [\App\Http\Controllers\DiagnosticController::class, 'index'])->name('index');
                        Route::get('/klasse/{klasse}/students', [\App\Http\Controllers\DiagnosticController::class, 'selectStudent'])->name('students');
                        Route::get('/schueler/{schueler}/areas', [\App\Http\Controllers\DiagnosticController::class, 'selectArea'])->name('areas');
                        Route::post('/schueler/{schueler}/area/{area}/start', [\App\Http\Controllers\DiagnosticController::class, 'start'])->name('start');
                        Route::get('/session/{session}', [\App\Http\Controllers\DiagnosticController::class, 'showSession'])->name('session');
                        Route::post('/session/{session}/assess', [\App\Http\Controllers\DiagnosticController::class, 'saveAssessment'])->name('assess');
                        Route::post('/session/{session}/stage/{stage}/note', [\App\Http\Controllers\DiagnosticController::class, 'saveStageNote'])->name('stage-note');
                        Route::post('/session/{session}/complete', [\App\Http\Controllers\DiagnosticController::class, 'complete'])->name('complete');
                        Route::get('/schueler/{schueler}/area/{area}/history', [\App\Http\Controllers\DiagnosticController::class, 'history'])->name('history');
                        Route::get('/schueler/{schueler}/goals', [\App\Http\Controllers\DiagnosticController::class, 'currentGoals'])->name('current-goals');
                        Route::post('/assessment/{assessment}/toggle-current', [\App\Http\Controllers\DiagnosticController::class, 'toggleCurrentGoal'])->name('toggle-current-goal');

                        // Kommentare zu Zielen
                        Route::post('/goal/{goal}/schueler/{schueler}/comment', [\App\Http\Controllers\DiagnosticController::class, 'storeGoalComment'])->name('goal-comment.store');
                        Route::put('/comment/{comment}', [\App\Http\Controllers\DiagnosticController::class, 'updateGoalComment'])->name('goal-comment.update');
                        Route::delete('/comment/{comment}', [\App\Http\Controllers\DiagnosticController::class, 'deleteGoalComment'])->name('goal-comment.delete');

                        // Reopen nur für Admins
                        Route::post('/session/{session}/reopen', [\App\Http\Controllers\DiagnosticController::class, 'reopen'])
                            ->name('reopen')
                            ->middleware('permission:manage diagnostics');

                        // PDF-Export
                        Route::get('/session/{session}/export-pdf', [\App\Http\Controllers\DiagnosticExportController::class, 'exportSessionPdf'])->name('export-session-pdf');
                        Route::get('/schueler/{schueler}/area/{area}/export-pdf', [\App\Http\Controllers\DiagnosticExportController::class, 'exportStudentAreaPdf'])->name('export-area-pdf');
                        Route::get('/area/{area}/blank-form-pdf', [\App\Http\Controllers\DiagnosticExportController::class, 'exportBlankFormPdf'])->name('export-blank-form-pdf');

                        // Admin Section
                        Route::middleware(['permission:manage diagnostics'])->prefix('admin')->name('admin.')->group(function () {
                            Route::get('/', [\App\Http\Controllers\DiagnosticAdminController::class, 'index'])->name('index');

                            // Areas
                            Route::post('/areas', [\App\Http\Controllers\DiagnosticAdminController::class, 'storeArea'])->name('areas.store');
                            Route::put('/areas/{area}', [\App\Http\Controllers\DiagnosticAdminController::class, 'updateArea'])->name('areas.update');
                            Route::delete('/areas/{area}', [\App\Http\Controllers\DiagnosticAdminController::class, 'destroyArea'])->name('areas.destroy');
                            Route::post('/areas/reorder', [\App\Http\Controllers\DiagnosticAdminController::class, 'reorderAreas'])->name('areas.reorder');

                            // Stages
                            Route::post('/areas/{area}/stages', [\App\Http\Controllers\DiagnosticAdminController::class, 'storeStage'])->name('stages.store');
                            Route::put('/stages/{stage}', [\App\Http\Controllers\DiagnosticAdminController::class, 'updateStage'])->name('stages.update');
                            Route::delete('/stages/{stage}', [\App\Http\Controllers\DiagnosticAdminController::class, 'destroyStage'])->name('stages.destroy');
                            Route::post('/areas/{area}/stages/reorder', [\App\Http\Controllers\DiagnosticAdminController::class, 'reorderStages'])->name('stages.reorder');

                            // Goals
                            Route::post('/stages/{stage}/goals', [\App\Http\Controllers\DiagnosticAdminController::class, 'storeGoal'])->name('goals.store');
                            Route::put('/goals/{goal}', [\App\Http\Controllers\DiagnosticAdminController::class, 'updateGoal'])->name('goals.update');
                            Route::delete('/goals/{goal}', [\App\Http\Controllers\DiagnosticAdminController::class, 'destroyGoal'])->name('goals.destroy');
                            Route::post('/stages/{stage}/goals/reorder', [\App\Http\Controllers\DiagnosticAdminController::class, 'reorderGoals'])->name('goals.reorder');
                        });

                        // Legacy routes for backward compatibility (deprecated)
                        // Sicherheitsfix: Diese Legacy-Routen waren nur mit "view diagnostics" geschützt,
                        // obwohl sie Katalogdaten ändern. Jetzt – wie der Admin-Bereich – nur mit "manage diagnostics".
                        Route::middleware(['permission:manage diagnostics'])->group(function () {
                            Route::post('/areas', [\App\Http\Controllers\DiagnosticAdminController::class, 'storeArea'])->name('areas.store');
                            Route::put('/areas/{area}', [\App\Http\Controllers\DiagnosticAdminController::class, 'updateArea'])->name('areas.update');
                            Route::delete('/areas/{area}', [\App\Http\Controllers\DiagnosticAdminController::class, 'destroyArea'])->name('areas.destroy');
                            Route::post('/areas/reorder', [\App\Http\Controllers\DiagnosticAdminController::class, 'reorderAreas'])->name('areas.reorder');

                            // Stages
                            Route::post('/areas/{area}/stages', [\App\Http\Controllers\DiagnosticAdminController::class, 'storeStage'])->name('stages.store');
                            Route::put('/stages/{stage}', [\App\Http\Controllers\DiagnosticAdminController::class, 'updateStage'])->name('stages.update');
                            Route::delete('/stages/{stage}', [\App\Http\Controllers\DiagnosticAdminController::class, 'destroyStage'])->name('stages.destroy');
                            Route::post('/areas/{area}/stages/reorder', [\App\Http\Controllers\DiagnosticAdminController::class, 'reorderStages'])->name('stages.reorder');

                            // Goals
                            Route::post('/stages/{stage}/goals', [\App\Http\Controllers\DiagnosticAdminController::class, 'storeGoal'])->name('goals.store');
                            Route::put('/goals/{goal}', [\App\Http\Controllers\DiagnosticAdminController::class, 'updateGoal'])->name('goals.update');
                            Route::delete('/goals/{goal}', [\App\Http\Controllers\DiagnosticAdminController::class, 'destroyGoal'])->name('goals.destroy');
                            Route::post('/stages/{stage}/goals/reorder', [\App\Http\Controllers\DiagnosticAdminController::class, 'reorderGoals'])->name('goals.reorder');
                        });
                    });
                });

            });
    });



// Public room calendar feed (token protected)
Route::get('/rooms/{room}/calendar/{token}.ics', [RoomCalendarController::class, 'feed'])->name('rooms.calendar.feed');

// ============================================================
// Kalender-Modul (OX-Integration)
// ============================================================
Route::prefix('calendar')->middleware(['auth'])->group(function () {
    // Lesen
    Route::middleware('permission:view calendar')->group(function () {
        Route::get('/', [\App\Http\Controllers\CalendarController::class, 'index'])
            ->name('calendar.index');
        Route::get('/events', [\App\Http\Controllers\CalendarController::class, 'events'])
            ->name('calendar.events');
        Route::get('/termin/{termin}', [\App\Http\Controllers\CalendarController::class, 'show'])
            ->name('calendar.show');
        Route::get('/suche', [\App\Http\Controllers\CalendarController::class, 'search'])
            ->name('calendar.search');
        Route::post('/feed/token', [\App\Http\Controllers\CalendarController::class, 'generateFeedToken'])
            ->name('calendar.feed.token');

        // iCal-Feed-Verwaltung – User-spezifisch (TODO 30)
        Route::post('/ical-feeds', [\App\Http\Controllers\CalendarController::class, 'storeIcalFeed'])
            ->name('calendar.ical.store');
        Route::put('/ical-feeds/{feed}', [\App\Http\Controllers\CalendarController::class, 'updateIcalFeed'])
            ->name('calendar.ical.update');
        Route::delete('/ical-feeds/{feed}', [\App\Http\Controllers\CalendarController::class, 'destroyIcalFeed'])
            ->name('calendar.ical.destroy');

        // Kalenderfarben – Hybrid DB/localStorage (TODO 29)
        Route::get('/farben', [\App\Http\Controllers\CalendarController::class, 'getColors'])
            ->name('calendar.colors.index');
        Route::put('/farben', [\App\Http\Controllers\CalendarController::class, 'saveColors'])
            ->name('calendar.colors.save');
        Route::delete('/farben/{oxCalendar}', [\App\Http\Controllers\CalendarController::class, 'resetColor'])
            ->name('calendar.colors.reset');

        // PDF-Export (TODO 28) – /export-pdf (nicht /export/pdf, da {groupname}/export/{date?} vorher matcht)
        Route::get('/export-pdf', [\App\Http\Controllers\CalendarController::class, 'exportPdf'])
            ->name('calendar.export.pdf');
    });

    // Schreiben (create calendar events)
    Route::middleware('permission:create calendar events')->group(function () {
        Route::post('/termine', [\App\Http\Controllers\CalendarController::class, 'store'])
            ->name('calendar.store')
            ->middleware('throttle:calendar-write');
        Route::get('/raum-verfuegbarkeit', [\App\Http\Controllers\CalendarController::class, 'raumVerfuegbarkeit'])
            ->name('calendar.rooms.availability');

        // ICS-Import (Vorschau mit Auswahl + Hinweisen, danach Import nach OX)
        Route::middleware('permission:import calendar events|manage calendar')->prefix('import')->group(function () {
            Route::post('/', [\App\Http\Controllers\CalendarImportController::class, 'vorschau'])
                ->name('calendar.import.preview');
            Route::get('/{token}', [\App\Http\Controllers\CalendarImportController::class, 'show'])
                ->where('token', '[A-Za-z0-9]{32}')
                ->name('calendar.import.show');
            Route::post('/{token}', [\App\Http\Controllers\CalendarImportController::class, 'store'])
                ->where('token', '[A-Za-z0-9]{32}')
                ->name('calendar.import.store')
                ->middleware('throttle:calendar-write');
        });
    });

    // Bearbeiten/Löschen (edit calendar events)
    Route::middleware('permission:edit calendar events')->group(function () {
        Route::put('/termine/{termin}', [\App\Http\Controllers\CalendarController::class, 'update'])
            ->name('calendar.update')
            ->middleware('throttle:calendar-write');
        Route::patch('/termine/{termin}/verschieben', [\App\Http\Controllers\CalendarController::class, 'move'])
            ->name('calendar.move')
            ->middleware('throttle:calendar-write');
        Route::delete('/termine/{termin}', [\App\Http\Controllers\CalendarController::class, 'destroy'])
            ->name('calendar.destroy')
            ->middleware('throttle:calendar-write');
    });

    // Admin (Kalender-Verwaltung)
    Route::prefix('admin')->middleware('permission:manage calendar')->group(function () {
        Route::get('/', [\App\Http\Controllers\CalendarAdminController::class, 'index'])
            ->name('calendar.admin');
        Route::post('/kalender', [\App\Http\Controllers\CalendarAdminController::class, 'storeKalender'])
            ->name('calendar.admin.store');
        Route::put('/kalender/{kalender}', [\App\Http\Controllers\CalendarAdminController::class, 'updateKalender'])
            ->name('calendar.admin.update');
        Route::delete('/kalender/{kalender}', [\App\Http\Controllers\CalendarAdminController::class, 'destroyKalender'])
            ->name('calendar.admin.destroy');
        Route::post('/kalender/{kalender}/gruppen', [\App\Http\Controllers\CalendarAdminController::class, 'updateGruppen'])
            ->name('calendar.admin.gruppen');
        Route::post('/sync', [\App\Http\Controllers\CalendarAdminController::class, 'triggerSync'])
            ->name('calendar.admin.sync');
        Route::get('/logs', [\App\Http\Controllers\CalendarAdminController::class, 'logs'])
            ->name('calendar.admin.logs');
        Route::get('/health.json', [\App\Http\Controllers\CalendarAdminController::class, 'health'])
            ->name('calendar.admin.health');
    });
});

// iCal-Feed (Token-geschützt, KEIN Auth-Middleware) – wird in TODO 12 ergänzt
Route::get('/calendar/feed/{token}.ics', [\App\Http\Controllers\CalendarController::class, 'feed'])
    ->name('calendar.feed');

// Persönlicher Dienstplan als Kalender-Abo (Token-geschützt, ohne Login)
Route::get('/dienstplan/feed/{token}.ics', [\App\Http\Controllers\Personal\RosterController::class, 'feed'])
    ->middleware('throttle:60,1')
    ->name('roster.feed');

// ═══════════════════════════════════════════════════════════════════════════
// Personalakte-Hub: Übersichtsseite je Mitarbeiter (alle Sub-Module)
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'permission:view personal_data', 'personal.audit', 'throttle:30,1'])
    ->prefix('personal')
    ->name('personal.')
    ->group(function () {
        Route::get('/mitarbeiter/{employe}', [App\Http\Controllers\Personal\PersonalakteController::class, 'show'])
            ->whereNumber('employe')->name('personalakte.show');
        // Änderungsverlauf (Audit) der Personalakte – eigenes Recht, da sensibel
        Route::get('/mitarbeiter/{employe}/verlauf', [App\Http\Controllers\Personal\PersonalakteController::class, 'verlauf'])
            ->whereNumber('employe')->middleware('permission:view personal_audit')->name('personalakte.verlauf');
    });

// ═══════════════════════════════════════════════════════════════════════════
// Phase 1: Self-Service-Portal (Mein Profil) – alle eingeloggten Mitarbeiter
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'throttle:30,1', 'personal.audit'])
    ->prefix('mein-profil')
    ->name('self-service.')
    ->group(function () {
        Route::get('/',                [App\Http\Controllers\Personal\SelfServiceController::class, 'index'])        ->name('index');
        Route::get('/vertraege',       [App\Http\Controllers\Personal\SelfServiceController::class, 'vertraege'])    ->name('vertraege');
        Route::get('/dokumente',       [App\Http\Controllers\Personal\SelfServiceController::class, 'dokumente'])    ->name('dokumente');
        Route::get('/qualifikationen', [App\Http\Controllers\Personal\SelfServiceController::class, 'qualifikationen'])->name('qualifikationen');
        Route::get('/gespraeche',      [App\Http\Controllers\Personal\SelfServiceController::class, 'gespraeche'])   ->name('gespraeche');
        Route::get('/einwilligungen',  [App\Http\Controllers\Personal\SelfServiceController::class, 'einwilligungen'])->name('einwilligungen');

        // Einwilligungen (Self-Service)
        Route::post('/einwilligungen/{type}/erteilen',   [App\Http\Controllers\Personal\ConsentController::class, 'grant'])  ->name('consents.grant');
        Route::post('/einwilligungen/{type}/widerrufen', [App\Http\Controllers\Personal\ConsentController::class, 'revoke']) ->name('consents.revoke');

        // Pädagogen-App: eigene App-Geräte abmelden
        Route::delete('/app-geraete/{token}', [App\Http\Controllers\PaedAppDeviceController::class, 'destroy'])
            ->whereNumber('token')->name('app-devices.destroy');

        // Anwendungstokens (API) erstellen – widerrufen über app-devices.destroy
        Route::post('/api-tokens', [App\Http\Controllers\ApiTokenController::class, 'store'])
            ->middleware('permission:create api tokens')->name('api-tokens.store');

        // KI-Assistent (MCP): read-only MCP-Tokens erstellen/widerrufen
        Route::middleware('permission:use mcp')->group(function () {
            Route::post('/mcp-tokens', [App\Http\Controllers\McpTokenController::class, 'store'])->name('mcp-tokens.store');
            Route::delete('/mcp-tokens/{token}', [App\Http\Controllers\McpTokenController::class, 'destroy'])
                ->whereNumber('token')->name('mcp-tokens.destroy');
        });

        // Stundenzettel: Passwort-Bestätigung erforderlich
        Route::middleware('password.confirm')->group(function () {
            Route::get('/stundenzettel', [App\Http\Controllers\Personal\SelfServiceController::class, 'stundenzettel'])->name('stundenzettel');
        });
    });

// ═══════════════════════════════════════════════════════════════════════════
// Phase 1: Vertragsmanagement
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'permission:view contracts', 'personal.audit'])
    ->prefix('personal')
    ->name('personal.')
    ->group(function () {
        // Vertragsübersicht pro Mitarbeiter
        Route::get('/mitarbeiter/{employe}/vertraege',    [App\Http\Controllers\Personal\ContractController::class, 'index'])  ->name('contracts.index');
        Route::get('/mitarbeiter/{employe}/vertraege/neu',[App\Http\Controllers\Personal\ContractController::class, 'create']) ->name('contracts.create')
            ->middleware('permission:edit contracts');
        Route::post('/mitarbeiter/{employe}/vertraege',   [App\Http\Controllers\Personal\ContractController::class, 'store'])  ->name('contracts.store')
            ->middleware('permission:edit contracts');
        Route::get('/vertraege/{employment}/bearbeiten',  [App\Http\Controllers\Personal\ContractController::class, 'edit'])   ->name('contracts.edit')
            ->middleware('permission:edit contracts');
        Route::put('/vertraege/{employment}',             [App\Http\Controllers\Personal\ContractController::class, 'update']) ->name('contracts.update')
            ->middleware('permission:edit contracts');
        Route::patch('/vertraege/{employment}/ruhend',    [App\Http\Controllers\Personal\ContractController::class, 'setRuhend'])  ->name('contracts.setRuhend')
            ->middleware('permission:edit contracts');
        Route::patch('/vertraege/{employment}/aktiv',     [App\Http\Controllers\Personal\ContractController::class, 'setAktiv'])   ->name('contracts.setAktiv')
            ->middleware('permission:edit contracts');
        Route::patch('/vertraege/{employment}/beenden',   [App\Http\Controllers\Personal\ContractController::class, 'setBeendet'])->name('contracts.setBeendet')
            ->middleware('permission:edit contracts');
    });

// ═══════════════════════════════════════════════════════════════════════════
// Arbeitspaket 4: Prüfengine für Zeiterfassung, Dienstpläne & Vertragsänderungen
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'permission:view timesheet anomalies', 'personal.audit'])
    ->prefix('personal')
    ->name('personal.')
    ->group(function () {
        Route::get('/mitarbeiter/{employe}/pruefung/{date?}', [App\Http\Controllers\Personal\TimesheetAnomalyController::class, 'index'])
            ->name('timesheet-validation.index');

        Route::post('/mitarbeiter/{employe}/pruefung/{date}/lauf', [App\Http\Controllers\Personal\TimesheetAnomalyController::class, 'runForEmployee'])
            ->name('timesheet-validation.run')
            ->middleware('permission:run timesheet validation');

        Route::post('/mitarbeiter/{employe}/pruefung/zeitraum-lauf', [App\Http\Controllers\Personal\TimesheetAnomalyController::class, 'runForEmployeeRange'])
            ->name('timesheet-validation.run-range')
            ->middleware('permission:run timesheet validation');

        Route::post('/abteilung/{department}/pruefung/{date}/lauf', [App\Http\Controllers\Personal\TimesheetAnomalyController::class, 'runForDepartment'])
            ->name('timesheet-validation.run-department')
            ->middleware('permission:run timesheet validation');

        Route::post('/abteilung/{department}/pruefung/zeitraum-lauf', [App\Http\Controllers\Personal\TimesheetAnomalyController::class, 'runForDepartmentRange'])
            ->name('timesheet-validation.run-department-range')
            ->middleware('permission:run timesheet validation');

        Route::patch('/pruefung/anomalien/{anomaly}/quittieren', [App\Http\Controllers\Personal\TimesheetAnomalyController::class, 'resolve'])
            ->name('timesheet-validation.resolve')
            ->middleware('permission:resolve timesheet anomalies');
    });

// ═══════════════════════════════════════════════════════════════════════════
// Phase 1: Organigramm
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'permission:view orgchart', 'personal.audit'])
    ->prefix('personal/orgchart')
    ->name('personal.orgchart.')
    ->group(function () {
        Route::get('/',           [App\Http\Controllers\Personal\OrgChartController::class, 'index'])     ->name('index');
        Route::get('/export/pdf', [App\Http\Controllers\Personal\OrgChartController::class, 'exportPdf'])->name('export.pdf')
            ->middleware('permission:export orgchart');

        // Stellen-CRUD (Personalleitung)
        Route::middleware('permission:manage orgchart')->group(function () {
            Route::get('/positions',              [App\Http\Controllers\Personal\OrgChartController::class, 'positionsIndex'])  ->name('positions.index');
            Route::get('/positions/create',       [App\Http\Controllers\Personal\OrgChartController::class, 'positionsCreate']) ->name('positions.create');
            Route::post('/positions',             [App\Http\Controllers\Personal\OrgChartController::class, 'positionsStore'])  ->name('positions.store');
            Route::get('/positions/{position}/edit',   [App\Http\Controllers\Personal\OrgChartController::class, 'positionsEdit'])  ->name('positions.edit');
            Route::put('/positions/{position}',        [App\Http\Controllers\Personal\OrgChartController::class, 'positionsUpdate'])->name('positions.update');
            Route::delete('/positions/{position}',     [App\Http\Controllers\Personal\OrgChartController::class, 'positionsDestroy'])->name('positions.destroy');
            Route::post('/positions/{position}/assign',[App\Http\Controllers\Personal\OrgChartController::class, 'positionsAssign'])->name('positions.assign');
        });
    });

// ═══════════════════════════════════════════════════════════════════════════
// Phase 1: Einwilligungsverwaltung (Admin)
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'permission:manage personal_consents', 'personal.audit'])
    ->prefix('personal')
    ->name('personal.')
    ->group(function () {
        Route::get('/einwilligungen', [App\Http\Controllers\Personal\ConsentController::class, 'adminIndex'])->name('consents.admin');
    });

// ═══════════════════════════════════════════════════════════════════════════
// Phase 2: Dokumentenmanagement (P2-01 + P2-02)
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'permission:view personal_documents', 'personal.audit'])
    ->prefix('personal')
    ->name('personal.')
    ->group(function () {
        Route::get('/mitarbeiter/{employe}/dokumente', [App\Http\Controllers\Personal\PersonalDocumentController::class, 'index'])
            ->name('documents.index');
        Route::get('/dokumente/{document}/download', [App\Http\Controllers\Personal\PersonalDocumentController::class, 'download'])
            ->name('documents.download');
    });

Route::middleware(['auth', 'permission:manage personal_documents', 'personal.audit'])
    ->prefix('personal')
    ->name('personal.')
    ->group(function () {
        Route::post('/mitarbeiter/{employe}/dokumente/hochladen', [App\Http\Controllers\Personal\PersonalDocumentController::class, 'upload'])
            ->name('documents.upload');
        Route::post('/mitarbeiter/{employe}/dokumente/generieren', [App\Http\Controllers\Personal\PersonalDocumentController::class, 'generate'])
            ->name('documents.generate');
        Route::delete('/dokumente/{document}', [App\Http\Controllers\Personal\PersonalDocumentController::class, 'destroy'])
            ->name('documents.destroy');
        Route::get('/dokumente/sync-fehler', [App\Http\Controllers\Personal\PersonalDocumentController::class, 'syncErrors'])
            ->name('documents.sync-errors');
        Route::post('/dokumente/{document}/sync-retry', [App\Http\Controllers\Personal\PersonalDocumentController::class, 'retrySync'])
            ->name('documents.sync-retry');
    });

// ═══════════════════════════════════════════════════════════════════════════
// Phase 2: Qualifikationsverwaltung (P2-03)
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'permission:view qualifications', 'personal.audit'])
    ->prefix('personal')
    ->name('personal.')
    ->group(function () {
        Route::get('/mitarbeiter/{employe}/qualifikationen', [App\Http\Controllers\Personal\QualificationController::class, 'index'])
            ->name('qualifications.index');
        Route::get('/qualifikationen/matrix', [App\Http\Controllers\Personal\QualificationController::class, 'matrix'])
            ->name('qualifications.matrix');
    });

Route::middleware(['auth', 'permission:manage qualifications', 'personal.audit'])
    ->prefix('personal')
    ->name('personal.')
    ->group(function () {
        Route::post('/mitarbeiter/{employe}/qualifikationen', [App\Http\Controllers\Personal\QualificationController::class, 'store'])
            ->name('qualifications.store');
        Route::delete('/qualifikationen/{qualification}', [App\Http\Controllers\Personal\QualificationController::class, 'destroy'])
            ->name('qualifications.destroy');

        // Verwaltung der Qualifikationstypen (Matrix-Vorgaben)
        Route::get('/qualifikationstypen',                    [App\Http\Controllers\Personal\QualificationTypeController::class, 'index'])->name('qualification-types.index');
        Route::get('/qualifikationstypen/neu',                [App\Http\Controllers\Personal\QualificationTypeController::class, 'create'])->name('qualification-types.create');
        Route::post('/qualifikationstypen',                   [App\Http\Controllers\Personal\QualificationTypeController::class, 'store'])->name('qualification-types.store');
        Route::get('/qualifikationstypen/{qualificationType}/bearbeiten', [App\Http\Controllers\Personal\QualificationTypeController::class, 'edit'])->name('qualification-types.edit');
        Route::put('/qualifikationstypen/{qualificationType}', [App\Http\Controllers\Personal\QualificationTypeController::class, 'update'])->name('qualification-types.update');
        Route::delete('/qualifikationstypen/{qualificationType}', [App\Http\Controllers\Personal\QualificationTypeController::class, 'destroy'])->name('qualification-types.destroy');
    });

// ═══════════════════════════════════════════════════════════════════════════
// Phase 2: Fortbildungen (P2-04)
// ═══════════════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'permission:view trainings', 'personal.audit'])
    ->prefix('personal/fortbildungen')
    ->name('personal.trainings.')
    ->group(function () {
        Route::get('/', [App\Http\Controllers\Personal\TrainingController::class, 'index'])->name('index');
        Route::get('/{training}', [App\Http\Controllers\Personal\TrainingController::class, 'show'])->name('show');
        Route::post('/{training}/anmelden', [App\Http\Controllers\Personal\TrainingController::class, 'register'])->name('register');
        Route::post('/{training}/abmelden', [App\Http\Controllers\Personal\TrainingController::class, 'cancel'])->name('cancel');
        Route::post('/{training}/teilnehmer/{employe}/bestaetigen', [App\Http\Controllers\Personal\TrainingController::class, 'approve'])
            ->middleware('permission:approve trainings')
            ->name('approve');
        Route::post('/{training}/teilnehmer/{employe}/durchgefuehrt', [App\Http\Controllers\Personal\TrainingController::class, 'markCompleted'])
            ->middleware('permission:manage trainings')
            ->name('complete');
    });

Route::middleware(['auth', 'permission:manage trainings', 'personal.audit'])
    ->prefix('personal/fortbildungen')
    ->name('personal.trainings.')
    ->group(function () {
        Route::get('/neu/erstellen', [App\Http\Controllers\Personal\TrainingController::class, 'create'])->name('create');
        Route::post('/', [App\Http\Controllers\Personal\TrainingController::class, 'store'])->name('store');
        Route::get('/{training}/bearbeiten', [App\Http\Controllers\Personal\TrainingController::class, 'edit'])->name('edit');
        Route::put('/{training}', [App\Http\Controllers\Personal\TrainingController::class, 'update'])->name('update');
        Route::delete('/{training}', [App\Http\Controllers\Personal\TrainingController::class, 'destroy'])->name('destroy');
    });

