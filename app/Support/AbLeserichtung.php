<?php

namespace App\Support;

/**
 * Erkennt, ob ein fotografiertes/gescanntes Arbeitsblatt quer oder auf dem Kopf liegt – ohne OCR,
 * nur aus der Lage der Textzeilen (reines GD):
 *
 * - quer oder aufrecht: Zwischen Textzeilen liegen (fast) leere Pixelreihen, durchgehend leere Spalten gibt
 *   es im Text kaum (Wortlücken stehen nicht übereinander). Gibt es mehr leere Spalten als Reihen, liegt das
 *   Blatt quer. „Fast leer“ (≤ 4 % der vollsten Reihe), damit Seitenrahmen und Tabellenlinien nicht stören.
 * - oben oder unten: Die Kleinbuchstaben stehen auf der Grundlinie, nach oben ragen nur einzelne
 *   Oberlängen, nach unten noch weniger Unterlängen – innerhalb jeder Textzeile liegt also mehr Tinte im
 *   unteren als im oberen Drittel. Ist es über viele Zeilen umgekehrt, steht das Blatt auf dem Kopf.
 *
 * Nur bei deutlichem Befund wird gedreht; Blätter mit wenig Text (Bilder, Tabellen) bleiben, wie sie sind.
 */
class AbLeserichtung
{
    /** Kantenlänge der Analysekopie – genug für Zeilen, schnell genug für den Upload. */
    private const ANALYSE_PX = 900;

    /**
     * Winkel für imagerotate() (gegen den Uhrzeigersinn): 0, 90, 180 oder 270.
     */
    public static function drehung(\GdImage $bild): int
    {
        $raster = self::raster($bild);
        if ($raster === null) {
            return 0;
        }

        $zeilen = self::leeranteil(self::profil($raster, true));
        $spalten = self::leeranteil(self::profil($raster, false));

        // Schwellen aus dem Praxistest (27 Seiten × 4 Lagen): lieber nicht drehen als falsch drehen –
        // Seiten mit vielen senkrechten Bildern (Laborgeräte) oder wenig Text dürfen nie kippen
        if ($spalten >= 0.3 && $spalten > $zeilen + 0.15) {
            // quer: die Richtung entscheidet die Probe auf beiden Möglichkeiten (aufrecht = unten schwerer)
            $links = self::obenLastig(self::drehen($raster, 90)) ?? 1;
            $rechts = self::obenLastig(self::drehen($raster, 270)) ?? 1;
            $besser = min($links, $rechts);

            return $besser <= -0.1 ? ($links <= $rechts ? 90 : 270) : 0;
        }

        $kopf = self::obenLastig($raster);

        return $zeilen >= 0.4 && $zeilen > $spalten + 0.2 && $kopf !== null && $kopf > 0.15 ? 180 : 0;
    }

    /** Dreht das Bild, wenn nötig, und gibt das (ggf. neue) Bild zurück. */
    public static function ausrichten(\GdImage $bild): \GdImage
    {
        $grad = self::drehung($bild);
        if ($grad === 0) {
            return $bild;
        }
        $gedreht = imagerotate($bild, $grad, imagecolorallocate($bild, 255, 255, 255));
        if (! $gedreht) {
            return $bild;
        }
        imagedestroy($bild);

        return $gedreht;
    }

