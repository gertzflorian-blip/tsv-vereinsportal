<?php
/**
 * Protokollbauer: Sitzungen (Vorstand, Vereinsrat, Jahreshauptversammlung) im Portal protokollieren.
 * Entwurf speichern → Vorschau → Abschließen (PDF im Briefbogen unter „Protokolle“, Aufgaben als ToDos,
 * Mail an die Anwesenden).
 */

if (!defined('ABSPATH')) {
    exit;
}

function tsvp_sitzung_arten()
{
    return [
        'vorstand'   => ['Vorstandssitzung', 'vorstandssitzung'],
        'vereinsrat' => ['Vereinsratssitzung', 'vereinsratssitzung'],
        'jhv'        => ['Jahreshauptversammlung', 'jahreshauptversammlung'],
    ];
}

function tsvp_darf_protokoll_schreiben($u)
{
    return $u && tsvp_is_vorstand($u) && !tsvp_in_ansicht($u);
}

function tsvp_sitzung_get($id)
{
    global $wpdb;
    $s = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('sitzungen') . ' WHERE id = %d', (int) $id));
    if ($s) {
        $s->teilnehmer = json_decode((string) $s->teilnehmer, true) ?: [];
        $s->tops = json_decode((string) $s->tops, true) ?: [];
    }
    return $s;
}

/** Stimmberechtigte/geladene Personen je Sitzungsart (aus den Personen im Portal). */
function tsvp_sitzung_personen($art)
{
    global $wpdb;
    $rollen = $art === 'vorstand' ? "('vorstand')" : "('vorstand','abteilungsleiter')";
    $rows = $wpdb->get_results('SELECT id, name, rolle, funktion, abteilung_id FROM ' . tsvp_t('benutzer') . " WHERE aktiv = 1 AND funktionskonto = 0 AND rolle IN $rollen ORDER BY FIELD(rolle,'vorstand','abteilungsleiter'), name");
    $out = [];
    foreach ($rows as $r) {
        $out[] = ['id' => (int) $r->id, 'name' => $r->name, 'funktion' => tsvp_sitzung_funktion($r), 'vorstand' => $r->rolle === 'vorstand'];
    }
    return $out;
}

function tsvp_sitzung_funktion($r)
{
    if ($r->rolle === 'vorstand') {
        $f = function_exists('tsvp_vorstand_funktionen') ? (tsvp_vorstand_funktionen()[$r->funktion] ?? '') : '';
        return $f !== '' ? $f : 'Vorstand';
    }
    return 'Abteilungsleitung' . ($r->abteilung_id ? ' ' . tsvp_abteilung_name($r->abteilung_id) : '');
}

function tsvp_sitzung_titel($s)
{
    $art = tsvp_sitzung_arten()[$s->art][0] ?? 'Sitzung';
    return 'Protokoll der ' . $art . ($s->datum ? ' vom ' . tsvp_datum($s->datum) : '');
}

/* ------------------------------------------------------------------ */
/* Speichern / Abschließen                                              */
/* ------------------------------------------------------------------ */

