<?php
/**
 * Bescheinigungen als PDF – Briefbogen im Stil der TSV-Vorlagen, eine Seite je Person.
 * Logos/Gestaltung liegen im Plugin (assets/bescheinigung/, öffentlich wie auf der Homepage);
 * Unterschrift und Fußzeile (Bankverbindung) werden aus den im Portal hochgeladenen Word-Vorlagen gelesen.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Text für die PDF-Standardschrift (Windows-1252) */
function tsvp_pdf_t($s)
{
    $s = str_replace(["\u{202F}", "\u{00A0}", '–', '„', '“', '‚', '‘'], [' ', ' ', '-', '"', '"', "'", "'"], (string) $s);
    $r = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
    return $r === false ? utf8_decode($s) : $r;
}

/** Unterschrift (Bild) aus der hochgeladenen Vorlage Mitgliedsbescheinigung – im geschützten Ordner zwischengespeichert. */
function tsvp_besch_unterschrift()
{
    $ziel = trailingslashit(tsvp_private_dir()) . 'unterschrift.png';
    $vorlage = tsvp_besch_vorlage_pfad('mitglied');
    if (is_file($ziel) && (!is_file($vorlage) || filemtime($ziel) >= filemtime($vorlage))) {
        return $ziel;
    }
    if (!is_file($vorlage) || !class_exists('ZipArchive')) {
        return null;
    }
    $zip = new ZipArchive();
    if ($zip->open($vorlage) !== true) {
        return null;
    }
    $best = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        if (!preg_match('#^word/media/.+\.png$#i', $n)) {
            continue;
        }
        $bild = $zip->getFromIndex($i);
        $g = @getimagesizefromstring($bild);
        // Unterschrift: querformatig etwa 2:1 (Logos sind hochkant, die Sportarten-Leiste sehr flach)
        if ($g && $g[0] >= 400 && $g[0] / max(1, $g[1]) >= 1.4 && $g[0] / max(1, $g[1]) <= 3.5) {
            $best = $bild;
        }
    }
    $zip->close();
    if (!$best) {
        return null;
    }
    file_put_contents($ziel, $best);
    return $ziel;
}

/** Fußzeile (Bankverbindung, Vorstand) aus den Vorlagen – Absätze ohne Wiederholungen. */
function tsvp_besch_fusszeile()
{
    $gespeichert = get_option('tsvp_besch_fusszeile');
    if (is_array($gespeichert) && $gespeichert) {
        return $gespeichert;
    }
    $zeilen = [];
    foreach (['blanko', 'fz', 'mitglied'] as $art) { // Blanko-Geschäftspapier zuerst
        $pfad = tsvp_besch_vorlage_pfad($art);
        if (!is_file($pfad) || !class_exists('ZipArchive')) {
            continue;
        }
        $zip = new ZipArchive();
        if ($zip->open($pfad) !== true) {
            continue;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (!preg_match('#^word/footer\d*\.xml$#', $zip->getNameIndex($i))) {
                continue;
            }
            preg_match_all('#<w:p[ >].*?</w:p>#s', $zip->getFromIndex($i), $ps);
            foreach ($ps[0] as $p) {
                preg_match_all('#<w:t(?: [^>]*)?>([^<]*)</w:t>#', $p, $ts);
                $t = trim(preg_replace('/\s+/', ' ', html_entity_decode(implode('', $ts[1]), ENT_QUOTES | ENT_XML1, 'UTF-8')));
                $t = str_replace(' ,', ',', $t);
                if ($t !== '' && !in_array($t, $zeilen, true)) {
                    $zeilen[] = $t;
                }
            }
        }
        $zip->close();
        if ($zeilen) {
            break;
        }
    }
    if ($zeilen) {
        update_option('tsvp_besch_fusszeile', $zeilen, false);
    }
    return $zeilen;
}

/**
 * PDF erzeugen.
 * $art: 'mitglied' | 'fz'; $personen: Liste von Werte-Arrays (wie für die Word-Vorlage) –
 * zusätzlich 'ABTEILUNG_SATZ' (Mitglied) und 'ANREDE' (FZ).
 */
