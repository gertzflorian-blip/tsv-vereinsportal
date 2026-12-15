<?php
/**
 * Bescheinigungen (nur Vorstand): Mitgliedsbescheinigung und Anforderung eines erweiterten Führungszeugnisses.
 *
 * - Mitgliederdaten kommen aus dem Excel-Export „Aktuelle Mitglieder“ von WISO MeinVerein (im Portal hochgeladen).
 *   Gespeichert wird nur, was die Bescheinigungen brauchen (inkl. E-Mail für den Versand) – keine Bankdaten.
 * - Die Word-Vorlagen enthalten Unterschrift und Bankverbindung und werden deshalb NICHT im Plugin ausgeliefert,
 *   sondern im Portal hochgeladen (geschützter Ordner). Platzhalter darin: {{NAME}}, {{VORNAME}}, {{NACHNAME}},
 *   {{GEBURTSDATUM}}, {{STRASSE}}, {{PLZ}}, {{ORT}}, {{ANSCHRIFT}}, {{ANREDE}}, {{ABTEILUNG}}, {{MITGLIED_NR}},
 *   {{DATUM}}, {{BEITRAGSSATZ}}.
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_darf_bescheinigungen($u)
{
    return tsvp_is_vorstand($u) && !tsvp_in_ansicht($u);
}

function tsvp_besch_arten()
{
    return [
        'mitglied' => ['Mitgliedsbescheinigung', 'Bescheinigung_Mitgliedschaft'],
        'fz'       => ['Bestätigung über die ehrenamtliche Tätigkeit', 'Bestaetigung_ehrenamtliche_Taetigkeit'],
    ];
}

function tsvp_besch_vorlage_pfad($art)
{
    return trailingslashit(tsvp_private_dir()) . 'vorlage-' . sanitize_key($art) . '.docx';
}

/* ------------------------------------------------------------------ */
/* Mitglieder-Export (xlsx) einlesen – ohne Zusatzbibliothek           */
/* ------------------------------------------------------------------ */

/** Erste Tabelle einer .xlsx als Liste von Zeilen (Zellen als Text). */
function tsvp_xlsx_zeilen($datei)
{
    if (!class_exists('ZipArchive')) {
        return null;
    }
    $zip = new ZipArchive();
    if ($zip->open($datei) !== true) {
        return null;
    }
    $strings = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        $x = @simplexml_load_string($ss);
        if ($x) {
            foreach ($x->si as $si) {
                if (isset($si->t)) {
                    $strings[] = (string) $si->t;
                } else {
                    $t = '';
                    foreach ($si->r as $r) {
                        $t .= (string) $r->t;
                    }
                    $strings[] = $t;
                }
            }
        }
    }
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    $x = $sheet !== false ? @simplexml_load_string($sheet) : false;
    if (!$x) {
        return null;
    }
    $zeilen = [];
    foreach ($x->sheetData->row as $row) {
        $z = [];
        foreach ($row->c as $c) {
            $ref = (string) $c['r'];
            $col = 0;
            for ($i = 0; $i < strlen($ref) && ctype_alpha($ref[$i]); $i++) {
                $col = $col * 26 + (ord(strtoupper($ref[$i])) - 64);
            }
            $typ = (string) $c['t'];
            $v   = isset($c->v) ? (string) $c->v : '';
            if ($typ === 's') {
                $v = $strings[(int) $v] ?? '';
            } elseif ($typ === 'inlineStr') {
                $v = (string) ($c->is->t ?? '');
            }
            $z[$col - 1] = $v;
        }
        if ($z) {
            $max = max(array_keys($z));
            $zeilen[] = array_replace(array_fill(0, $max + 1, ''), $z);
        }
    }
    return $zeilen;
}

/** Datum aus Excel (ISO-Text, Excel-Zahl oder TT.MM.JJJJ) → Y-m-d oder null */
function tsvp_besch_datum($v)
{
    $v = trim((string) $v);
    if ($v === '') {
        return null;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
        return "$m[1]-$m[2]-$m[3]";
    }
    if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $v, $m)) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    if (is_numeric($v) && (float) $v > 1000) {
        return gmdate('Y-m-d', (int) round(((float) $v - 25569) * 86400));
    }
    return null;
}

function tsvp_action_mitglieder_import($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'bescheinigungen'];
    if (!tsvp_darf_bescheinigungen($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $f = $_FILES['export'] ?? null;
    if (empty($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 20 * MB_IN_BYTES
        || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_import_datei']);
    }
    $zeilen = tsvp_xlsx_zeilen($f['tmp_name']);
    if (!$zeilen || count($zeilen) < 2) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_import_leer']);
    }
    // Spalten über die Überschriften finden (Reihenfolge egal)
    $kopf = array_map(function ($h) { return mb_strtolower(trim((string) $h)); }, array_shift($zeilen));
    $sp = function ($namen) use ($kopf) {
        foreach ((array) $namen as $n) {
            $i = array_search($n, $kopf, true);
            if ($i !== false) {
                return $i;
            }
        }
        return null;
    };
    $c = [
        'nr' => $sp(['nr.', 'mitgliedsnr.', 'mitgliedsnummer']), 'nachname' => $sp('nachname'), 'vorname' => $sp('vorname'),
        'geb' => $sp(['geburtstag', 'geburtsdatum']), 'strasse' => $sp(['straße', 'strasse', 'strasse & hausnr.']),
        'plz' => $sp('plz'), 'ort' => $sp('ort'), 'ebene' => $sp('ebene 1'), 'bis' => $sp('mitglied bis'),
        'email' => $sp(['e-mail', 'email']), // „Erstellt am“ ist in MeinVerein nur das Anlagedatum des Datensatzes, nicht der Eintritt
        'erstellt' => $sp(['eintritt', 'eintrittsdatum', 'eintritt am', 'mitglied seit', 'mitglied ab']),
    ];
    if ($c['nachname'] === null || $c['vorname'] === null) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_import_spalten']);
    }
    $t = tsvp_t('mitglieder');
    $wpdb->query("TRUNCATE TABLE $t");
    $n = 0;
    foreach ($zeilen as $z) {
        $g = function ($k) use ($z, $c) { return $c[$k] === null ? '' : trim((string) ($z[$c[$k]] ?? '')); };
        if ($g('nachname') === '' && $g('vorname') === '') {
            continue;
        }
        $wpdb->insert($t, [
            'nr'          => (int) $g('nr'),
            'nachname'    => $g('nachname'),
            'vorname'     => $g('vorname'),
            'geburtstag'  => tsvp_besch_datum($g('geb')),
            'strasse'     => $g('strasse'),
            'plz'         => $g('plz'),
            'ort'         => $g('ort'),
            'abteilung'   => $g('ebene'),
            'email'       => is_email($g('email')) ? $g('email') : '',
            'eintritt'    => tsvp_besch_datum($g('erstellt')),
            'mitglied_bis'=> tsvp_besch_datum($g('bis')),
        ]);
        $n++;
    }
    update_option('tsvp_mitglieder_stand', ['am' => current_time('mysql'), 'anzahl' => $n, 'von' => $u->name], false);
    if (function_exists('tsvp_mst_speichern')) {
        tsvp_mst_speichern(tsvp_mst_berechnen($zeilen, $c)); // nur Zahlen, für die Startseite
    }
    tsvp_mitglieder_todo_erledigen($u);
    tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_import_ok', 'n' => $n]);
}

