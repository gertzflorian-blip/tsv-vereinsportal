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
        'fz'       => ['Anforderung erweitertes Führungszeugnis (Ehrenamt)', 'Anforderung_Fuehrungszeugnis'],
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
        'email' => $sp(['e-mail', 'email']),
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
            'mitglied_bis'=> tsvp_besch_datum($g('bis')),
        ]);
        $n++;
    }
    update_option('tsvp_mitglieder_stand', ['am' => current_time('mysql'), 'anzahl' => $n, 'von' => $u->name], false);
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

function tsvp_besch_senden($inhalt_oder_pfad, $datei, $typ, $ist_pfad = false)
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    nocache_headers();
    header('Content-Type: ' . $typ);
    header('Content-Disposition: attachment; filename="' . $datei . '"');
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
    $format  = tsvp_post('format') === 'mail' ? 'mail' : (tsvp_post('als_word') ? 'word' : 'pdf');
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

/** Je Person eine E-Mail mit allen gewählten Bescheinigungen als PDF; Ergebnis auf der Seite anzeigen. */
function tsvp_besch_mailen($u, $personen)
{
    global $wpdb;
    $ok = [];
    $ohne = [];
    $fehler = [];
    foreach ($personen as $docs) {
        $erste = reset($docs);
        $an = $erste['_email'];
        if (!is_email($an)) {
            $ohne[] = $erste['NAME'];
            continue;
        }
        $pfade = [];
        $text = [];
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
            $betreff = 'Bestätigung für dein erweitertes Führungszeugnis';
            $text = ['anbei erhältst du die Bestätigung des TSV Much 1913 e.V. für die Beantragung deines erweiterten Führungszeugnisses (§ 30a BZRG).'];
        }
        if (isset($docs['fz'])) {
            $text[] = 'Die Bestätigung für das Führungszeugnis legst du bei der Beantragung vor – im Bürgerbüro oder online über das Bundesamt für Justiz. Für ehrenamtlich Tätige ist das Führungszeugnis gebührenfrei.';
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
        if ($gesendet) {
            $ok[] = $erste['NAME'];
        } else {
            $fehler[] = $erste['NAME'];
        }
        foreach ($docs as $art => $w) {
            $wpdb->insert(tsvp_t('bescheinigungen'), [
                'art' => $art, 'mitglied_nr' => $w['_nr'], 'name' => $w['NAME'], 'optionen' => $w['_opt'], 'erstellt_von' => (int) $u->id,
                'versand' => $gesendet ? $an : '', 'created_at' => current_time('mysql', true),
            ]);
        }
    }
    set_transient('tsvp_besch_versand_' . (int) $u->id, ['ok' => $ok, 'ohne' => $ohne, 'fehler' => $fehler], 10 * MINUTE_IN_SECONDS);
    tsvp_redirect(['bereich' => 'bescheinigungen', 'versand' => 1]);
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
        <p class="tsvp-muted"><?php echo $stand ? (int) $stand['anzahl'] . ' Mitglieder · Stand ' . esc_html(wp_date('d.m.Y', strtotime($stand['am']))) : 'Noch keine Mitgliederliste'; ?></p></div></div>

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
                <p class="tsvp-small tsvp-muted">Automatisch: Abteilung aus MeinVerein und Vereinsbeitrag nach Alter (85 / 95 / 115 €), eingezogen im Februar.</p>
                <div class="tsvp-besch__grid tsvp-besch__grid--3">
                    <label>Beitragsjahr<input type="number" name="jahr" min="2000" max="2100" value="<?php echo esc_attr($jahr); ?>"></label>
                    <label>Betrag in €<input type="text" name="betrag" inputmode="decimal" placeholder="nach Alter"></label>
                    <label>Eingezogen im<input type="text" name="eingezogen" placeholder="Februar <?php echo esc_attr($jahr); ?>"></label>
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
                    <small class="tsvp-muted"><?php echo esc_html(($arten[$v->art][0] ?? $v->art) . ' · ' . tsvp_datum_utc($v->created_at, 'd.m.Y') . ' · ' . ($v->von ?: '–') . (!empty($v->versand) ? ' · per E-Mail' : '')); ?></small></div>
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

    <details class="tsvp-card tsvp-besch__einst" id="tsvp-besch-einst"<?php echo !$bereit ? ' open' : ''; ?>>
        <summary><strong>Einstellungen</strong></summary>
        <div class="tsvp-besch__einstgrid">
            <form method="post" enctype="multipart/form-data" class="tsvp-form tsvp-besch__box">
                <?php tsvp_form_fields('mitglieder_import'); ?>
                <h4>Mitgliederliste <?php echo $stand ? '<span class="tsvp-besch__ok">✓</span>' : ''; ?></h4>
                <p class="tsvp-small tsvp-muted">Export „Aktuelle Mitglieder“ aus MeinVerein (.xlsx). Ab und zu neu hochladen.</p>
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