/** Formulardaten → Sitzung (ohne Speichern). */
function tsvp_sitzung_aus_post($alt)
{
    $art = sanitize_key(tsvp_post('art'));
    if (!isset(tsvp_sitzung_arten()[$art])) {
        $art = $alt->art ?? 'vorstand';
    }
    $zeit = function ($k) { $v = (string) tsvp_post($k); return preg_match('/^\d{2}:\d{2}$/', $v) ? $v : ''; };
    $datum = sanitize_text_field(tsvp_post('datum'));
    $s = (object) [
        'id'       => (int) ($alt->id ?? 0),
        'art'      => $art,
        'datum'    => tsvp_ist_datum($datum) ? $datum : null,
        'beginn'   => $zeit('beginn'),
        'ende'     => $zeit('ende'),
        'ort'      => mb_substr(sanitize_text_field(tsvp_post('ort')), 0, 190),
        'leitung'  => mb_substr(sanitize_text_field(tsvp_post('leitung')), 0, 190),
        'protokoll' => mb_substr(sanitize_text_field(tsvp_post('protokoll')), 0, 190),
        'gaeste'   => sanitize_textarea_field(wp_unslash($_POST['gaeste'] ?? '')),
        'mitglieder_anzahl' => absint(tsvp_post('mitglieder_anzahl')),
        'beschlussfaehig' => tsvp_post('beschlussfaehig') ? 1 : 0,
        'status'   => $alt->status ?? 'entwurf',
    ];
    // Unterschriften: neu gezeichnet ersetzt, „entfernen“ löscht, sonst bleibt die gespeicherte
    foreach (['sig_leitung', 'sig_protokoll'] as $k) {
        $neu = tsvp_sig_aus_post($k);
        $s->$k = $neu !== '' ? $neu : (tsvp_post($k . '_weg') ? '' : (string) ($alt->$k ?? ''));
    }
    // Teilnehmende: Personen der Sitzungsart, Status aus dem Formular
    $status = (array) ($_POST['teil'] ?? []);
    $s->teilnehmer = [];
    foreach (tsvp_sitzung_personen($art) as $p) {
        $st = sanitize_key($status[$p['id']] ?? 'fehlt');
        $p['status'] = in_array($st, ['anwesend', 'entschuldigt', 'fehlt'], true) ? $st : 'fehlt';
        $s->teilnehmer[] = $p;
    }
    // Tagesordnung
    $s->tops = [];
    foreach ((array) wp_unslash($_POST['top'] ?? []) as $t) {
        $titel = trim(sanitize_text_field($t['titel'] ?? ''));
        $notiz = trim(sanitize_textarea_field($t['notiz'] ?? ''));
        $b = [];
        foreach ((array) ($t['b'] ?? []) as $x) {
            $text = trim(sanitize_textarea_field($x['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $b[] = ['text' => $text, 'einstimmig' => !empty($x['einstimmig']) ? 1 : 0,
                'ja' => absint($x['ja'] ?? 0), 'nein' => absint($x['nein'] ?? 0), 'enth' => absint($x['enth'] ?? 0)];
        }
        $a = [];
        foreach ((array) ($t['a'] ?? []) as $x) {
            $text = trim(sanitize_textarea_field($x['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $bis = sanitize_text_field($x['bis'] ?? '');
            $wer = (string) ($x['wer'] ?? '');
            $a[] = ['text' => mb_substr($text, 0, 2000), 'wer' => $wer === 'al' ? 'al' : absint($wer), 'bis' => tsvp_ist_datum($bis) ? $bis : '',
                'todo' => absint($x['todo'] ?? 0), 'gemailt' => !empty($x['gemailt']) ? 1 : 0];
        }
        if ($titel === '' && $notiz === '' && !$b && !$a) {
            continue;
        }
        $s->tops[] = ['titel' => mb_substr($titel !== '' ? $titel : 'Ohne Titel', 0, 190), 'notiz' => $notiz, 'b' => $b, 'a' => $a];
    }
    return $s;
}

function tsvp_sitzung_speichern_db($u, $s)
{
    global $wpdb;
    $daten = [
        'art' => $s->art, 'datum' => $s->datum, 'beginn' => $s->beginn, 'ende' => $s->ende, 'ort' => $s->ort,
        'leitung' => $s->leitung, 'protokoll' => $s->protokoll, 'gaeste' => $s->gaeste,
        'mitglieder_anzahl' => $s->mitglieder_anzahl, 'beschlussfaehig' => $s->beschlussfaehig,
        'teilnehmer' => wp_json_encode($s->teilnehmer), 'tops' => wp_json_encode($s->tops),
        'status' => $s->status, 'geaendert_am' => tsvp_now(),
        'sig_leitung' => $s->sig_leitung ?? '', 'sig_protokoll' => $s->sig_protokoll ?? '',
    ];
    if ($s->id) {
        $wpdb->update(tsvp_t('sitzungen'), $daten, ['id' => $s->id]);
    } else {
        $wpdb->insert(tsvp_t('sitzungen'), $daten + ['erstellt_von' => (int) $u->id, 'created_at' => tsvp_now()]);
        $s->id = (int) $wpdb->insert_id;
    }
    return $s->id;
}

/** Ein Formular, mehrere Knöpfe: speichern | vorschau | word | abschliessen. */
function tsvp_action_sitzung_speichern($u)
{
    if (!tsvp_darf_protokoll_schreiben($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $alt = absint(tsvp_post('id')) ? tsvp_sitzung_get(absint(tsvp_post('id'))) : null;
    if ($alt && $alt->status === 'abgeschlossen') {
        tsvp_redirect(['bereich' => 'dokumente', 'sitzung' => $alt->id, 'tsvp_msg' => 'sitzung_fertig']);
    }
    $s = tsvp_sitzung_aus_post($alt);
    $id = tsvp_sitzung_speichern_db($u, $s);
    $zurueck = ['bereich' => 'dokumente', 'sitzung' => $id];
    $was = sanitize_key(tsvp_post('was'));
    if ($was === 'vorschau') {
        tsvp_besch_senden(tsvp_protokoll_pdf($s), 'Vorschau.pdf', 'application/pdf', false, true);
    }
    if ($was === 'word') {
        $pfad = tsvp_protokoll_docx($s);
        if (!$pfad) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'sitzung_keine_vorlage']);
        }
        tsvp_besch_senden($pfad, tsvp_protokoll_dateiname($s) . '.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', true);
    }
    if ($was === 'abschliessen') {
        tsvp_sitzung_abschliessen($u, $s);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => 'sitzung_gespeichert']);
}

function tsvp_action_sitzung_loeschen($u)
{
    global $wpdb;
    $s = tsvp_sitzung_get(absint(tsvp_post('id')));
    if (!tsvp_darf_protokoll_schreiben($u) || !$s || $s->status === 'abgeschlossen') {
        tsvp_redirect(['bereich' => 'dokumente', 'tsvp_msg' => 'keine_rechte']);
    }
    $wpdb->delete(tsvp_t('sitzungen'), ['id' => $s->id]);
    tsvp_redirect(['bereich' => 'dokumente', 'tsvp_msg' => 'sitzung_geloescht']);
}

function tsvp_protokoll_dateiname($s)
{
    $art = tsvp_sitzung_arten()[$s->art][0] ?? 'Sitzung';
    return 'Protokoll_' . str_replace(' ', '_', remove_accents($art)) . '_' . ($s->datum ?: 'ohne_Datum');
}

/** Generiertes PDF als Dokument unter „Protokolle“ ablegen. */
function tsvp_protokoll_ablegen($u, $inhalt, $titel, $kategorie, $sicht, $datum, $dateiname, $beschreibung = '')
{
    global $wpdb;
    $ziel = bin2hex(random_bytes(16)) . '.pdf';
    file_put_contents(trailingslashit(tsvp_private_dir()) . $ziel, $inhalt);
    $wpdb->insert(tsvp_t('dokumente'), [
        'titel' => mb_substr($titel, 0, 190), 'beschreibung' => $beschreibung, 'kategorie' => $kategorie,
        'sichtbarkeit' => $sicht, 'abteilung_id' => 0, 'sitzung_datum' => $datum, 'datei' => $ziel,
        'dateiname' => sanitize_file_name($dateiname . '.pdf'), 'mime' => 'application/pdf', 'groesse' => strlen($inhalt),
        'benutzer_id' => (int) $u->id, 'created_at' => tsvp_now(),
    ]);
    return (int) $wpdb->insert_id;
}

function tsvp_sitzung_abschliessen($u, $s)
{
    global $wpdb;
    $zurueck = ['bereich' => 'dokumente', 'sitzung' => $s->id];
    if (!$s->datum || !$s->tops) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'sitzung_unvollstaendig']);
    }
    $art_l = tsvp_sitzung_arten()[$s->art][0];
    // 1) Aufgaben → ToDos
    $jetzt = tsvp_now();
    foreach ($s->tops as $i => &$t) {
        foreach ($t['a'] as &$a) {
            if (!$a['wer'] || $a['todo']) {
                continue;
            }
            $bezug = 'Aus der ' . $art_l . ' vom ' . tsvp_datum($s->datum) . ', TOP ' . ($i + 1) . ': ' . $t['titel'];
            $titel = mb_strlen($a['text']) > 120 ? rtrim(mb_substr($a['text'], 0, 117)) . '…' : $a['text'];
            $titel = preg_replace('/\s+/', ' ', $titel);
            // Abteilungsleitungen haben keine ToDo-Liste: sie bekommen die Aufgabe per E-Mail,
            // die Protokollführung ein ToDo zum Nachhalten.
            $empf = tsvp_pbau_al_empfaenger($a['wer']);
            if ($empf) {
                // Keine Mail beim Abschließen – verschickt wird später bewusst über das abgeschlossene Protokoll
                $zust = (int) $u->id;
                $text = $bezug . "\n\nAufgabe für " . ($a['wer'] === 'al' ? 'alle Abteilungsleitungen' : $empf[0]->name) . ' – verschicken kannst du sie im Portal unter Protokolle → ' . tsvp_sitzung_titel($s) . " → „Aufgaben an Abteilungsleitungen“.\n\n" . $a['text'];
                $titel = 'Nachhalten: ' . $titel;
            } else {
                $zust = (int) $a['wer'];
                $text = $bezug . (mb_strlen($a['text']) > 120 ? "\n\n" . $a['text'] : '');
            }
            $wpdb->insert(tsvp_t('todos'), [
                'titel' => mb_substr($titel, 0, 190), 'text' => $text,
                'prio' => 'normal', 'faellig' => $a['bis'] ?: null, 'zustaendig_id' => $zust, 'status' => 'offen',
                'erstellt_von' => (int) $u->id, 'erinnert' => '', 'created_at' => $jetzt, 'geaendert_am' => $jetzt,
            ]);
            $a['todo'] = (int) $wpdb->insert_id;
        }
        unset($a);
    }
    unset($t);
    // 2) Protokoll-PDF ablegen (Vorstandssitzung nur für den Vorstand)
    $pdf = tsvp_protokoll_pdf($s);
    $kat = tsvp_sitzung_arten()[$s->art][1];
    $sicht = $s->art === 'vorstand' ? 'vorstand' : 'leitung';
    $s->dokument_id = tsvp_protokoll_ablegen($u, $pdf, tsvp_sitzung_titel($s), $kat, $sicht, $s->datum, tsvp_protokoll_dateiname($s), 'Im Portal erstellt');
    // 4) Abschließen
    $s->status = 'abgeschlossen';
    tsvp_sitzung_speichern_db($u, $s);
    $wpdb->update(tsvp_t('sitzungen'), ['dokument_id' => (int) $s->dokument_id, 'abgeschlossen_am' => $jetzt], ['id' => $s->id]);
    // Beim Abschließen werden keine Mails verschickt – das Protokoll geht später über den Knopf raus
    $n = 0;
    tsvp_redirect(['bereich' => 'dokumente', 'sitzung' => $s->id, 'tsvp_msg' => 'sitzung_abgeschlossen', 'n' => $n]);
}

/* ------------------------------------------------------------------ */
/* PDF                                                                  */
/* ------------------------------------------------------------------ */