function tsvp_action_besch_vorlage($u)
{
    $art = sanitize_key(tsvp_post('art'));
    $zurueck = ['bereich' => 'bescheinigungen'];
    if (!tsvp_darf_bescheinigungen($u) || !isset(tsvp_besch_arten()[$art])) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $f = $_FILES['vorlage'] ?? null;
    if (empty($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 20 * MB_IN_BYTES
        || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'docx') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_vorlage_datei']);
    }
    $zip = new ZipArchive();
    if ($zip->open($f['tmp_name']) !== true || $zip->getFromName('word/document.xml') === false) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_vorlage_datei']);
    }
    $zip->close();
    move_uploaded_file($f['tmp_name'], tsvp_besch_vorlage_pfad($art));
    delete_option('tsvp_besch_fusszeile');   // Fußzeile/Unterschrift beim nächsten PDF neu aus der Vorlage lesen
    @unlink(trailingslashit(tsvp_private_dir()) . 'unterschrift.png');
    tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_vorlage_ok']);
}

/* ------------------------------------------------------------------ */
/* Dokument erzeugen                                                   */
/* ------------------------------------------------------------------ */

function tsvp_besch_mitglied($nr)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('mitglieder') . ' WHERE id = %d', (int) $nr));
}

/** Platzhalter in den XML-Teilen einer Kopie der Vorlage ersetzen; liefert Pfad der Temp-Datei. */
function tsvp_besch_fuellen($vorlage, $werte)
{
    $tmp = wp_tempnam('bescheinigung.docx');
    copy($vorlage, $tmp);
    $zip = new ZipArchive();
    $zip->open($tmp);
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (!preg_match('#^word/(document|header\d*|footer\d*)\.xml$#', $name)) {
            continue;
        }
        $xml = $zip->getFromName($name);
        if (strpos($xml, '{{') === false) {
            continue;
        }
        // Platzhalter, die Word auf mehrere Textstücke verteilt hat, wieder zusammenführen
        $xml = preg_replace_callback('/\{\{(?:[^{}]|<[^>]*>)*?\}\}/', function ($m) {
            return strip_tags($m[0]);
        }, $xml);
        foreach ($werte as $k => $v) {
            $xml = str_replace('{{' . $k . '}}', htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8'), $xml);
        }
        $zip->addFromString($name, $xml);
    }
    $zip->close();
    return $tmp;
}

/** Werte für eine Person (für PDF und Word-Vorlage). */
function tsvp_besch_werte($p, $art)
{
    $geb = $p->geburtstag ? wp_date('d.m.Y', strtotime($p->geburtstag . ' 12:00:00')) : '';
    $w = [
        'NAME'         => trim($p->vorname . ' ' . $p->nachname),
        'VORNAME'      => $p->vorname,
        'NACHNAME'     => $p->nachname,
        'GEBURTSDATUM' => $geb,
        'STRASSE'      => $p->strasse,
        'PLZ'          => $p->plz,
        'ORT'          => $p->ort,
        'ANSCHRIFT'    => trim($p->strasse . ', ' . trim($p->plz . ' ' . $p->ort), ', '),
        'ABTEILUNG'    => $p->abteilung,
        'MITGLIED_NR'  => $p->nr ? (string) $p->nr : '',
        'DATUM'        => wp_date('d.m.Y', time()),
        'ANREDE'       => in_array(tsvp_post('anrede'), ['Frau', 'Herrn'], true) ? tsvp_post('anrede') : '',
        'BEITRAGSSATZ' => '',
    ];
    // Abteilung im Text: abweichende Eingabe > Abteilung aus MeinVerein; leer = ohne
    $abt = '';
    if (tsvp_post('abteilung_nennen')) {
        $abt = trim(sanitize_text_field((string) tsvp_post('abteilung_text'))) ?: trim((string) $p->abteilung);
    }
    $w['ABTEILUNG_SATZ'] = 'in unserem Sportverein' . ($abt !== '' ? ' in der Abteilung ' . $abt : '') . '.';
    if ($art === 'mitglied' && !tsvp_post('ohne_beitrag')) {
        $jahr   = absint(tsvp_post('jahr')) ?: (int) wp_date('Y', time());
        $betrag = trim((string) tsvp_post('betrag'));
        $betrag = $betrag !== '' ? (float) str_replace(',', '.', $betrag)
            : ($p->geburtstag && function_exists('tsvp_aufnahme_grundbeitrag') ? (float) tsvp_aufnahme_grundbeitrag($p->geburtstag, $jahr) : 0);
        $wann   = trim(sanitize_text_field((string) tsvp_post('eingezogen'))) ?: 'Februar ' . $jahr;
        if ($betrag > 0) {
            $w['BEITRAGSSATZ'] = 'Der Beitrag für das Jahr ' . $jahr . ' in Höhe von ' . number_format($betrag, 2, ',', '.')
                . "\u{202F}€ wurde bereits im " . $wann . ' eingezogen.';
        }
    }
    // Für „erneut herunterladen/senden“: Texte und Ausstellungsdatum so merken, wie sie ausgestellt wurden
    $w['_opt'] = wp_json_encode(array_intersect_key($w, array_flip(['DATUM', 'ANREDE', 'ABTEILUNG_SATZ', 'BEITRAGSSATZ'])));
    return $w;
}

/** Werte einer bereits ausgestellten Bescheinigung neu aufbauen (Anschrift aktuell, Texte und Datum wie damals). */
function tsvp_besch_werte_aus_verlauf($v)
{
    global $wpdb;
    if (!empty($v->benutzer_id)) {
        $b = tsvp_get_benutzer($v->benutzer_id);
        if (!$b || !isset(tsvp_besch_arten()[$v->art])) {
            return null;
        }
        $w = tsvp_fz_werte($b);
        $alt = json_decode((string) ($v->optionen ?? ''), true);
        if (is_array($alt)) {
            $w = array_merge($w, array_intersect_key($alt, array_flip(['DATUM', 'ANREDE', 'ABTEILUNG_SATZ', 'BEITRAGSSATZ'])));
        }
        $w['_opt'] = wp_json_encode(array_intersect_key($w, array_flip(['DATUM', 'ANREDE', 'ABTEILUNG_SATZ', 'BEITRAGSSATZ'])));
        return $w;
    }
    $p = $v->mitglied_nr ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('mitglieder') . ' WHERE nr = %d LIMIT 1', (int) $v->mitglied_nr)) : null;
    if (!$p || !isset(tsvp_besch_arten()[$v->art])) {
        return null;
    }
    $_POST['abteilung_nennen'] = 1; // ältere Einträge ohne gespeicherte Texte: wie beim Erstellen mit Abteilung
    $w = tsvp_besch_werte($p, $v->art);
    $alt = json_decode((string) ($v->optionen ?? ''), true);
    if (is_array($alt)) {
        $w = array_merge($w, array_intersect_key($alt, array_flip(['DATUM', 'ANREDE', 'ABTEILUNG_SATZ', 'BEITRAGSSATZ'])));
    } else {
        $w['DATUM'] = tsvp_datum_utc($v->created_at, 'd.m.Y');
    }
    $w['_opt'] = wp_json_encode(array_intersect_key($w, array_flip(['DATUM', 'ANREDE', 'ABTEILUNG_SATZ', 'BEITRAGSSATZ'])));
    return $w + ['_nr' => (int) $p->nr, '_email' => (string) ($p->email ?? '')];
}