function tsvp_besch_pdf($art, $personen)
{
    if (!class_exists('FPDF')) {
        if (!defined('FPDF_FONTPATH')) {
            define('FPDF_FONTPATH', TSVP_DIR . 'lib/fpdf/font/');
        }
        require_once TSVP_DIR . 'lib/fpdf/fpdf.php';
    }
    $img  = TSVP_DIR . 'assets/bescheinigung/';
    $sig_m = tsvp_besch_unterschrift();
    $fuss = tsvp_besch_fusszeile();

    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetAutoPageBreak(false);
    $pdf->SetTitle(tsvp_pdf_t(tsvp_besch_arten()[$art][0]), false);
    $pdf->SetAuthor('TSV Much 1913 e.V.');
    $pdf->SetCreator('Vereinsportal TSV Much');
    $blau = [29, 63, 124];
    $text = [27, 39, 51];
    $grau = [140, 148, 158];
    $L = 20;      // linker Rand
    $B = 125;     // Textbreite bis zur Seitenleiste

    foreach ($personen as $w) {
        $pdf->AddPage();
        tsvp_briefbogen_zeichnen($pdf, $fuss);

        // --- Inhalt ---
        $pdf->SetTextColor(...$text);
        $pdf->SetFont('Helvetica', '', 10.5);
        $pdf->SetXY($L, 44);
        $pdf->Cell($B, 5, tsvp_pdf_t('Much, ' . $w['DATUM']), 0, 1, 'R');
        $zeile = 5.6;
        $absatz = function ($t, $stil = '', $abstand = 3.2) use ($pdf, $L, $B, $zeile) {
            $pdf->SetFont('Helvetica', $stil, 10.5);
            $pdf->SetX($L);
            $pdf->MultiCell($B, $zeile, tsvp_pdf_t($t), 0, 'L');
            $pdf->Ln($abstand);
        };
        $art = $w['_art'] ?? $art; // Vorschau: verschiedene Arten in einem PDF
        $sig = $art === 'mitglied' ? $sig_m : null;
        if ($art === 'mitglied') {
            $pdf->SetXY($L, 54);
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->Cell($B, 7, tsvp_pdf_t('Bestätigung der Vereinsmitgliedschaft'), 0, 1);
            $pdf->Ln(8);
            $absatz('Sehr geehrte Damen und Herren,', '', 4);
            $absatz('hiermit bestätigen wir die Mitgliedschaft von:', '', 4);
            $pdf->SetX($L);
            $pdf->SetFont('Helvetica', 'B', 10.5);
            $pdf->Cell($B, $zeile, tsvp_pdf_t($w['NAME']), 0, 1);
            $pdf->SetFont('Helvetica', '', 10.5);
            if ($w['GEBURTSDATUM'] !== '') {
                $pdf->SetX($L);
                $pdf->Cell($B, $zeile, tsvp_pdf_t('geboren am ' . $w['GEBURTSDATUM']), 0, 1);
            }
            foreach ([$w['STRASSE'], trim($w['PLZ'] . ' ' . $w['ORT'])] as $z) {
                if ($z !== '') {
                    $pdf->SetX($L);
                    $pdf->Cell($B, $zeile, tsvp_pdf_t($z), 0, 1);
                }
            }
            $pdf->Ln(4);
            $absatz($w['ABTEILUNG_SATZ'], '', 4);
            if ($w['BEITRAGSSATZ'] !== '') {
                $absatz($w['BEITRAGSSATZ'], '', 4);
            }
            $pdf->Ln(4);
            $absatz('Mit sportlichem Gruß', '', 1);
        } else {
            $pdf->SetXY($L, 54);
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->Cell($B, 7, tsvp_pdf_t('Bestätigung über die ehrenamtliche Tätigkeit'), 0, 1);
            $pdf->Ln(8);
            $absatz('Sehr geehrte Damen und Herren,', '', 4);
            $absatz('hiermit wird bestätigt, dass für ' . ($w['ANREDE'] !== '' ? $w['ANREDE'] : ''), '', 1);
            $pdf->SetX($L);
            $pdf->SetFont('Helvetica', 'B', 10.5);
            $pdf->Cell($B, $zeile, tsvp_pdf_t($w['NAME']), 0, 1);
            $pdf->SetFont('Helvetica', '', 10.5);
            foreach (['geboren am: ' => $w['GEBURTSDATUM'], 'wohnhaft in: ' => $w['ANSCHRIFT']] as $lab => $wert) {
                if ($wert === '') {
                    continue;
                }
                $pdf->SetX($L);
                $pdf->Cell($pdf->GetStringWidth(tsvp_pdf_t($lab)), $zeile, tsvp_pdf_t($lab));
                $pdf->SetFont('Helvetica', 'B', 10.5);
                $pdf->Cell(0, $zeile, tsvp_pdf_t($wert), 0, 1);
                $pdf->SetFont('Helvetica', '', 10.5);
            }
            $pdf->Ln(3);
            $absatz('ein erweitertes Führungszeugnis gemäß § 30a Bundeszentralregistergesetz (BZRG) benötigt wird.');
            $absatz('Das Führungszeugnis ist erforderlich für die Ausübung einer ehrenamtlichen Tätigkeit mit Kontakt zu Kindern und Jugendlichen beim', '', 1);
            $absatz('TSV Much 1913 e.V.', 'B');
            $absatz('Wir bitten um Ausstellung des entsprechenden erweiterten Führungszeugnisses.', '', 4);
            $pdf->Ln(2);
            $absatz('Mit freundlichen Grüßen', '', 1);
        }
        if ($sig) {
            $pdf->Image($sig, $L, $pdf->GetY() + 1, 34);
            $pdf->Ln(19);
        } else {
            $pdf->Ln(12);
        }
        $pdf->SetFont('Helvetica', '', 10.5);
        $pdf->SetX($L);
        $pdf->Cell($B, $zeile, 'Florian Gertz', 0, 1);
        $pdf->SetX($L);
        $pdf->Cell($B, $zeile, tsvp_pdf_t('Geschäftsführer TSV Much 1913 e.V.'), 0, 1);
    }
    return $pdf->Output('S');
}