function tsvp_protokoll_pdf($s, $nur_beschluesse = false)
{
    if (!class_exists('FPDF')) {
        if (!defined('FPDF_FONTPATH')) {
            define('FPDF_FONTPATH', TSVP_DIR . 'lib/fpdf/font/');
        }
        require_once TSVP_DIR . 'lib/fpdf/fpdf.php';
    }
    $fuss = tsvp_besch_fusszeile();
    $pdf = new class('P', 'mm', 'A4') extends FPDF {
        public $fuss = [];
        public function Header()
        {
            // Briefbogen ohne automatischen Umbruch zeichnen (Fußzeile liegt unterhalb der Umbruchgrenze),
            // danach Umbruch für den Inhalt immer wieder einschalten
            $this->SetAutoPageBreak(false);
            tsvp_briefbogen_zeichnen($this, $this->fuss);
            $this->SetAutoPageBreak(true, 47);
            $this->SetTextColor(27, 39, 51);
            $this->SetXY(20, 44);
        }
        public function Footer()
        {
            $this->SetAutoPageBreak(false);
            $this->SetFont('Helvetica', '', 7.5);
            $this->SetTextColor(140, 148, 158);
            $this->SetXY(20, 251);
            $this->Cell(125, 4, 'Seite ' . $this->PageNo() . ' von {nb}', 0, 0, 'R');
            $this->SetAutoPageBreak(true, 47);
        }
    };
    $pdf->fuss = $fuss;
    $pdf->AliasNbPages();
    $pdf->SetMargins(20, 44, 65);
    $pdf->SetAutoPageBreak(true, 47);
    $art_l = tsvp_sitzung_arten()[$s->art][0];
    $pdf->SetTitle(tsvp_pdf_t($nur_beschluesse ? 'Beschlüsse der ' . $art_l : tsvp_sitzung_titel($s)), false);
    $pdf->SetAuthor('TSV Much 1913 e.V.');
    $pdf->SetCreator('Vereinsportal TSV Much');
    $pdf->AddPage();
    $B = 125;
    $blau = [29, 63, 124];
    $txt = function ($t, $stil = '', $gr = 10, $h = 5.2, $nach = 1.5) use ($pdf, $B) {
        $pdf->SetFont('Helvetica', $stil, $gr);
        $pdf->SetX(20);
        $pdf->MultiCell($B, $h, tsvp_pdf_t($t), 0, 'L');
        if ($nach) {
            $pdf->Ln($nach);
        }
    };
    $ueber = function ($t) use ($pdf, $B, $blau) {
        if ($pdf->GetY() > 228) {
            $pdf->AddPage();
        }
        $pdf->Ln(2);
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->SetTextColor(...$blau);
        $pdf->SetX(20);
        $pdf->MultiCell($B, 6, tsvp_pdf_t($t), 0, 'L');
        $pdf->SetDrawColor(205, 214, 226);
        $pdf->Line(20, $pdf->GetY() + .5, 20 + $B, $pdf->GetY() + .5);
        $pdf->Ln(2.5);
        $pdf->SetTextColor(27, 39, 51);
    };
    $paar = function ($k, $v) use ($pdf, $B) {
        $pdf->SetX(20);
        $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->Cell(38, 5.2, tsvp_pdf_t($k));
        $pdf->SetFont('Helvetica', '', 9.5);
        $pdf->MultiCell($B - 38, 5.2, tsvp_pdf_t($v), 0, 'L');
    };

    // Anzahl Zeilen eines Textes bei gegebener Breite (für „nicht über den Seitenumbruch teilen“)
    $zeilen = function ($t, $breite, $gr, $stil = '') use ($pdf) {
        $pdf->SetFont('Helvetica', $stil, $gr);
        $n = 0;
        foreach (explode("\n", tsvp_pdf_t($t)) as $absatz) {
            $z = '';
            $n++;
            foreach (preg_split('/ +/', $absatz) as $wort) {
                $probe = $z === '' ? $wort : $z . ' ' . $wort;
                if ($pdf->GetStringWidth($probe) > $breite - 2 && $z !== '') {
                    $n++;
                    $z = $wort;
                } else {
                    $z = $probe;
                }
            }
        }
        return $n;
    };
    // Farbiger Block (Beschluss grün, Aufgabe orange) mit Strich links – bleibt auf einer Seite
    $block = function ($titel, $text, $fuss, $farbe) use ($pdf, $B, $zeilen) {
        $hoehe = 5 + $zeilen($text, $B - 6, 10) * 5.2 + ($fuss !== '' ? $zeilen($fuss, $B - 6, 9, 'I') * 5 : 0) + 1;
        if ($pdf->GetY() + $hoehe > 250 && $hoehe < 190) {
            $pdf->AddPage();
        }
        $y0 = $pdf->GetY();
        $seite = $pdf->PageNo();
        $pdf->SetX(24);
        $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->SetTextColor(...$farbe);
        $pdf->Cell($B - 4, 5, tsvp_pdf_t($titel), 0, 1);
        $pdf->SetTextColor(27, 39, 51);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetX(24);
        $pdf->MultiCell($B - 6, 5.2, tsvp_pdf_t($text), 0, 'L');
        if ($fuss !== '') {
            $pdf->SetFont('Helvetica', 'I', 9);
            $pdf->SetX(24);
            $pdf->MultiCell($B - 6, 5, tsvp_pdf_t($fuss), 0, 'L');
        }
        $y1 = $pdf->GetY();
        $pdf->SetDrawColor(...$farbe);
        $pdf->SetLineWidth(.8);
        $pdf->Line(21, ($pdf->PageNo() === $seite ? $y0 : 44) + .5, 21, $y1 - .5);
        $pdf->SetLineWidth(.2);
        $pdf->Ln(3);
    };

    // Kopf
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->SetXY(20, 44);
    $pdf->Cell($B, 5, tsvp_pdf_t('Much, ' . ($s->datum ? tsvp_datum($s->datum) : '')), 0, 1, 'R');
    $pdf->Ln(4);
    $pdf->SetFont('Helvetica', 'B', 13.5);
    $pdf->SetX(20);
    $pdf->MultiCell($B, 7, tsvp_pdf_t($nur_beschluesse ? 'Beschlüsse der ' . $art_l . ($s->datum ? ' vom ' . tsvp_datum($s->datum) : '') : tsvp_sitzung_titel($s)), 0, 'L');
    $pdf->Ln(3);
    $zeit = trim($s->beginn . ($s->ende ? ' – ' . $s->ende : '') . ($s->beginn ? ' Uhr' : ''));
    if ($zeit !== '') {
        $paar('Zeit', $zeit);
    }
    if ($s->ort !== '') {
        $paar('Ort', $s->ort);
    }
    if (!$nur_beschluesse) {
        if ($s->leitung !== '') {
            $paar('Sitzungsleitung', $s->leitung);
        }
        if ($s->protokoll !== '') {
            $paar('Protokoll', $s->protokoll);
        }
        $an = array_filter($s->teilnehmer, function ($p) { return $p['status'] === 'anwesend'; });
        $ent = array_filter($s->teilnehmer, function ($p) { return $p['status'] === 'entschuldigt'; });
        $fehlt = array_filter($s->teilnehmer, function ($p) { return $p['status'] === 'fehlt'; });
        $liste = function ($ps) { return implode(', ', array_map(function ($p) { return $p['name'] . ($p['funktion'] ? ' (' . $p['funktion'] . ')' : ''); }, $ps)); };
        if ($s->art === 'jhv' && $s->mitglieder_anzahl) {
            $paar('Anwesende Mitglieder', (string) $s->mitglieder_anzahl);
        }
        $paar('Anwesend', $an ? $liste($an) : '–');
        if ($ent) {
            $paar('Entschuldigt', $liste($ent));
        }
        if ($fehlt) {
            $paar('Nicht anwesend', $liste($fehlt));
        }
        if (trim($s->gaeste) !== '') {
            $paar('Gäste', preg_replace('/\s*\n\s*/', ', ', trim($s->gaeste)));
        }
        $pdf->Ln(1.5);
        $txt(($s->beschlussfaehig ? 'Die Beschlussfähigkeit wurde festgestellt.' : 'Die Beschlussfähigkeit wurde nicht festgestellt.')
            . ' (' . count($an) . ' von ' . count($s->teilnehmer) . ' geladenen Personen anwesend)', 'I', 9.5);

        // Tagesordnung
        $ueber('Tagesordnung');
        foreach ($s->tops as $i => $t) {
            $txt('TOP ' . ($i + 1) . '   ' . $t['titel'], '', 10, 5.2, 0);
        }
    }

    // Punkte
    $nr = 0;
    foreach ($s->tops as $i => $t) {
        if ($nur_beschluesse && !$t['b']) {
            continue;
        }
        $ueber('TOP ' . ($i + 1) . ' – ' . $t['titel']);
        if (!$nur_beschluesse && $t['notiz'] !== '') {
            foreach (preg_split('/\n{2,}/', $t['notiz']) as $abs) {
                $zeilen = preg_split('/\n/', $abs);
                foreach ($zeilen as $z) {
                    if (preg_match('/^\s*[-•*]\s+(.*)$/u', $z, $m)) {
                        $pdf->SetFont('Helvetica', '', 10);
                        $pdf->SetX(22);
                        $pdf->Cell(4, 5.2, chr(149));
                        $pdf->MultiCell($B - 6, 5.2, tsvp_pdf_t($m[1]), 0, 'L');
                    } else {
                        $txt($z, '', 10, 5.2, 0);
                    }
                }
                $pdf->Ln(2);
            }
        }
        foreach ($t['b'] as $b) {
            $nr++;
            $ergebnis = $b['einstimmig'] ? 'einstimmig angenommen'
                : ('Ja ' . $b['ja'] . ' · Nein ' . $b['nein'] . ' · Enthaltung ' . $b['enth'] . ' – ' . ($b['ja'] > $b['nein'] ? 'angenommen' : 'abgelehnt'));
            $block('Beschluss ' . $nr, $b['text'], 'Abstimmung: ' . $ergebnis, [26, 138, 58]);
        }
        if (!$nur_beschluesse && $t['a']) {
            foreach ($t['a'] as $a) {
                $wer = tsvp_pbau_wer_name($a['wer']);
                $fuss = trim(($wer ? 'Zuständig: ' . $wer : '') . ($wer && $a['bis'] ? ' · ' : '') . ($a['bis'] ? 'bis ' . tsvp_datum($a['bis']) : ''));
                $block('Aufgabe', $a['text'], $fuss, [224, 102, 31]);
            }
        }
    }

    // Unterschriften
    if (!$nur_beschluesse) {
        if ($pdf->GetY() > 215) {
            $pdf->AddPage();
        }
        $pdf->Ln(4);
        $y = $pdf->GetY() + 16;
        // Unterschriften (falls im Portal unterschrieben) über die Linien setzen
        foreach ([['sig_leitung', 20], ['sig_protokoll', 87]] as [$k, $x]) {
            $sig = (string) ($s->$k ?? '');
            if (strpos($sig, 'data:image/png;base64,') === 0) {
                $tmp = wp_tempnam('sig.png');
                file_put_contents($tmp, base64_decode(substr($sig, 22)));
                $info = @getimagesize($tmp);
                if ($info && $info[0] && $info[1]) {
                    $h = 14;
                    $w = min(58, $h * $info[0] / $info[1]);
                    $h = $w * $info[1] / $info[0];
                    $pdf->Image($tmp, $x, $y - $h - .5, $w, $h, 'PNG');
                }
                @unlink($tmp);
            }
        }
        $pdf->SetDrawColor(120, 130, 140);
        $pdf->Line(20, $y, 78, $y);
        $pdf->Line(87, $y, 145, $y);
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->SetXY(20, $y + 1);
        $pdf->Cell(58, 4.5, tsvp_pdf_t('Sitzungsleitung' . ($s->leitung ? ': ' . $s->leitung : '')));
        $pdf->SetXY(87, $y + 1);
        $pdf->Cell(58, 4.5, tsvp_pdf_t('Protokoll' . ($s->protokoll ? ': ' . $s->protokoll : '')));
    }
    return $pdf->Output('S');
}