/** Eintrag aus „Zuletzt erstellt“ löschen. */
function tsvp_action_besch_loeschen($u)
{
    global $wpdb;
    if (!tsvp_darf_bescheinigungen($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $ids = array_filter(array_map('absint', array_merge((array) ($_POST['ids'] ?? []), [tsvp_post('id')])));
    foreach (array_unique($ids) as $id) {
        $wpdb->delete(tsvp_t('bescheinigungen'), ['id' => $id]);
    }
    tsvp_redirect(['bereich' => 'bescheinigungen', 'tsvp_msg' => 'besch_geloescht', 'verlauf' => 1]);
}

/** Eintrag aus „Zuletzt erstellt“ erneut herunterladen oder per E-Mail senden. */
function tsvp_action_besch_erneut($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'bescheinigungen'];
    if (!tsvp_darf_bescheinigungen($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $v = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('bescheinigungen') . ' WHERE id = %d', absint(tsvp_post('id'))));
    $w = $v ? tsvp_besch_werte_aus_verlauf($v) : null;
    if (!$w) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_nicht_mehr']);
    }
    if (tsvp_post('format') === 'mail') {
        tsvp_besch_mailen($u, [[$v->art => $w]]);
    }
    $pfad = wp_tempnam('bescheinigung.pdf');
    file_put_contents($pfad, tsvp_besch_pdf($v->art, [$w]));
    tsvp_besch_senden($pfad, tsvp_besch_arten()[$v->art][1] . '_' . tsvp_besch_dateiname($w) . '.pdf', 'application/pdf', true);
}

function tsvp_besch_dateiname($w)
{
    return preg_replace('/[^A-Za-z0-9_-]/', '', remove_accents(str_replace(' ', '_', $w['NAME'])));
}

function tsvp_besch_senden($inhalt_oder_pfad, $datei, $typ, $ist_pfad = false, $inline = false)
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    nocache_headers();
    header('Content-Type: ' . $typ);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $datei . '"');
    header('Content-Length: ' . ($ist_pfad ? filesize($inhalt_oder_pfad) : strlen($inhalt_oder_pfad)));
    header('X-Content-Type-Options: nosniff');
    if ($ist_pfad) {
        readfile($inhalt_oder_pfad);
        @unlink($inhalt_oder_pfad);
    } else {
        echo $inhalt_oder_pfad;
    }
    exit;
}

function tsvp_action_besch_erstellen($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'bescheinigungen'];
    if (!tsvp_darf_bescheinigungen($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    // Eine oder mehrere Bescheinigungsarten je Person
    $auswahl = array_values(array_intersect(array_keys(tsvp_besch_arten()), array_map('sanitize_key', (array) ($_POST['art'] ?? []))));
    $format  = tsvp_post('format') === 'mail' ? 'mail' : (tsvp_post('format') === 'vorschau' ? 'vorschau' : (tsvp_post('als_word') ? 'word' : 'pdf'));
    if (!$auswahl) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_keine_art']);
    }
    if ($format === 'word') {
        foreach ($auswahl as $art) {
            if (!is_file(tsvp_besch_vorlage_pfad($art))) {
                tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_keine_vorlage']);
            }
        }
    }
    // Ausgewählte Mitglieder: Liste (ids[]) + ggf. noch im Suchfeld stehende Auswahl „… · #id“
    $ids = array_map('absint', (array) ($_POST['ids'] ?? []));
    if (preg_match('/#(\d+)\s*$/', (string) tsvp_post('mitglied'), $m)) {
        $ids[] = (int) $m[1];
    }
    $ids = array_slice(array_values(array_unique(array_filter($ids))), 0, 100);
    // Von Hand eingetragene Adressen (nur für Mitglieder ohne E-Mail); bleiben bis zum nächsten Import gespeichert
    $hand = [];
    foreach ((array) ($_POST['mail'] ?? []) as $id => $adr) {
        $adr = sanitize_email(wp_unslash((string) $adr));
        if (is_email($adr)) {
            $hand[(int) $id] = $adr;
        }
    }
    // Je Person: alle gewählten Bescheinigungen
    $personen = [];
    foreach ($ids as $id) {
        if (!($p = tsvp_besch_mitglied($id))) {
            continue;
        }
        if (!is_email($p->email ?? '') && isset($hand[$id])) {
            $p->email = $hand[$id];
            $wpdb->update(tsvp_t('mitglieder'), ['email' => $hand[$id]], ['id' => (int) $id]);
        }
        $docs = [];
        foreach ($auswahl as $art) {
            $docs[$art] = tsvp_besch_werte($p, $art) + ['_nr' => (int) $p->nr, '_email' => (string) ($p->email ?? '')];
        }
        $personen[] = $docs;
    }
    if (!$personen) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_kein_mitglied']);
    }
    if ($format === 'mail') {
        tsvp_besch_mailen($u, $personen);
    }
    if ($format === 'vorschau') {
        // Vorschau: alle gewählten Bescheinigungen aller Personen in einem PDF, ohne Verlauf
        $pdf = tsvp_besch_vorschau_pdf($personen);
        tsvp_besch_senden($pdf, 'Vorschau.pdf', 'application/pdf', false, true);
    }
    $dateien = [];
    foreach ($personen as $docs) {
        foreach ($docs as $art => $w) {
            $wpdb->insert(tsvp_t('bescheinigungen'), [
                'art' => $art, 'mitglied_nr' => $w['_nr'], 'name' => $w['NAME'], 'optionen' => $w['_opt'],
                'erstellt_von' => (int) $u->id, 'created_at' => current_time('mysql', true),
            ]);
            // Jede Bescheinigung ist eine eigene Datei: eine direkt, mehrere als ZIP
            $basis = tsvp_besch_arten()[$art][1] . '_' . tsvp_besch_dateiname($w);
            $endung = $format === 'pdf' ? '.pdf' : '.docx';
            $name = $basis . $endung;
            for ($i = 2; isset($dateien[$name]); $i++) {
                $name = $basis . '_' . $i . $endung;
            }
            if ($format === 'pdf') {
                $pfad = wp_tempnam($name);
                file_put_contents($pfad, tsvp_besch_pdf($art, [$w]));
                $dateien[$name] = $pfad;
            } else {
                $dateien[$name] = tsvp_besch_fuellen(tsvp_besch_vorlage_pfad($art), $w);
            }
        }
    }
    $typ = $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    if (count($dateien) === 1) {
        tsvp_besch_senden(reset($dateien), key($dateien), $typ, true);
    }
    $zipdatei = wp_tempnam('bescheinigungen.zip');
    $zip = new ZipArchive();
    $zip->open($zipdatei, ZipArchive::OVERWRITE);
    foreach ($dateien as $n => $pfad) {
        $zip->addFile($pfad, $n);
    }
    $zip->close();
    foreach ($dateien as $pfad) {
        @unlink($pfad);
    }
    $zipname = count($personen) === 1
        ? 'Bescheinigungen_' . tsvp_besch_dateiname(reset($personen[0])) . '.zip'
        : 'Bescheinigungen_' . count($personen) . '_Personen_' . wp_date('Y-m-d', time()) . '.zip';
    tsvp_besch_senden($zipdatei, $zipname, 'application/zip', true);
}