    /**
     * Binäres Raster (true = Tinte) einer verkleinerten Kopie; null bei (fast) leerem Bild.
     *
     * @return list<list<bool>>|null
     */
    private static function raster(\GdImage $bild): ?array
    {
        $b = imagesx($bild);
        $h = imagesy($bild);
        if ($b < 50 || $h < 50) {
            return null;
        }
        $faktor = min(1, self::ANALYSE_PX / max($b, $h));
        $kb = max(1, (int) round($b * $faktor));
        $kh = max(1, (int) round($h * $faktor));
        $klein = imagecreatetruecolor($kb, $kh);
        imagecopyresampled($klein, $bild, 0, 0, 0, 0, $kb, $kh, $b, $h);

        $grau = [];
        $summe = 0;
        for ($y = 0; $y < $kh; $y++) {
            for ($x = 0; $x < $kb; $x++) {
                $f = imagecolorat($klein, $x, $y);
                $g = (($f >> 16) & 255) * 0.299 + (($f >> 8) & 255) * 0.587 + ($f & 255) * 0.114;
                $grau[$y][$x] = $g;
                $summe += $g;
            }
        }
        imagedestroy($klein);

        // Schwelle am Papier ausrichten (Fotos sind oft grau/schattig)
        $schwelle = min(150, $summe / ($kb * $kh) * 0.72);
        $raster = [];
        $tinte = 0;
        foreach ($grau as $y => $reihe) {
            foreach ($reihe as $x => $g) {
                $raster[$y][$x] = $g < $schwelle;
                $tinte += $g < $schwelle ? 1 : 0;
            }
        }
        $anteil = $tinte / ($kb * $kh);

        return $anteil > 0.002 && $anteil < 0.5 ? $raster : null;
    }

    /** @return list<int> Tinte je Zeile (true) bzw. je Spalte (false) */
    private static function profil(array $raster, bool $zeilen): array
    {
        $profil = [];
        foreach ($raster as $y => $reihe) {
            foreach ($reihe as $x => $tinte) {
                if ($tinte) {
                    $i = $zeilen ? $y : $x;
                    $profil[$i] = ($profil[$i] ?? 0) + 1;
                }
            }
        }
        $laenge = $zeilen ? count($raster) : count($raster[0]);

        return array_map(fn ($i) => $profil[$i] ?? 0, range(0, $laenge - 1));
    }

    /** Anteil (fast) leerer Reihen zwischen der ersten und letzten Tinte eines Profils. */
    private static function leeranteil(array $profil): float
    {
        $mitTinte = array_keys(array_filter($profil, fn ($v) => $v > 0));
        if (! $mitTinte) {
            return 0;
        }
        $grenze = max($profil) * 0.04;
        $von = min($mitTinte);
        $bis = max($mitTinte);
        $leer = 0;
        for ($i = $von; $i <= $bis; $i++) {
            $leer += $profil[$i] <= $grenze ? 1 : 0;
        }

        return $leer / ($bis - $von + 1);
    }

    /**
     * Ober- minus Unterlängen über alle Textzeilen, normiert (−1 … 1); null, wenn zu wenige Zeilen.
     */
    private static function obenLastig(array $raster): ?float
    {
        $profil = self::profil($raster, true);
        $hoehe = count($profil);
        $schwelle = max(1, (int) round(max($profil) * 0.04));
        $baender = [];
        $start = null;
        foreach ($profil as $i => $tinte) {
            if ($tinte > $schwelle && $start === null) {
                $start = $i;
            }
            if (($tinte <= $schwelle || $i === $hoehe - 1) && $start !== null) {
                $ende = $i - 1;
                $zeilenhoehe = $ende - $start + 1;
                // nur Bänder in Textzeilenhöhe (keine Linien, keine Bilder)
                if ($zeilenhoehe >= 6 && $zeilenhoehe <= $hoehe * 0.06) {
                    $baender[] = [$start, $ende];
                }
                $start = null;
            }
        }
        if (count($baender) < 6) {
            return null;
        }

        $oben = 0;
        $unten = 0;
        foreach ($baender as [$a, $e]) {
            $drittel = max(1, (int) floor(($e - $a + 1) / 3));
            $oben += array_sum(array_slice($profil, $a, $drittel));
            $unten += array_sum(array_slice($profil, $e - $drittel + 1, $drittel));
        }

        return ($oben + $unten) > 0 ? ($oben - $unten) / ($oben + $unten) : null;
    }

    /** Raster gegen den Uhrzeigersinn drehen (90 oder 270 Grad) – wie imagerotate(). */
    private static function drehen(array $raster, int $grad): array
    {
        $h = count($raster);
        $b = count($raster[0]);
        $neu = [];
        for ($y = 0; $y < $b; $y++) {
            for ($x = 0; $x < $h; $x++) {
                $neu[$y][$x] = $grad === 90
                    ? $raster[$x][$b - 1 - $y]
                    : $raster[$h - 1 - $x][$y];
            }
        }

        return $neu;
    }
}