/* ------------------------------------------------------------------ */
/* Word (Blanko-Geschäftspapier)                                        */
/* ------------------------------------------------------------------ */

function tsvp_protokoll_docx($s)
{
    $vorlage = tsvp_besch_vorlage_pfad('blanko');
    if (!is_file($vorlage) || !class_exists('ZipArchive')) {
        return '';
    }
    $x = function ($t) { return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
    $p = function ($t, $fett = false, $gr = 21, $nach = 80, $farbe = '', $strich = '', $kursiv = false) use ($x) {
        $rpr = '<w:rPr>' . ($fett ? '<w:b/>' : '') . ($kursiv ? '<w:i/>' : '') . ($farbe ? '<w:color w:val="' . $farbe . '"/>' : '') . '<w:sz w:val="' . $gr . '"/></w:rPr>';
        $runs = [];
        foreach (explode("\n", $t) as $i => $z) {
            $runs[] = ($i ? '<w:r>' . $rpr . '<w:br/></w:r>' : '') . '<w:r>' . $rpr . '<w:t xml:space="preserve">' . $x($z) . '</w:t></w:r>';
        }
        // $strich: farbiger Strich links (Beschluss grün, Aufgabe orange)
        $ppr = '<w:pPr>' . ($strich ? '<w:keepNext/><w:pBdr><w:left w:val="single" w:sz="18" w:space="8" w:color="' . $strich . '"/></w:pBdr>' : '')
            . '<w:spacing w:after="' . $nach . '"/>' . ($strich ? '<w:ind w:left="220"/>' : '') . '</w:pPr>';
        return '<w:p>' . $ppr . implode('', $runs) . '</w:p>';
    };
    $art_l = tsvp_sitzung_arten()[$s->art][0];
    $o = $p('Much, ' . ($s->datum ? tsvp_datum($s->datum) : ''), false, 21, 200);
    $o .= $p(tsvp_sitzung_titel($s), true, 27, 160);
    $zeit = trim($s->beginn . ($s->ende ? ' – ' . $s->ende : '') . ($s->beginn ? ' Uhr' : ''));
    $an = array_filter($s->teilnehmer, function ($q) { return $q['status'] === 'anwesend'; });
    $ent = array_filter($s->teilnehmer, function ($q) { return $q['status'] === 'entschuldigt'; });
    $liste = function ($ps) { return implode(', ', array_map(function ($q) { return $q['name'] . ($q['funktion'] ? ' (' . $q['funktion'] . ')' : ''); }, $ps)); };
    foreach (array_filter([
        'Zeit' => $zeit, 'Ort' => $s->ort, 'Sitzungsleitung' => $s->leitung, 'Protokoll' => $s->protokoll,
        'Anwesende Mitglieder' => $s->art === 'jhv' && $s->mitglieder_anzahl ? (string) $s->mitglieder_anzahl : '',
        'Anwesend' => $liste($an), 'Entschuldigt' => $liste($ent), 'Gäste' => preg_replace('/\s*\n\s*/', ', ', trim($s->gaeste)),
    ]) as $k => $v) {
        $o .= '<w:p><w:pPr><w:spacing w:after="40"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">' . $x($k) . ': </w:t></w:r><w:r><w:rPr><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">' . $x($v) . '</w:t></w:r></w:p>';
    }
    $o .= $p($s->beschlussfaehig ? 'Die Beschlussfähigkeit wurde festgestellt.' : 'Die Beschlussfähigkeit wurde nicht festgestellt.', false, 20, 200);
    $o .= $p('Tagesordnung', true, 23, 80, '1D3F7C');
    foreach ($s->tops as $i => $t) {
        $o .= $p('TOP ' . ($i + 1) . '   ' . $t['titel'], false, 21, 20);
    }
    $nr = 0;
    foreach ($s->tops as $i => $t) {
        $o .= $p('', false, 10, 80);
        $o .= $p('TOP ' . ($i + 1) . ' – ' . $t['titel'], true, 23, 80, '1D3F7C');
        if ($t['notiz'] !== '') {
            $o .= $p($t['notiz']);
        }
        foreach ($t['b'] as $b) {
            $nr++;
            $erg = $b['einstimmig'] ? 'einstimmig angenommen' : ('Ja ' . $b['ja'] . ' · Nein ' . $b['nein'] . ' · Enthaltung ' . $b['enth'] . ' – ' . ($b['ja'] > $b['nein'] ? 'angenommen' : 'abgelehnt'));
            $o .= $p('Beschluss ' . $nr, true, 20, 0, '146C2E', '1A8A3A') . $p($b['text'], false, 21, 0, '', '1A8A3A') . str_replace('<w:keepNext/>', '', $p('Abstimmung: ' . $erg, false, 18, 0, '', '1A8A3A', true)) . $p('', false, 10, 60);
        }
        foreach ($t['a'] as $a) {
            $wer = tsvp_pbau_wer_name($a['wer']);
            $fuss = trim(($wer ? 'Zuständig: ' . $wer : '') . ($wer && $a['bis'] ? ' · ' : '') . ($a['bis'] ? 'bis ' . tsvp_datum($a['bis']) : ''));
            $o .= $p('Aufgabe', true, 20, 0, 'C0561A', 'E0661F') . ($fuss !== '' ? $p($a['text'], false, 21, 0, '', 'E0661F') . str_replace('<w:keepNext/>', '', $p($fuss, false, 18, 0, '', 'E0661F', true))
                : str_replace('<w:keepNext/>', '', $p($a['text'], false, 21, 0, '', 'E0661F'))) . $p('', false, 10, 60);
        }
    }
    $o .= $p('', false, 21, 600) . $p('______________________________          ______________________________', false, 20, 20)
        . $p('Sitzungsleitung' . ($s->leitung ? ': ' . $s->leitung : '') . '                    Protokoll' . ($s->protokoll ? ': ' . $s->protokoll : ''), false, 17, 0);

    $ziel = wp_tempnam('protokoll.docx');
    copy($vorlage, $ziel);
    $zip = new ZipArchive();
    if ($zip->open($ziel) !== true) {
        return '';
    }
    $doc = $zip->getFromName('word/document.xml');
    // Inhalt des Körpers (vor der Abschnittseinstellung) durch das Protokoll ersetzen
    $doc = preg_replace('#(<w:body>).*?(<w:sectPr)#s', '$1' . str_replace(['\\', '$'], ['\\\\', '\$'], $o) . '$2', $doc, 1);
    $zip->addFromString('word/document.xml', $doc);
    $zip->close();
    return $ziel;
}

/* ------------------------------------------------------------------ */
/* Ansichten                                                            */
/* ------------------------------------------------------------------ */

/** Auf der Protokolle-Startseite: Knopf + offene Entwürfe. */
function tsvp_protokoll_box($u)
{
    global $wpdb;
    if (!tsvp_darf_protokoll_schreiben($u)) {
        return;
    }
    $entwuerfe = array_merge(
        $wpdb->get_results('SELECT id, art, datum, geaendert_am, status FROM ' . tsvp_t('sitzungen') . " WHERE status = 'entwurf' ORDER BY COALESCE(datum, '9999-12-31') DESC, id DESC LIMIT 20"),
        $wpdb->get_results('SELECT id, art, datum, geaendert_am, status FROM ' . tsvp_t('sitzungen') . " WHERE status = 'abgeschlossen' ORDER BY datum DESC, id DESC LIMIT 5")
    );
    ?>
    <section class="tsvp-card tsvp-pbau">
        <div class="tsvp-pbau__kopf">
            <div><h3>Protokoll schreiben</h3><p class="tsvp-muted">Sitzung anlegen, Anwesenheit abhaken, Tagesordnung, Beschlüsse und Aufgaben erfassen – am Ende entsteht das PDF im Briefbogen.</p></div>
            <a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'dokumente', 'sitzung' => 'neu']); ?>">+ Neues Protokoll</a>
        </div>
        <?php if ($entwuerfe) : ?>
            <ul class="tsvp-pbau__liste">
                <?php foreach ($entwuerfe as $e) : ?>
                    <li><a href="<?php echo tsvp_link(['bereich' => 'dokumente', 'sitzung' => $e->id]); ?>">
                        <span class="tsvp-tag<?php echo $e->status === 'abgeschlossen' ? ' tsvp-tag--ok' : ''; ?>"><?php echo $e->status === 'abgeschlossen' ? 'Abgeschlossen' : 'Entwurf'; ?></span>
                        <strong><?php echo esc_html((tsvp_sitzung_arten()[$e->art][0] ?? 'Sitzung') . ($e->datum ? ' vom ' . tsvp_datum($e->datum) : '')); ?></strong>
                        <small class="tsvp-muted"><?php echo $e->status === 'abgeschlossen' ? 'Versand & Word' : 'zuletzt bearbeitet ' . esc_html(tsvp_datum_utc($e->geaendert_am, 'd.m.Y, H:i')); ?></small>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php
}

