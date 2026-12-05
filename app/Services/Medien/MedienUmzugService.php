<?php

namespace App\Services\Medien;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Zieht Media-Library-Dateien von der öffentlichen Disk `public` (storage/app/public, per
 * `storage:link` unter /storage/… ohne Anmeldung erreichbar) auf die private Disk `medien`.
 * Ausgeliefert werden sie danach nur noch über Routen mit Rechteprüfung (/image/{id} usw.).
 *
 * Je Datei wird der Ordner {id}/ (inkl. conversions/ und responsive-images/) verschoben und erst danach
 * `disk`/`conversions_disk` umgestellt. Wiederholbar: bereits verschobene Ordner werden nur noch in der
 * Datenbank nachgezogen, Reste werden zusammengeführt, ohne vorhandene Dateien zu überschreiben.
 */
class MedienUmzugService
{
    public const QUELLE = 'public';

    public const ZIEL = 'medien';

    /** Anzahl der Medien, die noch auf der öffentlichen Disk liegen. */
    public function offen(): int
    {
        return Media::query()->where('disk', self::QUELLE)->orWhere('conversions_disk', self::QUELLE)->count();
    }

    /**
     * @param  callable(string):void|null  $melden  Rückmeldung je Problemfall
     * @return array{verschoben: int, nachgezogen: int, ohne_datei: int, fehler: int}
     */
    public function umziehen(bool $probelauf = false, ?callable $melden = null): array
    {
        $melden ??= fn (string $text) => null;
        $stand = ['verschoben' => 0, 'nachgezogen' => 0, 'ohne_datei' => 0, 'fehler' => 0];
        $quelleRoot = Storage::disk(self::QUELLE)->path('');
        $zielRoot = Storage::disk(self::ZIEL)->path('');

        if (! $probelauf) {
            File::ensureDirectoryExists($zielRoot, 0750);
        }

        Media::query()
            ->where(fn ($q) => $q->where('disk', self::QUELLE)->orWhere('conversions_disk', self::QUELLE))
            ->orderBy('id')
            ->chunkById(200, function ($medien) use (&$stand, $probelauf, $melden, $quelleRoot, $zielRoot) {
                foreach ($medien as $media) {
                    $ordner = $this->ordner($media);
                    $von = $quelleRoot.$ordner;
                    $nach = $zielRoot.$ordner;

                    try {
                        $art = match (true) {
                            is_dir($von) && ! is_dir($nach) => 'verschoben',
                            is_dir($von) && is_dir($nach) => 'zusammengefuehrt',
                            is_dir($nach) => 'nachgezogen',
                            default => 'ohne_datei',
                        };

                        if (! $probelauf) {
                            if ($art === 'verschoben') {
                                File::ensureDirectoryExists(dirname($nach), 0750);
                                if (! @rename($von, $nach)) {
                                    throw new \RuntimeException("Ordner {$ordner} konnte nicht verschoben werden.");
                                }
                            } elseif ($art === 'zusammengefuehrt') {
                                $this->zusammenfuehren($von, $nach);
                            }

                            // Auch ohne Datei umstellen: die Datei fehlt schon heute, auf der privaten Disk
                            // antwortet die Auslieferung ebenso mit 404.
                            DB::table('media')->where('id', $media->id)->update([
                                'disk' => $media->disk === self::QUELLE ? self::ZIEL : $media->disk,
                                'conversions_disk' => $media->conversions_disk === self::QUELLE || $media->conversions_disk === null ? self::ZIEL : $media->conversions_disk,
                            ]);
                        }

                        $schluessel = $art === 'zusammengefuehrt' ? 'verschoben' : $art;
                        $stand[$schluessel]++;
                        if ($art === 'ohne_datei') {
                            $melden("Media {$media->id}: keine Datei unter {$ordner}/ – nur Datenbank umgestellt.");
                        }
                    } catch (Throwable $e) {
                        $stand['fehler']++;
                        $melden("Media {$media->id}: ".$e->getMessage());
                    }
                }
            });

        return $stand;
    }

    /** Ordner einer Datei relativ zur Disk (DefaultPathGenerator: [prefix/]{id}). */
    private function ordner(Media $media): string
    {
        $prefix = trim((string) config('media-library.prefix', ''), '/');

        return ($prefix !== '' ? $prefix.'/' : '').$media->getKey();
    }

    /** Dateien aus $von nach $nach verschieben, ohne vorhandene zu überschreiben; leere Ordner entfernen. */
    private function zusammenfuehren(string $von, string $nach): void
    {
        foreach (File::allFiles($von) as $datei) {
            $ziel = $nach.'/'.$datei->getRelativePathname();
            if (! file_exists($ziel)) {
                File::ensureDirectoryExists(dirname($ziel), 0750);
                File::move($datei->getPathname(), $ziel);
            }
        }

        if (File::allFiles($von) === []) {
            File::deleteDirectory($von);
        }
    }
}