/** Eine E-Mail an eine Person mit ihren Bescheinigungen ($docs = [art => werte]); true bei Erfolg. */
function tsvp_besch_mail_einzel($docs)
{
    $erste = reset($docs);
    $an = $erste['_email'];
    $pfade = [];
    foreach ($docs as $art => $w) {
        $pfad = trailingslashit(get_temp_dir()) . tsvp_besch_arten()[$art][1] . '_' . tsvp_besch_dateiname($w) . '.pdf';
        file_put_contents($pfad, tsvp_besch_pdf($art, [$w]));
        $pfade[] = $pfad;
    }
    $beide = count($docs) > 1;
    if ($beide) {
        $betreff = 'Deine Bescheinigungen vom TSV Much';
        $text = ['anbei erhältst du die gewünschten Bescheinigungen des TSV Much 1913 e.V. als PDF.'];
    } elseif (isset($docs['mitglied'])) {
        $betreff = 'Deine Mitgliedsbescheinigung';
        $text = ['anbei erhältst du die gewünschte Bestätigung deiner Mitgliedschaft im TSV Much 1913 e.V. als PDF.'];
    } else {
        $betreff = 'Deine Bestätigung über die ehrenamtliche Tätigkeit';
        $text = ['anbei erhältst du die Bestätigung des TSV Much 1913 e.V. über deine ehrenamtliche Tätigkeit. Damit kannst du dein erweitertes Führungszeugnis (§ 30a BZRG) kostenlos beantragen.'];
    }
    if (isset($docs['fz'])) {
        $text[] = 'Die Bestätigung über die ehrenamtliche Tätigkeit legst du bei der Beantragung des erweiterten Führungszeugnisses vor – im Bürgerbüro oder online über das Bundesamt für Justiz. Für ehrenamtlich Tätige ist das Führungszeugnis gebührenfrei.';
    }
    $gesendet = tsvp_mail($an, $betreff, [
        'titel'    => $betreff,
        'name'     => $erste['VORNAME'],
        'text'     => $text,
        'fakten'   => [($beide ? 'Dokumente' : 'Dokument') => implode(', ', array_map(function ($a) { return tsvp_besch_arten()[$a][0]; }, array_keys($docs))), 'Für' => $erste['NAME'], 'Erstellt am' => $erste['DATUM']],
        'anhaenge' => $pfade,
    ]);
    foreach ($pfade as $pfad) {
        @unlink($pfad);
    }
    return (bool) $gesendet;
}

/** Bescheinigung im Verlauf vermerken. */
function tsvp_besch_vermerken($u, $art, $w, $versand = '')
{
    global $wpdb;
    $wpdb->insert(tsvp_t('bescheinigungen'), [
        'art' => $art, 'mitglied_nr' => (int) ($w['_nr'] ?? 0), 'benutzer_id' => (int) ($w['_benutzer'] ?? 0), 'name' => $w['NAME'],
        'optionen' => $w['_opt'], 'erstellt_von' => (int) $u->id, 'versand' => $versand, 'created_at' => current_time('mysql', true),
    ]);
    return (int) $wpdb->insert_id;
}

/** Je Person eine E-Mail mit allen gewählten Bescheinigungen als PDF; Ergebnis auf der Seite anzeigen. */
function tsvp_besch_mailen($u, $personen)
{
    $ok = [];
    $ohne = [];
    $fehler = [];
    foreach ($personen as $docs) {
        $erste = reset($docs);
        if (!is_email($erste['_email'])) {
            $ohne[] = $erste['NAME'];
            continue;
        }
        $gesendet = tsvp_besch_mail_einzel($docs);
        if ($gesendet) {
            $ok[] = $erste['NAME'];
        } else {
            $fehler[] = $erste['NAME'];
        }
        foreach ($docs as $art => $w) {
            tsvp_besch_vermerken($u, $art, $w, $gesendet ? $erste['_email'] : '');
        }
    }
    set_transient('tsvp_besch_versand_' . (int) $u->id, ['ok' => $ok, 'ohne' => $ohne, 'fehler' => $fehler], 10 * MINUTE_IN_SECONDS);
    tsvp_redirect(['bereich' => 'bescheinigungen', 'versand' => 1]);
}

/* ------------------------------------------------------------------ */
/* Führungszeugnis-Bestätigung für Übungsleitungen (aus der Verwaltung) */
/* ------------------------------------------------------------------ */

/** Benutzer (Personen im Portal) als Datensatz wie aus der Mitgliederliste. */
function tsvp_besch_person_aus_benutzer($b)
{
    $teile = preg_split('/\s+/', trim((string) $b->name));
    $nach  = count($teile) > 1 ? array_pop($teile) : '';
    return (object) [
        'nr' => 0, 'vorname' => implode(' ', $teile), 'nachname' => $nach, 'geburtstag' => $b->geburtsdatum ?? null,
        'strasse' => (string) ($b->strasse ?? ''), 'plz' => (string) ($b->plz ?? ''), 'ort' => (string) ($b->ort ?? ''),
        'abteilung' => $b->abteilung_id ? tsvp_abteilung_name($b->abteilung_id) : '', 'email' => (string) $b->email,
    ];
}

/** Fehlende Angaben für die Bestätigung. */
function tsvp_fz_fehlende($b)
{
    $f = [];
    if (empty($b->geburtsdatum)) {
        $f[] = 'Geburtsdatum';
    }
    foreach (['strasse' => 'Straße', 'plz' => 'PLZ', 'ort' => 'Ort'] as $k => $l) {
        if (trim((string) ($b->$k ?? '')) === '') {
            $f[] = $l;
        }
    }
    return $f;
}

/** Offene Anforderung (ToDo) für eine Person. */
function tsvp_fz_anforderung($pid)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('todos') . " WHERE fz_person = %d AND status <> 'erledigt' ORDER BY id DESC LIMIT 1", (int) $pid));
}