/** Editor. */
function tsvp_view_sitzung($u, $id)
{
    if (!tsvp_darf_protokoll_schreiben($u)) {
        tsvp_empty('Kein Zugriff');
        return;
    }
    $s = $id === 'neu' ? null : tsvp_sitzung_get((int) $id);
    if ($id !== 'neu' && !$s) {
        tsvp_empty('Protokoll nicht gefunden');
        return;
    }
    if (!$s) {
        $art = isset($_GET['art'], tsvp_sitzung_arten()[$_GET['art']]) ? sanitize_key($_GET['art']) : 'vorstand';
        $s = (object) ['id' => 0, 'art' => $art, 'datum' => current_time('Y-m-d'), 'beginn' => '19:00', 'ende' => '', 'ort' => '', 'leitung' => '',
            'protokoll' => $u->name, 'gaeste' => '', 'mitglieder_anzahl' => 0, 'beschlussfaehig' => 1, 'status' => 'entwurf', 'sig_leitung' => '', 'sig_protokoll' => '',
            'teilnehmer' => [], 'tops' => [['titel' => 'Begrüßung und Feststellung der Beschlussfähigkeit', 'notiz' => '', 'b' => [], 'a' => []], ['titel' => 'Genehmigung des letzten Protokolls', 'notiz' => '', 'b' => [], 'a' => []], ['titel' => 'Verschiedenes', 'notiz' => '', 'b' => [], 'a' => []]]];
    }
    $fertig = $s->status === 'abgeschlossen';
    $status = [];
    foreach ($s->teilnehmer as $p) {
        $status[$p['id']] = $p['status'];
    }
    $personen = tsvp_sitzung_personen($s->art);
    $alle_personen = tsvp_sitzung_personen('vereinsrat');
    $hat_vorlage = is_file(tsvp_besch_vorlage_pfad('blanko'));
    ?>
    <a class="tsvp-back" href="<?php echo tsvp_link(['bereich' => 'dokumente']); ?>">← Protokolle</a>
    <div class="tsvp-pagehead"><div><h2><?php echo esc_html($s->id ? tsvp_sitzung_titel($s) : 'Neues Protokoll'); ?></h2>
        <p class="tsvp-muted"><?php echo $fertig ? 'Abgeschlossen – liegt unter „Protokolle“.' : 'Entwurf – wird erst beim Abschließen als PDF abgelegt.'; ?></p></div></div>

    <?php if ($fertig) :
        $al_aufgaben = [];
        foreach ($s->tops as $ti => $t) {
            foreach ($t['a'] as $ai => $a) {
                if (tsvp_pbau_al_empfaenger($a['wer'])) {
                    $al_aufgaben[] = [$ti, $ai, $t, $a];
                }
            }
        } ?>
        <div class="tsvp-card">
            <p>Das Protokoll ist abgeschlossen und liegt unter „Protokolle“.</p>
            <div class="tsvp-actions">
                <?php if (!empty($s->dokument_id)) : ?><a class="tsvp-btn tsvp-btn--primary" href="<?php echo esc_url(add_query_arg(['tsvp_datei' => 'dok', 'id' => (int) $s->dokument_id], tsvp_page_url())); ?>" target="_blank" rel="noopener">PDF öffnen</a><?php endif; ?>
                <form method="post" class="tsvp-form--inline"><?php tsvp_form_fields('sitzung_pdf_neu'); ?><input type="hidden" name="id" value="<?php echo (int) $s->id; ?>">
                    <button class="tsvp-btn" data-confirm="PDF mit der aktuellen Vorlage neu erzeugen? Die abgelegte Datei wird ersetzt.">PDF neu erzeugen</button></form>
                <?php if ($hat_vorlage) : ?>
                <form method="post" class="tsvp-form--inline" target="_blank"><?php tsvp_form_fields('sitzung_word'); ?><input type="hidden" name="id" value="<?php echo (int) $s->id; ?>"><button class="tsvp-btn">Als Word herunterladen</button></form>
                <?php endif; ?>
                <form method="post" class="tsvp-form--inline"><?php tsvp_form_fields('sitzung_versenden'); ?><input type="hidden" name="id" value="<?php echo (int) $s->id; ?>"><input type="hidden" name="was" value="protokoll">
                    <button class="tsvp-btn" data-confirm="Protokoll jetzt als PDF per E-Mail an alle Anwesenden schicken?">Protokoll an Anwesende senden<?php echo !empty($s->protokoll_gesendet) ? ' (erneut)' : ''; ?></button></form>
            </div>
            <?php if (!empty($s->protokoll_gesendet)) : ?><p class="tsvp-small tsvp-muted">Zuletzt an die Anwesenden geschickt am <?php echo esc_html(tsvp_datum_utc($s->protokoll_gesendet, 'd.m.Y, H:i')); ?>.</p><?php endif; ?>
        </div>
        <?php if ($al_aufgaben) : ?>
        <div class="tsvp-card">
            <h3 class="tsvp-sec">Aufgaben an Abteilungsleitungen</h3>
            <p class="tsvp-small tsvp-muted">Wird erst verschickt, wenn du hier auf „Senden“ tippst.</p>
            <ul class="tsvp-pbau__versand">
                <?php foreach ($al_aufgaben as [$ti, $ai, $t, $a]) : ?>
                    <li><div><strong><?php echo esc_html('TOP ' . ($ti + 1) . ' · an ' . tsvp_pbau_wer_name($a['wer'])); ?></strong>
                        <span><?php echo nl2br(esc_html($a['text'])); ?></span>
                        <small class="tsvp-muted"><?php echo $a['bis'] ? 'bis ' . esc_html(tsvp_datum($a['bis'])) . ' · ' : ''; ?><?php echo !empty($a['gemailt']) ? 'verschickt am ' . esc_html(tsvp_datum_utc((string) $a['gemailt'], 'd.m.Y')) : 'noch nicht verschickt'; ?></small></div>
                        <form method="post"><?php tsvp_form_fields('sitzung_versenden'); ?><input type="hidden" name="id" value="<?php echo (int) $s->id; ?>"><input type="hidden" name="was" value="aufgabe"><input type="hidden" name="top" value="<?php echo (int) $ti; ?>"><input type="hidden" name="aufgabe" value="<?php echo (int) $ai; ?>">
                            <button class="tsvp-btn<?php echo empty($a['gemailt']) ? ' tsvp-btn--primary' : ''; ?> tsvp-btn--sm" data-confirm="Aufgabe jetzt per E-Mail an <?php echo esc_attr(tsvp_pbau_wer_name($a['wer'])); ?> schicken?"><?php echo empty($a['gemailt']) ? 'Senden' : 'Erneut senden'; ?></button></form></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        <?php return;
    endif; ?>

    <form method="post" class="tsvp-form tsvp-pbau-form" data-pbau>
        <?php tsvp_form_fields('sitzung_speichern'); ?>
        <input type="hidden" name="id" value="<?php echo (int) $s->id; ?>">

        <div class="tsvp-card">
            <h3 class="tsvp-sec">Sitzung</h3>
            <div class="tsvp-pbau__grid">
                <label>Art<select name="art" data-pbau-art><?php foreach (tsvp_sitzung_arten() as $k => $a) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($s->art, $k); ?>><?php echo esc_html($a[0]); ?></option><?php endforeach; ?></select></label>
                <label>Datum<input type="date" name="datum" value="<?php echo esc_attr($s->datum); ?>" required></label>
                <label>Beginn<input type="time" name="beginn" value="<?php echo esc_attr($s->beginn); ?>"></label>
                <label>Ende<input type="time" name="ende" value="<?php echo esc_attr($s->ende); ?>"></label>
                <label class="is-breit">Ort<input type="text" name="ort" maxlength="190" value="<?php echo esc_attr($s->ort); ?>" placeholder="z. B. Vereinsheim"></label>
                <label class="is-breit">Sitzungsleitung<input type="text" name="leitung" maxlength="190" value="<?php echo esc_attr($s->leitung); ?>" list="tsvp-pbau-namen"></label>
                <label class="is-breit">Protokoll<input type="text" name="protokoll" maxlength="190" value="<?php echo esc_attr($s->protokoll); ?>" list="tsvp-pbau-namen"></label>
            </div>
            <datalist id="tsvp-pbau-namen"><?php foreach ($alle_personen as $p) : ?><option value="<?php echo esc_attr($p['name']); ?>"></option><?php endforeach; ?></datalist>
        </div>

        <div class="tsvp-card">
            <h3 class="tsvp-sec">Anwesenheit <small class="tsvp-muted" data-pbau-zaehler></small></h3>
            <p class="tsvp-small tsvp-muted" data-pbau-arthinweis>Geladen sind <?php echo $s->art === 'vorstand' ? 'die Vorstandsmitglieder' : 'Vorstand und Abteilungsleitungen'; ?> aus dem Portal. Nach einem Wechsel der Art bitte einmal speichern, dann passt die Liste.</p>
            <div class="tsvp-pbau__personen">
                <?php foreach ($personen as $p) : $st = $status[$p['id']] ?? ($s->id ? 'fehlt' : 'anwesend'); ?>
                    <div class="tsvp-pbau__person"><span><strong><?php echo esc_html($p['name']); ?></strong><small><?php echo esc_html($p['funktion']); ?></small></span>
                        <span class="tsvp-pbau__wahl">
                            <?php foreach (['anwesend' => 'anwesend', 'entschuldigt' => 'entschuldigt', 'fehlt' => 'fehlt'] as $k => $l) : ?>
                                <label><input type="radio" name="teil[<?php echo (int) $p['id']; ?>]" value="<?php echo $k; ?>"<?php checked($st, $k); ?> data-pbau-teil> <?php echo $l; ?></label>
                            <?php endforeach; ?>
                        </span></div>
                <?php endforeach; ?>
            </div>
            <div class="tsvp-pbau__grid">
                <label class="is-breit">Gäste <small>eine Person pro Zeile</small><textarea name="gaeste" rows="2"><?php echo esc_textarea($s->gaeste); ?></textarea></label>
                <label data-pbau-jhv<?php echo $s->art === 'jhv' ? '' : ' hidden'; ?>>Anwesende Mitglieder<input type="number" min="0" name="mitglieder_anzahl" value="<?php echo (int) $s->mitglieder_anzahl ?: ''; ?>"></label>
            </div>
            <label class="tsvp-check"><input type="checkbox" name="beschlussfaehig" value="1"<?php checked($s->beschlussfaehig, 1); ?>> Beschlussfähigkeit festgestellt</label>
        </div>

        <div class="tsvp-card">
            <h3 class="tsvp-sec">Tagesordnung</h3>
            <div data-pbau-tops>
                <?php foreach ($s->tops as $i => $t) {
                    tsvp_pbau_top($i, $t, $alle_personen);
                } ?>
            </div>
            <button type="button" class="tsvp-btn tsvp-btn--ghost" data-pbau-top-neu>+ Tagesordnungspunkt</button>
            <template data-pbau-vorlage-top><?php tsvp_pbau_top('__T__', ['titel' => '', 'notiz' => '', 'b' => [], 'a' => []], $alle_personen); ?></template>
            <template data-pbau-vorlage-b><?php tsvp_pbau_beschluss('__T__', '__B__', []); ?></template>
            <template data-pbau-vorlage-a><?php tsvp_pbau_aufgabe('__T__', '__A__', [], $alle_personen); ?></template>
        </div>

        <div class="tsvp-card">
            <h3 class="tsvp-sec">Unterschriften</h3>
            <p class="tsvp-small tsvp-muted">Optional – erscheinen im PDF über den Linien „Sitzungsleitung“ und „Protokoll“.</p>
            <div class="tsvp-pbau__sigs">
                <?php foreach (['sig_leitung' => 'Sitzungsleitung', 'sig_protokoll' => 'Protokoll'] as $k => $l) : ?>
                    <div>
                        <?php if (!empty($s->$k)) : ?>
                            <?php tsvp_sig_anzeige($s->$k, $l . ' – unterschrieben'); ?>
                            <label class="tsvp-check"><input type="checkbox" name="<?php echo $k; ?>_weg" value="1"> Unterschrift entfernen</label>
                            <details><summary class="tsvp-small">Neu unterschreiben</summary><?php tsvp_sig_feld($l, $k); ?></details>
                        <?php else : ?>
                            <?php tsvp_sig_feld($l, $k); ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="tsvp-card tsvp-pbau__abschluss">
            <h3 class="tsvp-sec">Abschließen</h3>
            <p class="tsvp-small tsvp-muted">Beim Abschließen werden keine E-Mails verschickt und keine ToDos angelegt – das Protokoll schickst du danach selbst, wann du willst. Es lässt sich nach dem Abschließen nicht mehr ändern.</p>
            <div class="tsvp-pbau__knoepfe">
                <button class="tsvp-btn" name="was" value="speichern">Entwurf speichern</button>
                <button class="tsvp-btn" name="was" value="vorschau" formtarget="_blank">Vorschau (PDF)</button>
                <?php if ($hat_vorlage) : ?><button class="tsvp-btn" name="was" value="word" formtarget="_blank">Word-Datei</button><?php endif; ?>
                <button class="tsvp-btn tsvp-btn--primary" name="was" value="abschliessen" data-pbau-abschliessen>Abschließen</button>
            </div>
        </div>
    </form>
    <?php if ($s->id) : ?>
        <form method="post" class="tsvp-pbau__loeschen"><?php tsvp_form_fields('sitzung_loeschen'); ?><input type="hidden" name="id" value="<?php echo (int) $s->id; ?>">
            <button class="tsvp-linkbtn" data-confirm="Diesen Entwurf wirklich löschen?">Entwurf löschen</button></form>
    <?php endif;
}

