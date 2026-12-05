<?php

namespace App\Http\Controllers;


use App\Models\Inventory\Items;
use App\Models\personal\Employment;
use App\Models\Post;
use App\Models\Protocol;
use App\Models\RecurringTheme;
use App\Models\Theme;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\WikiSeite;
use Illuminate\Http\Request;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImageController extends Controller
{
    public function __construct()
    {

    }

    public function getImage(Media $media_id)
    {
        // Ticket-Anhänge nur über die Ticket-Route mit Berechtigungsprüfung ausliefern
        if (in_array($media_id->model_type, [Ticket::class, TicketComment::class], true)) {
            $ticket = $media_id->model_type === Ticket::class
                ? $media_id->model
                : $media_id->model?->ticket;

            abort_unless(auth()->check() && $ticket, 404);

            return redirect()->route('tickets.files', [$ticket, $media_id]);
        }

        // Nachrichten-Anhänge nur mit Lesezugriff auf die Nachricht (PostPolicy)
        if ($media_id->model_type === Post::class) {
            abort_unless(auth()->check() && $media_id->model && auth()->user()->can('view', $media_id->model), 404);

            return redirect()->route('posts.files', [$media_id->model, $media_id]);
        }

        // Wiki-Anhänge nur über die Wiki-Route mit Lesezugriff auf die Seite (WikiSeitePolicy)
        if ($media_id->model_type === WikiSeite::class) {
            abort_unless(auth()->check() && $media_id->model && auth()->user()->can('view', $media_id->model), 404);

            return redirect()->route('wiki.anhang', $media_id);
        }

        // Themen- und Protokolldateien nur mit Lesezugriff auf das Thema (ThemePolicy),
        // archivierte Dateien zusätzlich mit „unarchive theme“, Themendateien auch über eine aktive Freigabe.
        if (in_array($media_id->model_type, [Theme::class, Protocol::class], true)) {
            abort_unless($this->themenDateiErlaubt($media_id), 404);

            return $this->dateiAusliefern($media_id);
        }

        // Alle übrigen Dateien: nur mit ausdrücklicher Regel je Modell – unbekannte Typen nie (404).
        abort_unless(auth()->check() && $this->sonstigeDateiErlaubt($media_id), 404);

        return $this->dateiAusliefern($media_id);
    }

    /**
     * Zugriffsregeln für Dateien, die (noch) über /image/{id} ausgeliefert werden.
     * Ticket-, Nachrichten-, Wiki- und Themendateien sind oben geregelt; Board-Karten und angepasste
     * Arbeitsblätter haben eigene Routen und werden hier nie ausgeliefert.
     */
    private function sonstigeDateiErlaubt(Media $media): bool
    {
        $user = auth()->user();

        return match ($media->model_type) {
            // Profilbilder sieht jede angemeldete Person (Avatare in Listen) – andere Sammlungen nur die Person selbst
            User::class => $media->collection_name === 'profile' || (int) $media->model_id === (int) $user->id,
            // Vertragsunterlagen: nur die Vertragsperson selbst und die Vertragsverwaltung
            Employment::class => $user->can('edit contracts') || $user->can('view contracts')
                || (int) Employment::withTrashed()->whereKey($media->model_id)->value('employe_id') === (int) $user->id,
            // Inventar: Fotos für alle Angemeldeten (Scan-Seite), Rechnungen nur mit Inventarrecht
            Items::class => $media->collection_name !== 'invoice' || $user->can('edit inventar'),
            // Vorlagen wiederkehrender Themen werden nur in deren Verwaltung angezeigt
            RecurringTheme::class => $user->can('manage recurring themes'),
            // Anhänge des alten Wikis (vor der Umstellung) nur mit `view wiki`
            'App\Models\WikiSite' => $user->can('view wiki'),
            default => false,
        };
    }

    private function themenDateiErlaubt(Media $media): bool
    {
        $model = $media->model_type === Protocol::class
            ? Protocol::withTrashed()->find($media->model_id)
            : $media->model;
        $theme = $model instanceof Protocol ? $model->theme : $model;

        if (! $theme instanceof Theme) {
            return false;
        }

        $user = auth()->user();

        if ($user && $user->can('view', $theme)) {
            return true;
        }

        if ($user && $media->getCustomProperty('archiviert') && $user->can('unarchive theme')) {
            return true;
        }

        // Öffentliche Freigabe (ShareController) gilt nur für Dateien des Themas selbst
        $share = $model instanceof Theme ? $theme->share : null;

        return $share !== null
            && ($share->activ_until === null || ! $share->activ_until->lessThan(now()));
    }

    private function dateiAusliefern(Media $media): BinaryFileResponse
    {
        $path = $media->getPath();

        abort_unless(file_exists($path), 404, 'Datei nicht gefunden');

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Disposition', 'inline; filename="'.$media->file_name.'"');

        return $response;
    }

    public function removeImageFromPost(Request $request, Media $media)
    {
        $post = Post::find($request->input('post_id'));

        if (! $post || ! auth()->user()->can('update', $post)) {
            return redirect()->back()->with([
                'type' => 'warning',
                'Meldung' => 'Berechtigung fehlt'
            ]);
        }

        if ($media->model_type !== Post::class || (int) $media->model_id !== $post->id) {
            return redirect()->back()->with([
                'type' => 'warning',
                'Meldung' => 'Datei nicht gefunden oder gehört nicht zum Post'
            ]);
        }

        $media->delete();

        return redirect()->back()->with([
            'type' => 'success',
            'Meldung' => 'Datei entfernt'
        ]);
    }
}