/** Angaben aus dem letzten Vertrag der Person (zum Vorbelegen leerer Felder). */
function tsvp_fz_vertragsdaten($pid)
{
    global $wpdb;
    $roh = $wpdb->get_var($wpdb->prepare('SELECT daten FROM ' . tsvp_t('vertraege') . " WHERE benutzer_id = %d AND daten IS NOT NULL AND daten <> '' ORDER BY id DESC LIMIT 1", (int) $pid));
    $d = json_decode((string) $roh, true);
    if (!is_array($d)) {
        return [];
    }
    $plz = '';
    $ort = trim((string) ($d['ort'] ?? ''));
    if (preg_match('/^(\d{4,5})\s+(.+)$/', $ort, $m)) {
        $plz = $m[1];
        $ort = $m[2];
    }
    return array_filter(['geburtsdatum' => tsvp_ist_datum((string) ($d['geburtsdatum'] ?? '')) ? $d['geburtsdatum'] : '', 'strasse' => trim((string) ($d['strasse'] ?? '')), 'plz' => $plz, 'ort' => $ort]);
}

/**
 * ToDo „Bestätigung über die ehrenamtliche Tätigkeit“ für den Vorstand anlegen.
 * $von: anfordernde Person (null = automatisch, z. B. bei ablaufendem Führungszeugnis).
 * Rückgabe: ToDo-ID, oder 'daten' (Angaben fehlen) / 'schon' (bereits angefordert) / 'gesendet' (kürzlich ausgestellt, nur automatisch).
 */
function tsvp_fz_todo_anlegen($von, $b, $grund = '')
{
    global $wpdb;
    if (tsvp_fz_fehlende($b)) {
        return 'daten';
    }
    if (tsvp_fz_anforderung($b->id)) {
        return 'schon';
    }
    // Automatisch: nicht, wenn in den letzten 4 Monaten schon eine Bestätigung ausgestellt wurde
    $letzte = !$von ? tsvp_fz_letzte($b->id) : null;
    if ($letzte && strtotime($letzte->created_at . ' UTC') > time() - 120 * DAY_IN_SECONDS) {
        return 'gesendet';
    }
    // Zuständig: Geschäftsführung, sonst erstes Vorstandsmitglied
    $vorstand = tsvp_vorstand_personen();
    $zust = 0;
    foreach ($vorstand as $v) {
        if ($v->funktion === 'geschaeftsfuehrer') {
            $zust = (int) $v->id;
            break;
        }
    }
    if (!$zust) {
        $zust = $vorstand ? (int) $vorstand[0]->id : (int) ($von->id ?? 0);
    }
    $abt  = $b->abteilung_id ? tsvp_abteilung_name($b->abteilung_id) : '';
    $wer  = $b->name . ($abt ? ' (' . $abt . ')' : '');
    $was  = 'die Bestätigung über die ehrenamtliche Tätigkeit (für das erweiterte Führungszeugnis)';
    if (!$von) {
        $text = $grund . ' Deshalb wurde ' . $was . ' für ' . $wer . ' automatisch angefordert.';
    } elseif ((int) $von->id === (int) $b->id) {
        $text = $wer . ' hat ' . $was . ' für sich angefordert.';
    } else {
        $text = $von->name . ' hat für ' . $wer . ' ' . $was . ' angefordert.';
    }
    $jetzt = tsvp_now();
    $wpdb->insert(tsvp_t('todos'), [
        'titel'         => 'Bestätigung ehrenamtliche Tätigkeit: ' . $b->name,
        'text'          => trim($text) . "\n" . 'Hier im ToDo kannst du sie direkt als PDF erstellen oder per E-Mail schicken.',
        'prio'          => 'normal',
        'faellig'       => date('Y-m-d', strtotime(current_time('Y-m-d') . ' +7 days')),
        'zustaendig_id' => $zust,
        'status'        => 'offen',
        'erstellt_von'  => (int) ($von->id ?? 0),
        'fz_person'     => (int) $b->id,
        'erinnert'      => '',
        'created_at'    => $jetzt,
        'geaendert_am'  => $jetzt,
    ]);
    $id = (int) $wpdb->insert_id;
    tsvp_todo_mail_zugewiesen(tsvp_get_todo($id), $von ?: (object) ['id' => 0, 'name' => 'Das Vereinsportal']);
    return $id;
}

/** „Bestätigung über die ehrenamtliche Tätigkeit anfordern“ (Knopf): ToDo anlegen und zurück. */
function tsvp_fz_anfordern($u, $b, $zurueck)
{
    if (!$b) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $r = tsvp_fz_todo_anlegen($u, $b);
    tsvp_redirect($zurueck + ['tsvp_msg' => $r === 'daten' ? 'fz_anf_daten' : ($r === 'schon' ? 'fz_anf_schon' : 'fz_angefordert')]);
}

/** Werte der Bestätigung für einen Benutzer. */
function tsvp_fz_werte($b)
{
    $_POST['anrede'] = $b->anrede ?? '';
    $_POST['abteilung_nennen'] = 1;
    $w = tsvp_besch_werte(tsvp_besch_person_aus_benutzer($b), 'fz');
    return $w + ['_nr' => 0, '_benutzer' => (int) $b->id, '_email' => (string) $b->email];
}

/** Im ToDo: Bestätigung als PDF erstellen oder per E-Mail an die Person schicken; ToDo wird erledigt. */
function tsvp_action_fz_todo_erstellen($u)
{
    global $wpdb;
    if (!tsvp_darf_todos($u) || !tsvp_darf_bescheinigungen($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $t = tsvp_get_todo(absint(tsvp_post('id')));
    $b = $t && $t->fz_person ? tsvp_get_benutzer($t->fz_person) : null;
    $zurueck = ['bereich' => 'todos', 'id' => $t ? (int) $t->id : 0];
    if (!$b) {
        tsvp_redirect(['bereich' => 'todos', 'tsvp_msg' => 'keine_rechte']);
    }
    if (tsvp_fz_fehlende($b)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'fz_anf_daten']);
    }
    $w = tsvp_fz_werte($b);
    $pdf = tsvp_besch_pdf('fz', [$w]);
    if (tsvp_post('format') === 'vorschau') {
        tsvp_besch_senden($pdf, 'Vorschau.pdf', 'application/pdf', false, true);
    }
    $mail = tsvp_post('format') === 'mail';
    $ok = $mail ? tsvp_besch_mail_einzel(['fz' => $w]) : true;
    if ($ok) {
        $bid = tsvp_besch_vermerken($u, 'fz', $w, $mail ? $b->email : '');
        if ($bid) {
            // 14 Tage zum erneuten Ansehen hinterlegt, danach automatisch gelöscht
            file_put_contents(tsvp_fz_pdf_pfad($bid), $pdf);
        }
        $jetzt = tsvp_now();
        $wpdb->insert(tsvp_t('todo_beitraege'), ['todo_id' => $t->id, 'benutzer_id' => $u->id, 'text' => '',
            'info' => ($mail ? 'Bestätigung per E-Mail an ' . $b->email . ' geschickt' : 'Bestätigung als PDF erstellt') . ' · Status: erledigt', 'created_at' => $jetzt]);
        if ($t->status !== 'erledigt') {
            $wpdb->update(tsvp_t('todos'), ['status' => 'erledigt', 'erledigt_am' => $jetzt, 'geaendert_am' => $jetzt], ['id' => $t->id]);
        }
    }
    if ($mail) {
        tsvp_redirect($zurueck + ['tsvp_msg' => $ok ? 'fz_gesendet' : 'fz_mail_fehler']);
    }
    tsvp_besch_senden($pdf, tsvp_besch_arten()['fz'][1] . '_' . tsvp_besch_dateiname($w) . '.pdf', 'application/pdf');
}