function tsvp_pbau_top($i, $t, $personen)
{
    $n = "top[$i]"; ?>
    <div class="tsvp-pbau__top" data-pbau-top data-key="<?php echo esc_attr($i); ?>">
        <div class="tsvp-pbau__tkopf"><span class="tsvp-pbau__nr" data-pbau-nr>TOP</span>
            <input type="text" name="<?php echo $n; ?>[titel]" value="<?php echo esc_attr($t['titel']); ?>" placeholder="Titel des Tagesordnungspunkts" maxlength="190">
            <button type="button" class="tsvp-pbau__weg" data-pbau-weg title="Punkt entfernen" aria-label="Punkt entfernen">×</button></div>
        <textarea name="<?php echo $n; ?>[notiz]" rows="3" placeholder="Notizen / Diskussion – Zeilen mit „- “ werden zu Aufzählungspunkten"><?php echo esc_textarea($t['notiz']); ?></textarea>
        <div data-pbau-bs><?php foreach ($t['b'] as $j => $b) { tsvp_pbau_beschluss($i, $j, $b); } ?></div>
        <div data-pbau-as><?php foreach ($t['a'] as $k => $a) { tsvp_pbau_aufgabe($i, $k, $a, $personen); } ?></div>
        <div class="tsvp-pbau__plus"><button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-pbau-b-neu>+ Beschluss</button>
            <button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-pbau-a-neu>+ Aufgabe</button></div>
    </div>
    <?php
}