/** Vereins-Briefbogen (Seitenleiste, Wappen, Sportarten, Kontakt, Fußzeile) auf die aktuelle Seite zeichnen. */
function tsvp_briefbogen_zeichnen($pdf, $fuss = null)
{
    $img  = TSVP_DIR . 'assets/bescheinigung/';
    $fuss = $fuss ?? tsvp_besch_fusszeile();
    $blau = [29, 63, 124];
    $text = [27, 39, 51];
    $grau = [140, 148, 158];
    $L = 20;
    $B = 125;
    // --- Briefbogen ---
    $pdf->Image($img . 'seitenleiste.png', 152, 0, 47, 238);
    $pdf->Image($img . 'logo.png', 161, 10, 29);      // farbiges Wappen oben
    $pdf->Image($img . 'logo-grau.png', 157, 180, 37);    // graues Wappen unten
    $pdf->Image($img . 'sportarten.png', $L, 12, 125);
    $pdf->SetTextColor(...$grau);
    $pdf->SetFont('Helvetica', 'B', 16);
    $pdf->SetXY($L, 28);
    $pdf->Cell($B, 8, tsvp_pdf_t('Tradition seit 1913'));
    // Kontakt in der Seitenleiste
    $pdf->SetTextColor(...$blau);
    $pdf->SetFont('Helvetica', 'B', 8.5);
    $pdf->SetXY(155, 60);
    $pdf->Cell(42, 4, tsvp_pdf_t('TSV Much 1913 e.V.'));
    $pdf->SetFont('Helvetica', '', 7.5);
    $pdf->SetTextColor(...$text);
    $y = 68;
    foreach (['Oberheiden 1D', '53804 Much', '', 'Tel.: 01577 / 0385744', '', 'info@tsv-much.de', 'https://tsv-much.de/'] as $z) {
        $pdf->SetXY(155, $y);
        $pdf->Cell(42, 4, tsvp_pdf_t($z));
        $y += $z === '' ? 3 : 4.5;
    }
    // Fußzeile – wie im Blanko-Geschäftspapier: Textfeld 20–192 mm (Innenabstand 2,5 mm), 9 pt, zentriert,
    // „Bankverbindung:“ fett, Abstand nach jedem Absatz
    if ($fuss) {
        $pdf->SetTextColor(0, 0, 0);
        $fx = 22.5;
        $fb = 167;
        $lh = 4.1;
        $pdf->SetY(260.5);
        foreach ($fuss as $z) {
            $pdf->SetFont('Helvetica', '', 9);
            if (strpos($z, 'Bankverbindung:') === 0) {
                $rest = tsvp_pdf_t(substr($z, strlen('Bankverbindung: ')));
                $pdf->SetFont('Helvetica', 'B', 9);
                $breite = $pdf->GetStringWidth('Bankverbindung: ');
                $pdf->SetFont('Helvetica', '', 9);
                $x = $fx + ($fb - $breite - $pdf->GetStringWidth($rest)) / 2;
                $pdf->SetXY($x, $pdf->GetY());
                $pdf->SetFont('Helvetica', 'B', 9);
                $pdf->Cell($breite, $lh, 'Bankverbindung: ');
                $pdf->SetFont('Helvetica', '', 9);
                $pdf->Cell(0, $lh, $rest, 0, 1);
            } else {
                $pdf->SetX($fx);
                $pdf->MultiCell($fb, $lh, tsvp_pdf_t($z), 0, 'C');
            }
            $pdf->SetY($pdf->GetY() + 1.6);
        }
    }
}