/** Hinterlegte Bestätigungen (PDF) – nur 14 Tage. */
define('TSVP_FZ_PDF_TAGE', 14);

function tsvp_fz_pdf_pfad($bid)
{
    $dir = tsvp_private_dir() . '/fz-bestaetigungen';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    return $dir . '/' . (int) $bid . '.pdf';
}

/** Hinterlegtes PDF, falls noch innerhalb der 14 Tage (sonst wird es gleich gelöscht). */
function tsvp_fz_pdf_vorhanden($bid)
{
    $pfad = tsvp_fz_pdf_pfad($bid);
    if (!is_file($pfad)) {
        return '';
    }
    if (filemtime($pfad) < time() - TSVP_FZ_PDF_TAGE * DAY_IN_SECONDS) {
        @unlink($pfad);
        return '';
    }
    return $pfad;
}

/** Täglich: abgelaufene PDFs löschen. */
function tsvp_fz_aufraeumen()
{
    foreach ((array) glob(tsvp_private_dir() . '/fz-bestaetigungen/*.pdf') as $pfad) {
        if ($pfad && filemtime($pfad) < time() - TSVP_FZ_PDF_TAGE * DAY_IN_SECONDS) {
            @unlink($pfad);
        }
    }
}
add_action('tsvp_todo_erinnerung', 'tsvp_fz_aufraeumen');

/** Letzte ausgestellte Bestätigung für eine Person. */
function tsvp_fz_letzte($pid)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('bescheinigungen') . " WHERE benutzer_id = %d AND art = 'fz' ORDER BY id DESC LIMIT 1", (int) $pid));
}

/** Download des hinterlegten PDFs (Vorstand und zuständige Abteilungsleitung). */
function tsvp_fz_pdf_download($u)
{
    global $wpdb;
    $v = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('bescheinigungen') . ' WHERE id = %d', absint($_GET['id'] ?? 0)));
    $b = $v && $v->benutzer_id ? tsvp_get_benutzer($v->benutzer_id) : null;
    $pfad = $b ? tsvp_fz_pdf_vorhanden($v->id) : '';
    $darf = $b && ((int) $b->id === (int) $u->id || (tsvp_darf_verwalten($u) && tsvp_kann_person_bearbeiten($u, $b)));
    if (!$darf || $pfad === '') {
        wp_die('Die Datei ist nicht mehr vorhanden (PDFs werden nach ' . TSVP_FZ_PDF_TAGE . ' Tagen gelöscht).', 'Vereinsportal', ['response' => 404]);
    }
    tsvp_besch_senden(file_get_contents($pfad), tsvp_besch_arten()['fz'][1] . '_' . preg_replace('/[^A-Za-z0-9_-]/', '', remove_accents(str_replace(' ', '_', $b->name))) . '.pdf', 'application/pdf', false, true);
}

/** Vorlage herunterladen (zum Prüfen/Anpassen in Word). */
function tsvp_besch_vorlage_download($u)
{
    $art = sanitize_key($_GET['art'] ?? '');
    $pfad = tsvp_besch_vorlage_pfad($art);
    if (!tsvp_darf_bescheinigungen($u) || !isset(tsvp_besch_arten()[$art]) || !is_file($pfad)) {
        wp_die('Kein Zugriff.', 'Vereinsportal', ['response' => 403]);
    }
    nocache_headers();
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="Vorlage_' . tsvp_besch_arten()[$art][1] . '.docx"');
    header('Content-Length: ' . filesize($pfad));
    readfile($pfad);
    exit;
}

/* ------------------------------------------------------------------ */
/* Ansicht                                                             */
/* ------------------------------------------------------------------ */