function tsvp_pbau_beschluss($i, $j, $b)
{
    $n = "top[$i][b][$j]";
    $b += ['text' => '', 'einstimmig' => 1, 'ja' => '', 'nein' => '', 'enth' => '']; ?>
    <div class="tsvp-pbau__beschluss" data-pbau-zeile>
        <div class="tsvp-pbau__zkopf"><strong>Beschluss</strong><button type="button" class="tsvp-pbau__weg" data-pbau-weg aria-label="Beschluss entfernen">×</button></div>
        <textarea name="<?php echo $n; ?>[text]" rows="2" placeholder="Der Vorstand beschließt …"><?php echo esc_textarea($b['text']); ?></textarea>
        <div class="tsvp-pbau__stimmen">
            <label class="tsvp-check"><input type="checkbox" name="<?php echo $n; ?>[einstimmig]" value="1"<?php checked($b['einstimmig'], 1); ?> data-pbau-einstimmig> einstimmig</label>
            <span data-pbau-zahlen<?php echo $b['einstimmig'] ? ' hidden' : ''; ?>>
                <label>Ja<input type="number" min="0" name="<?php echo $n; ?>[ja]" value="<?php echo esc_attr($b['ja']); ?>"></label>
                <label>Nein<input type="number" min="0" name="<?php echo $n; ?>[nein]" value="<?php echo esc_attr($b['nein']); ?>"></label>
                <label>Enth.<input type="number" min="0" name="<?php echo $n; ?>[enth]" value="<?php echo esc_attr($b['enth']); ?>"></label>
            </span>
        </div>
    </div>
    <?php
}

function tsvp_pbau_aufgabe($i, $k, $a, $personen)
{
    $n = "top[$i][a][$k]";
    $a += ['text' => '', 'wer' => 0, 'bis' => '', 'todo' => 0, 'gemailt' => 0]; ?>
    <div class="tsvp-pbau__aufgabe" data-pbau-zeile>
        <div class="tsvp-pbau__zkopf"><strong>Aufgabe</strong><button type="button" class="tsvp-pbau__weg" data-pbau-weg aria-label="Aufgabe entfernen">×</button></div>
        <textarea name="<?php echo $n; ?>[text]" rows="3" placeholder="Was ist zu tun – und von wem?" maxlength="2000"><?php echo esc_textarea($a['text']); ?></textarea>
        <div class="tsvp-pbau__agrid">
            <label>Bis<input type="date" name="<?php echo $n; ?>[bis]" value="<?php echo esc_attr($a['bis']); ?>"></label>
        </div>
        <input type="hidden" name="<?php echo $n; ?>[todo]" value="<?php echo (int) $a['todo']; ?>">
        <input type="hidden" name="<?php echo $n; ?>[gemailt]" value="<?php echo (int) ($a['gemailt'] ?? 0); ?>">
    </div>
    <?php
}

/** Word-Datei eines abgeschlossenen Protokolls. */
function tsvp_action_sitzung_word($u)
{
    $s = tsvp_sitzung_get(absint(tsvp_post('id')));
    if (!tsvp_darf_protokoll_schreiben($u) || !$s) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $pfad = tsvp_protokoll_docx($s);
    if (!$pfad) {
        tsvp_redirect(['bereich' => 'dokumente', 'sitzung' => $s->id, 'tsvp_msg' => 'sitzung_keine_vorlage']);
    }
    tsvp_besch_senden($pfad, tsvp_protokoll_dateiname($s) . '.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', true);
}

/** Blanko-Geschäftspapier hochladen (für die Word-Ausgabe und die Fußzeile). */
function tsvp_action_blanko_vorlage($u)
{
    if (!tsvp_darf_protokoll_schreiben($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $f = $_FILES['vorlage'] ?? null;
    if (empty($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'docx') {
        tsvp_redirect(['bereich' => 'dokumente', 'tsvp_msg' => 'besch_import_datei']);
    }
    move_uploaded_file($f['tmp_name'], tsvp_besch_vorlage_pfad('blanko'));
    delete_option('tsvp_besch_fusszeile');
    tsvp_redirect(['bereich' => 'dokumente', 'tsvp_msg' => 'sitzung_vorlage_ok']);
}

function tsvp_blanko_upload_box($u)
{
    if (!tsvp_darf_protokoll_schreiben($u)) {
        return;
    }
    $da = is_file(tsvp_besch_vorlage_pfad('blanko')); ?>
    <details class="tsvp-card tsvp-upload">
        <summary>Geschäftspapier (Word-Vorlage) <?php echo $da ? '<span class="tsvp-besch__ok">✓ hinterlegt</span>' : ''; ?></summary>
        <form method="post" enctype="multipart/form-data" class="tsvp-form">
            <?php tsvp_form_fields('blanko_vorlage'); ?>
            <p class="tsvp-small tsvp-muted">Leeres Geschäftspapier als .docx – daraus entsteht die Word-Fassung der Protokolle; die Fußzeile wird auch für die PDFs genutzt. Wird geschützt auf dem Server gespeichert.</p>
            <input type="file" name="vorlage" accept=".docx" required data-auto-submit>
        </form>
    </details>
    <?php
}

/** Anzeige „wer“ einer Aufgabe. */
function tsvp_pbau_wer_name($wer)
{
    if ($wer === 'al') {
        return 'alle Abteilungsleitungen';
    }
    return $wer ? ((($bb = tsvp_get_benutzer($wer)) ? $bb->name : '')) : '';
}

/** Empfänger (Abteilungsleitungen) einer Aufgabe; leer bei Vorstand/niemand. */
function tsvp_pbau_al_empfaenger($wer)
{
    global $wpdb;
    if ($wer === 'al') {
        return $wpdb->get_results('SELECT id, name, email FROM ' . tsvp_t('benutzer') . " WHERE aktiv = 1 AND funktionskonto = 0 AND rolle IN ('" . implode("','", array_map('esc_sql', tsvp_al_rollen())) . "')");
    }
    $b = $wer ? tsvp_get_benutzer($wer) : null;
    return $b && $b->rolle !== 'vorstand' ? [$b] : [];
}

/** Protokoll-PDF an alle Anwesenden; Anzahl verschickter Mails. */
function tsvp_pbau_protokoll_mailen($s, $pdf)
{
    global $wpdb;
    $art_l = tsvp_sitzung_arten()[$s->art][0];
    $pfad = trailingslashit(get_temp_dir()) . tsvp_protokoll_dateiname($s) . '.pdf';
    file_put_contents($pfad, $pdf);
    $n = 0;
    foreach ($s->teilnehmer as $p) {
        $b = $p['status'] === 'anwesend' ? tsvp_get_benutzer($p['id']) : null;
        if ($b && is_email($b->email) && tsvp_mail($b->email, tsvp_sitzung_titel($s), [
            'titel' => tsvp_sitzung_titel($s), 'name' => strtok($b->name, ' '),
            'text' => ['anbei das Protokoll der ' . $art_l . ' vom ' . tsvp_datum($s->datum) . ' als PDF. Es liegt außerdem im Vereinsportal unter „Protokolle“.'],
            'anhaenge' => [$pfad],
        ])) {
            $n++;
        }
    }
    @unlink($pfad);
    $wpdb->update(tsvp_t('sitzungen'), ['protokoll_gesendet' => current_time('mysql', true)], ['id' => $s->id]);
    return $n;
}

/** Abgeschlossenes Protokoll: Protokoll oder einzelne Aufgabe jetzt verschicken. */
/** Abgelegtes Protokoll-PDF mit der aktuellen Vorlage neu erzeugen (gleicher Eintrag unter „Protokolle“). */
function tsvp_action_sitzung_pdf_neu($u)
{
    global $wpdb;
    $s = tsvp_sitzung_get(absint(tsvp_post('id')));
    if (!tsvp_darf_protokoll_schreiben($u) || !$s || $s->status !== 'abgeschlossen') {
        tsvp_redirect(['bereich' => 'dokumente', 'tsvp_msg' => 'keine_rechte']);
    }
    $pdf = tsvp_protokoll_pdf($s);
    $dok = $s->dokument_id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('dokumente') . ' WHERE id = %d', (int) $s->dokument_id)) : null;
    if ($dok && $dok->datei && strpos($dok->datei, '/') === false) {
        file_put_contents(trailingslashit(tsvp_private_dir()) . $dok->datei, $pdf);
        $wpdb->update(tsvp_t('dokumente'), ['groesse' => strlen($pdf), 'dateiname' => sanitize_file_name(tsvp_protokoll_dateiname($s) . '.pdf')], ['id' => (int) $dok->id]);
    } else {
        $kat = tsvp_sitzung_arten()[$s->art][1];
        $sicht = $s->art === 'vorstand' ? 'vorstand' : 'leitung';
        $id = tsvp_protokoll_ablegen($u, $pdf, tsvp_sitzung_titel($s), $kat, $sicht, $s->datum, tsvp_protokoll_dateiname($s), 'Im Portal erstellt');
        $wpdb->update(tsvp_t('sitzungen'), ['dokument_id' => $id], ['id' => $s->id]);
    }
    tsvp_redirect(['bereich' => 'dokumente', 'sitzung' => $s->id, 'tsvp_msg' => 'sitzung_pdf_neu']);
}

function tsvp_action_sitzung_versenden($u)
{
    global $wpdb;
    $s = tsvp_sitzung_get(absint(tsvp_post('id')));
    if (!tsvp_darf_protokoll_schreiben($u) || !$s || $s->status !== 'abgeschlossen') {
        tsvp_redirect(['bereich' => 'dokumente', 'tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = ['bereich' => 'dokumente', 'sitzung' => $s->id];
    if (tsvp_post('was') === 'protokoll') {
        $n = tsvp_pbau_protokoll_mailen($s, tsvp_protokoll_pdf($s));
        tsvp_redirect($zurueck + ['tsvp_msg' => 'sitzung_versendet', 'n' => $n]);
    }
    $ti = absint(tsvp_post('top'));
    $ai = absint(tsvp_post('aufgabe'));
    $t = $s->tops[$ti] ?? null;
    $a = $t['a'][$ai] ?? null;
    $empf = $a ? tsvp_pbau_al_empfaenger($a['wer']) : [];
    if (!$empf) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $art_l = tsvp_sitzung_arten()[$s->art][0];
    $n = 0;
    foreach ($empf as $e) {
        if (is_email($e->email) && tsvp_mail($e->email, 'Aufgabe aus der ' . $art_l . ' vom ' . tsvp_datum($s->datum), [
            'titel' => 'Aufgabe aus der ' . $art_l, 'name' => strtok($e->name, ' '),
            'text' => ['der Vorstand bittet dich um Folgendes:', $a['text']],
            'fakten' => array_filter(['Bis' => $a['bis'] ? tsvp_datum($a['bis']) : '', 'Bezug' => 'TOP ' . ($ti + 1) . ': ' . $t['titel'], 'Rückfragen an' => $u->name]),
        ])) {
            $n++;
        }
    }
    $s->tops[$ti]['a'][$ai]['gemailt'] = current_time('mysql', true);
    $wpdb->update(tsvp_t('sitzungen'), ['tops' => wp_json_encode($s->tops)], ['id' => $s->id]);
    tsvp_redirect($zurueck + ['tsvp_msg' => 'sitzung_versendet', 'n' => $n]);
}