function tsvp_view_bescheinigungen($u)
{
    global $wpdb;
    if (!tsvp_darf_bescheinigungen($u)) {
        tsvp_empty('Kein Zugriff', 'Bescheinigungen kann nur der Vorstand erstellen.');
        return;
    }
    $stand  = get_option('tsvp_mitglieder_stand');
    $arten  = tsvp_besch_arten();
    $art    = isset($_GET['art'], $arten[$_GET['art']]) ? $_GET['art'] : 'mitglied';
    $mitglieder = $stand ? $wpdb->get_results('SELECT id, nachname, vorname, geburtstag, ort, email FROM ' . tsvp_t('mitglieder') . ' ORDER BY nachname, vorname') : [];
    $verlauf = $wpdb->get_results('SELECT b.*, u.name AS von FROM ' . tsvp_t('bescheinigungen') . ' b LEFT JOIN ' . tsvp_t('benutzer') . ' u ON u.id = b.erstellt_von ORDER BY b.id DESC LIMIT 50');
    $fehlt = [];
    foreach ($arten as $k => $a) {
        if (!is_file(tsvp_besch_vorlage_pfad($k))) {
            $fehlt[] = $k;
        }
    }
    $bereit = $stand && !$fehlt;
    $jahr   = wp_date('Y', time());
    ?>
    <div class="tsvp-pagehead"><div><h2>Bescheinigungen</h2>
        <p class="tsvp-muted"><?php echo $stand ? (int) $stand['anzahl'] . ' Mitglieder · Stand ' . esc_html(wp_date('d.m.Y', strtotime($stand['am']))) . ' · wird am ' . esc_html(tsvp_datum(tsvp_mitglieder_loeschdatum())) . ' automatisch gelöscht' : 'Keine Mitgliederliste – bitte unter Einstellungen hochladen'; ?></p></div></div>

    <?php
    $versand = isset($_GET['versand']) ? get_transient('tsvp_besch_versand_' . (int) $u->id) : null;
    if ($versand) :
        delete_transient('tsvp_besch_versand_' . (int) $u->id); ?>
        <div class="tsvp-notice tsvp-notice--<?php echo $versand['ohne'] || $versand['fehler'] ? 'warn' : 'ok'; ?>">
            <?php if ($versand['ok']) : ?><strong><?php echo count($versand['ok']) === 1 ? '1 E-Mail verschickt' : count($versand['ok']) . ' E-Mails verschickt'; ?>:</strong> <?php echo esc_html(implode(', ', $versand['ok'])); ?><?php endif; ?>
            <?php if ($versand['ohne']) : ?><br><strong>Keine E-Mail-Adresse:</strong> <?php echo esc_html(implode(', ', $versand['ohne'])); ?> – bitte als PDF herunterladen oder Adresse eintragen.<?php endif; ?>
            <?php if ($versand['fehler']) : ?><br><strong>Nicht verschickt:</strong> <?php echo esc_html(implode(', ', $versand['fehler'])); ?><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($mitglieder && !array_filter($mitglieder, function ($m) { return is_email($m->email); })) : ?>
        <div class="tsvp-notice tsvp-notice--warn">In der gespeicherten Mitgliederliste fehlen alle E-Mail-Adressen – sie stammt noch aus einer älteren Version. Bitte unter <a href="#tsvp-besch-einst" data-besch-einst-auf><strong>Einstellungen</strong></a> die Mitgliederliste aus MeinVerein einmal neu hochladen.</div>
    <?php endif; ?>
    <?php if (!$bereit) : ?>
        <div class="tsvp-notice tsvp-notice--warn">Einmalig einrichten: unter <a href="#tsvp-besch-einst" data-besch-einst-auf><strong>Einstellungen</strong></a>
            <?php echo esc_html(implode(' und ', array_filter([!$stand ? 'die Mitgliederliste' : '', $fehlt ? 'die Vorlagen' : '']))); ?> hochladen.</div>
    <?php endif; ?>

    <form method="post" class="tsvp-card tsvp-form tsvp-besch" target="_blank" data-besch>
        <?php tsvp_form_fields('besch_erstellen'); ?>

        <fieldset class="tsvp-besch__arten">
            <legend>Bescheinigung</legend>
            <?php foreach ($arten as $k => $a) : ?>
                <label class="tsvp-besch__art"><input type="checkbox" name="art[]" value="<?php echo esc_attr($k); ?>" data-besch-art<?php checked($art, $k); ?>> <?php echo esc_html($a[0]); ?></label>
            <?php endforeach; ?>
        </fieldset>

        <div data-besch-fuer="mitglied">
            <label>Für das Jahr<select name="jahr" data-besch-jahr>
                <?php for ($j = (int) $jahr; $j >= (int) $jahr - 5; $j--) : ?><option value="<?php echo $j; ?>"><?php echo $j; ?></option><?php endfor; ?>
            </select></label>
            <p class="tsvp-small tsvp-muted tsvp-besch__jahrhinweis">Auch rückwirkend: Beitrag nach dem Alter im gewählten Jahr, „eingezogen im Februar“ des Jahres. Ausgestellt wird mit dem heutigen Datum.</p>
        </div>

        <label>Für
            <input type="text" name="mitglied" list="tsvp-mitglieder" autocomplete="off" placeholder="Nachnamen eintippen und auswählen …" data-besch-mitglied<?php disabled(!$stand); ?>>
            <datalist id="tsvp-mitglieder">
                <?php foreach ((array) $mitglieder as $m) : ?>
                    <option value="<?php echo esc_attr($m->nachname . ', ' . $m->vorname . ($m->geburtstag ? ' · geb. ' . wp_date('d.m.Y', strtotime($m->geburtstag . ' 12:00:00')) : '') . ($m->ort ? ' · ' . $m->ort : '') . ' · #' . $m->id); ?>"<?php echo is_email($m->email) ? '' : ' data-ohne-mail'; ?>></option>
                <?php endforeach; ?>
            </datalist></label>
        <ul class="tsvp-besch__personen" data-besch-liste hidden></ul>
        <div class="tsvp-besch__mails" data-besch-mails hidden>
            <p class="tsvp-muted">Ohne E-Mail-Adresse in MeinVerein – für den Versand hier eintragen:</p>
        </div>

        <details class="tsvp-besch__mehr">
            <summary>Angaben anpassen</summary>
            <div data-besch-fuer="mitglied">
                <p class="tsvp-small tsvp-muted">Automatisch: Abteilung aus MeinVerein und Vereinsbeitrag nach Alter (85 / 95 / 115 €), eingezogen im Februar des gewählten Jahres.</p>
                <div class="tsvp-besch__grid tsvp-besch__grid--2">
                    <label>Betrag in €<input type="text" name="betrag" inputmode="decimal" placeholder="nach Alter"></label>
                    <label>Eingezogen im<input type="text" name="eingezogen" placeholder="Februar <?php echo esc_attr($jahr); ?>" data-besch-eingezogen></label>
                </div>
                <label>Abteilung im Text<input type="text" name="abteilung_text" placeholder="wie in MeinVerein"></label>
                <input type="hidden" name="abteilung_nennen" value="1">
                <label class="tsvp-check"><input type="checkbox" name="ohne_beitrag" value="1"> Ohne Satz zum Beitrag</label>
            </div>
            <div data-besch-fuer="fz">
                <label>Anrede im Text<select name="anrede"><option value="">ohne („… dass für Erika Muster …“)</option><option value="Frau">Frau</option><option value="Herrn">Herrn</option></select></label>
            </div>
            <label class="tsvp-check"><input type="checkbox" name="als_word" value="1" data-besch-word> Als Word-Datei statt PDF</label>
        </details>

        <div class="tsvp-besch__fuss">
            <button class="tsvp-btn" type="submit" name="format" value="vorschau" data-besch-vorschau disabled>Vorschau</button>
            <button class="tsvp-btn tsvp-btn--primary" type="submit" name="format" value="pdf" data-besch-los disabled>PDF herunterladen</button>
            <button class="tsvp-btn" type="submit" name="format" value="mail" data-besch-los disabled>Per E-Mail senden</button>
        </div>
    </form>

    <?php if ($verlauf) : ?>
    <details class="tsvp-card tsvp-besch__verlauf"<?php echo isset($_GET['verlauf']) ? ' open' : ''; ?>>
        <summary><strong>Zuletzt erstellt</strong></summary>
        <form method="post" id="tsvp-besch-weg" class="tsvp-besch__wegbar" data-besch-weg>
            <?php tsvp_form_fields('besch_loeschen'); ?>
            <label class="tsvp-check"><input type="checkbox" data-besch-alle> Alle auswählen</label>
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-besch__weg" type="submit" data-besch-sammel disabled>Ausgewählte löschen</button>
        </form>
        <ul>
            <?php foreach ($verlauf as $v) : ?>
                <li><input type="checkbox" class="tsvp-besch__wahl" name="ids[]" value="<?php echo (int) $v->id; ?>" form="tsvp-besch-weg" data-besch-wahl aria-label="<?php echo esc_attr($v->name); ?> auswählen"><div><span><?php echo esc_html($v->name); ?></span>
                    <small class="tsvp-muted"><?php echo esc_html(($arten[$v->art][0] ?? $v->art) . ' · ' . tsvp_datum_utc($v->created_at, 'd.m.Y') . ' · ' . ($v->von ?: '–') . (!empty($v->versand) ? ' · per E-Mail an ' . $v->versand : '')); ?></small></div>
                    <div class="tsvp-besch__erneut"><form method="post" target="_blank">
                        <?php tsvp_form_fields('besch_erneut'); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $v->id; ?>">
                        <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit" name="format" value="pdf">Herunterladen</button>
                        <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit" name="format" value="mail" data-besch-erneut-mail="<?php echo esc_attr($v->name); ?>">Senden</button>
                    </form>
                    <form method="post">
                        <?php tsvp_form_fields('besch_loeschen'); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $v->id; ?>">
                        <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-besch__weg" type="submit" data-besch-loeschen="<?php echo esc_attr($v->name); ?>">Löschen</button>
                    </form></div></li>
            <?php endforeach; ?>
        </ul>
    </details>
    <?php endif; ?>

    <?php if (function_exists('tsvp_abtl_box')) { tsvp_abtl_box($u); } ?>

    <details class="tsvp-card tsvp-besch__einst" id="tsvp-besch-einst"<?php echo !$bereit ? ' open' : ''; ?>>
        <summary><strong>Einstellungen</strong></summary>
        <div class="tsvp-besch__einstgrid">
            <form method="post" enctype="multipart/form-data" class="tsvp-form tsvp-besch__box">
                <?php tsvp_form_fields('mitglieder_import'); ?>
                <h4>Mitgliederliste <?php echo $stand ? '<span class="tsvp-besch__ok">✓</span>' : ''; ?></h4>
                <p class="tsvp-small tsvp-muted">Export „Aktuelle Mitglieder“ aus MeinVerein (.xlsx). Wird nach einem Monat automatisch gelöscht – du bekommst dann ein ToDo zum neu Hochladen.</p>
                <input type="file" name="export" accept=".xlsx" required data-auto-submit>
            </form>
            <?php foreach ($arten as $k => $a) : $da = is_file(tsvp_besch_vorlage_pfad($k)); ?>
                <form method="post" enctype="multipart/form-data" class="tsvp-form tsvp-besch__box">
                    <?php tsvp_form_fields('besch_vorlage'); ?><input type="hidden" name="art" value="<?php echo esc_attr($k); ?>">
                    <h4>Vorlage <?php echo esc_html($k === 'mitglied' ? 'Mitgliedsbescheinigung' : 'Führungszeugnis'); ?> <?php echo $da ? '<span class="tsvp-besch__ok">✓</span>' : ''; ?></h4>
                    <p class="tsvp-small tsvp-muted"><?php echo $da ? '<a href="' . esc_url(add_query_arg(['tsvp_datei' => 'beschvorlage', 'art' => $k], tsvp_page_url())) . '">Herunterladen</a> · ersetzen:' : 'Word-Vorlage (.docx) – liefert Unterschrift und Fußzeile.'; ?></p>
                    <input type="file" name="vorlage" accept=".docx" required data-auto-submit>
                </form>
            <?php endforeach; ?>
        </div>
    </details>
    <?php
}

/** Vorschau: alle Bescheinigungen aller Personen ($personen = [[art => werte], …]) in einem PDF, je Seite eine. */
function tsvp_besch_vorschau_pdf($personen)
{
    $seiten = [];
    foreach ($personen as $docs) {
        foreach ($docs as $art => $w) {
            $seiten[] = $w + ['_art' => $art];
        }
    }
    return tsvp_besch_pdf($seiten[0]['_art'], $seiten);
}

/* ------------------------------------------------------------------ */
/* Automatisch löschen (täglich)                                       */
/* ------------------------------------------------------------------ */

define('TSVP_MITGLIEDER_TAGE', 30);       // Mitgliederliste nach 1 Monat löschen
define('TSVP_BESCH_VERLAUF_TAGE', 365);   // Verlauf der Bescheinigungen nach 1 Jahr löschen
define('TSVP_MITGLIEDER_TODO', 'Neue Mitgliederliste aus MeinVerein hochladen');

/** Löschdatum der aktuellen Mitgliederliste (Y-m-d) oder ''. */
function tsvp_mitglieder_loeschdatum()
{
    $stand = get_option('tsvp_mitglieder_stand');
    return $stand ? wp_date('Y-m-d', strtotime($stand['am']) + TSVP_MITGLIEDER_TAGE * DAY_IN_SECONDS) : '';
}

function tsvp_besch_aufraeumen()
{
    global $wpdb;
    // Mitgliederliste nach 1 Monat löschen und ToDo „neue Liste hochladen“ anlegen
    $stand = get_option('tsvp_mitglieder_stand');
    if ($stand && strtotime($stand['am']) < strtotime(current_time('mysql')) - TSVP_MITGLIEDER_TAGE * DAY_IN_SECONDS) {
        $wpdb->query('TRUNCATE TABLE ' . tsvp_t('mitglieder'));
        delete_option('tsvp_mitglieder_stand');
        tsvp_mitglieder_todo_anlegen();
    }
    // Verlauf der Bescheinigungen nach 1 Jahr löschen (hinterlegte PDFs sind schon nach 14 Tagen weg)
    $wpdb->query($wpdb->prepare('DELETE FROM ' . tsvp_t('bescheinigungen') . ' WHERE created_at < %s', gmdate('Y-m-d H:i:s', time() - TSVP_BESCH_VERLAUF_TAGE * DAY_IN_SECONDS)));
}
add_action('tsvp_todo_erinnerung', 'tsvp_besch_aufraeumen');

/** ToDo für die Geschäftsführung (sonst Vorstand), falls nicht schon offen. */
function tsvp_mitglieder_todo_anlegen()
{
    global $wpdb;
    $offen = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . tsvp_t('todos') . " WHERE titel = %s AND status <> 'erledigt' LIMIT 1", TSVP_MITGLIEDER_TODO));
    if ($offen) {
        return (int) $offen;
    }
    $vorstand = tsvp_vorstand_personen();
    $zust = 0;
    foreach ($vorstand as $v) {
        if ($v->funktion === 'geschaeftsfuehrer') {
            $zust = (int) $v->id;
            break;
        }
    }
    if (!$zust && $vorstand) {
        $zust = (int) $vorstand[0]->id;
    }
    if (!$zust) {
        return 0;
    }
    $jetzt = tsvp_now();
    $wpdb->insert(tsvp_t('todos'), [
        'titel'         => TSVP_MITGLIEDER_TODO,
        'text'          => 'Die Mitgliederliste für die Bescheinigungen wurde aus Datenschutzgründen nach einem Monat automatisch gelöscht.' . "\n"
            . 'Bitte in MeinVerein den Export „Aktuelle Mitglieder“ (.xlsx) erstellen und im Portal unter Bescheinigungen → Einstellungen hochladen. Das ToDo erledigt sich danach von selbst.',
        'prio'          => 'normal',
        'faellig'       => current_time('Y-m-d'),
        'zustaendig_id' => $zust,
        'status'        => 'offen',
        'erstellt_von'  => 0,
        'erinnert'      => '',
        'created_at'    => $jetzt,
        'geaendert_am'  => $jetzt,
    ]);
    $id = (int) $wpdb->insert_id;
    tsvp_todo_mail_zugewiesen(tsvp_get_todo($id), (object) ['id' => 0, 'name' => 'Das Vereinsportal']);
    return $id;
}

/** Nach dem Hochladen: offenes ToDo „neue Liste hochladen“ erledigen. */
function tsvp_mitglieder_todo_erledigen($u)
{
    global $wpdb;
    $jetzt = tsvp_now();
    foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . tsvp_t('todos') . " WHERE titel = %s AND status <> 'erledigt'", TSVP_MITGLIEDER_TODO)) as $id) {
        $wpdb->update(tsvp_t('todos'), ['status' => 'erledigt', 'erledigt_am' => $jetzt, 'geaendert_am' => $jetzt], ['id' => (int) $id]);
        $wpdb->insert(tsvp_t('todo_beitraege'), ['todo_id' => (int) $id, 'benutzer_id' => (int) $u->id, 'text' => '', 'info' => 'Neue Mitgliederliste hochgeladen · Status: erledigt', 'created_at' => $jetzt]);
    }
}

