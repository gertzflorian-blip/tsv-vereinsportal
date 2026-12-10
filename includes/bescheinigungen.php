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
    return $w;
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
    $art    = sanitize_key(tsvp_post('art'));
    $format = in_array(tsvp_post('format'), ['word', 'mail'], true) ? tsvp_post('format') : 'pdf';
    if (!isset(tsvp_besch_arten()[$art])) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    if ($format === 'word' && !is_file(tsvp_besch_vorlage_pfad($art))) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_keine_vorlage']);
    }
    // Ausgewählte Mitglieder: Liste (ids[]) + ggf. noch im Suchfeld stehende Auswahl „… · #id“
    $ids = array_map('absint', (array) ($_POST['ids'] ?? []));
    if (preg_match('/#(\d+)\s*$/', (string) tsvp_post('mitglied'), $m)) {
        $ids[] = (int) $m[1];
    }
    $ids = array_slice(array_values(array_unique(array_filter($ids))), 0, 100);
    $personen = [];
    foreach ($ids as $id) {
        if ($p = tsvp_besch_mitglied($id)) {
            $personen[] = tsvp_besch_werte($p, $art) + ['_nr' => (int) $p->nr, '_email' => (string) ($p->email ?? '')];
        }
    }
    if (!$personen) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'besch_kein_mitglied', 'art' => $art]);
    }
    if ($format === 'mail') {
        tsvp_besch_mailen($u, $art, $personen);
    }
    foreach ($personen as $w) {
        $wpdb->insert(tsvp_t('bescheinigungen'), [
            'art' => $art, 'mitglied_nr' => $w['_nr'], 'name' => $w['NAME'],
            'erstellt_von' => (int) $u->id, 'created_at' => current_time('mysql', true),
        ]);
    }
    $titel = tsvp_besch_arten()[$art][1];
    // Jede Person bekommt ihre eigene Datei: eine direkt, mehrere als ZIP
    $dateien = [];
    foreach ($personen as $w) {
        $basis = $titel . '_' . tsvp_besch_dateiname($w);
        $name  = $basis . ($format === 'pdf' ? '.pdf' : '.docx');
        for ($i = 2; isset($dateien[$name]); $i++) {
            $name = $basis . '_' . $i . ($format === 'pdf' ? '.pdf' : '.docx');
        }
        if ($format === 'pdf') {
            $pfad = wp_tempnam($name);
            file_put_contents($pfad, tsvp_besch_pdf($art, [$w]));
            $dateien[$name] = $pfad;
        } else {
            $dateien[$name] = tsvp_besch_fuellen(tsvp_besch_vorlage_pfad($art), $w);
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
    tsvp_besch_senden($zipdatei, $titel . '_' . count($dateien) . '_Personen_' . wp_date('Y-m-d', time()) . '.zip', 'application/zip', true);
}

/** Je Person eine eigene PDF per E-Mail an die Adresse aus MeinVerein schicken; Ergebnis auf der Seite anzeigen. */
function tsvp_besch_mailen($u, $art, $personen)
{
    global $wpdb;
    $titel = tsvp_besch_arten()[$art];
    $ok = [];
    $ohne = [];
    $fehler = [];
    foreach ($personen as $w) {
        $an = $w['_email'];
        if (!is_email($an)) {
            $ohne[] = $w['NAME'];
            continue;
        }
        $pfad = trailingslashit(get_temp_dir()) . $titel[1] . '_' . tsvp_besch_dateiname($w) . '.pdf';
        file_put_contents($pfad, tsvp_besch_pdf($art, [$w]));
        $text = $art === 'mitglied'
            ? ['anbei erhältst du die gewünschte Bestätigung deiner Mitgliedschaft im TSV Much 1913 e.V. als PDF.']
            : ['anbei erhältst du die Bestätigung des TSV Much 1913 e.V. für die Beantragung deines erweiterten Führungszeugnisses (§ 30a BZRG).',
               'Bitte lege sie bei der Beantragung vor – im Bürgerbüro oder online über das Bundesamt für Justiz. Das Führungszeugnis ist für ehrenamtlich Tätige gebührenfrei.'];
        $gesendet = tsvp_mail($an, $art === 'mitglied' ? 'Deine Mitgliedsbescheinigung' : 'Bestätigung für dein erweitertes Führungszeugnis', [
            'titel'    => $art === 'mitglied' ? 'Deine Mitgliedsbescheinigung' : 'Bestätigung für dein erweitertes Führungszeugnis',
            'name'     => $w['VORNAME'],
            'text'     => $text,
            'fakten'   => ['Dokument' => $titel[0], 'Für' => $w['NAME'], 'Erstellt am' => $w['DATUM']],
            'anhaenge' => [$pfad],
        ]);
        @unlink($pfad);
        if ($gesendet) {
            $ok[] = $w['NAME'];
        } else {
            $fehler[] = $w['NAME'];
        }
        $wpdb->insert(tsvp_t('bescheinigungen'), [
            'art' => $art, 'mitglied_nr' => $w['_nr'], 'name' => $w['NAME'], 'erstellt_von' => (int) $u->id,
            'versand' => $gesendet ? $an : '', 'created_at' => current_time('mysql', true),
        ]);
    }
    set_transient('tsvp_besch_versand_' . (int) $u->id, ['ok' => $ok, 'ohne' => $ohne, 'fehler' => $fehler], 10 * MINUTE_IN_SECONDS);
    tsvp_redirect(['bereich' => 'bescheinigungen', 'art' => $art, 'versand' => 1]);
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
    $stand   = get_option('tsvp_mitglieder_stand');
    $arten   = tsvp_besch_arten();
    $art     = isset($_GET['art'], $arten[$_GET['art']]) ? $_GET['art'] : 'mitglied';
    $mitglieder = $stand ? $wpdb->get_results('SELECT id, nachname, vorname, geburtstag, ort FROM ' . tsvp_t('mitglieder') . ' ORDER BY nachname, vorname') : [];
    $verlauf = $wpdb->get_results('SELECT b.*, u.name AS von FROM ' . tsvp_t('bescheinigungen') . ' b LEFT JOIN ' . tsvp_t('benutzer') . ' u ON u.id = b.erstellt_von ORDER BY b.id DESC LIMIT 15');
    $fehlt = [];
    foreach ($arten as $k => $a) {
        if (!is_file(tsvp_besch_vorlage_pfad($k))) {
            $fehlt[] = $a[0];
        }
    }
    ?>
    <div class="tsvp-pagehead"><div><h2>Bescheinigungen</h2>
        <p class="tsvp-muted">Art wählen, ein oder mehrere Mitglieder hinzufügen – jede Person bekommt ihr eigenes Dokument (mehrere als ZIP oder einzeln per E-Mail).</p></div></div>

    <?php
    $versand = isset($_GET['versand']) ? get_transient('tsvp_besch_versand_' . (int) $u->id) : null;
    if ($versand) :
        delete_transient('tsvp_besch_versand_' . (int) $u->id); ?>
        <div class="tsvp-notice tsvp-notice--<?php echo $versand['ohne'] || $versand['fehler'] ? 'warn' : 'ok'; ?>">
            <?php if ($versand['ok']) : ?><strong><?php echo count($versand['ok']) === 1 ? '1 E-Mail verschickt' : count($versand['ok']) . ' E-Mails verschickt'; ?></strong> (<?php echo esc_html(implode(', ', $versand['ok'])); ?>).<?php endif; ?>
            <?php if ($versand['ohne']) : ?><br><strong>Keine E-Mail-Adresse</strong> in MeinVerein: <?php echo esc_html(implode(', ', $versand['ohne'])); ?> – bitte als PDF erstellen und anders zukommen lassen.<?php endif; ?>
            <?php if ($versand['fehler']) : ?><br><strong>Versand fehlgeschlagen</strong>: <?php echo esc_html(implode(', ', $versand['fehler'])); ?>.<?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if (!$stand) : ?>
        <div class="tsvp-notice tsvp-notice--warn">Bitte zuerst unten unter <strong>„Einstellungen“</strong> den Mitglieder-Export aus MeinVerein hochladen.</div>
    <?php elseif ($fehlt) : ?>
        <div class="tsvp-notice tsvp-notice--warn">Unter <strong>„Einstellungen“</strong> fehlen noch Vorlagen (<?php echo esc_html(implode(', ', $fehlt)); ?>). Daraus kommen Unterschrift und Fußzeile mit Bankverbindung – ohne sie fehlen diese im PDF, und Word geht nicht.</div>
    <?php endif; ?>

    <form method="post" class="tsvp-card tsvp-form tsvp-besch" target="_blank" data-besch>
        <?php tsvp_form_fields('besch_erstellen'); ?>
        <div class="tsvp-besch__grid">
            <label>Art der Bescheinigung
                <select name="art" data-besch-art>
                    <?php foreach ($arten as $k => $a) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($art, $k); ?>><?php echo esc_html($a[0]); ?></option><?php endforeach; ?>
                </select></label>
            <label>Mitglied hinzufügen
                <span class="tsvp-besch__suche">
                    <input type="text" name="mitglied" list="tsvp-mitglieder" autocomplete="off" placeholder="Nachnamen eintippen …" data-besch-mitglied>
                    <button type="button" class="tsvp-btn tsvp-btn--sm" data-besch-add>Hinzufügen</button>
                </span>
                <datalist id="tsvp-mitglieder">
                    <?php foreach ((array) $mitglieder as $m) : ?>
                        <option value="<?php echo esc_attr($m->nachname . ', ' . $m->vorname . ($m->geburtstag ? ' · geb. ' . wp_date('d.m.Y', strtotime($m->geburtstag . ' 12:00:00')) : '') . ($m->ort ? ' · ' . $m->ort : '') . ' · #' . $m->id); ?>"></option>
                    <?php endforeach; ?>
                </datalist></label>
        </div>
        <div class="tsvp-besch__liste" data-besch-liste hidden>
            <div class="tsvp-besch__listekopf"><strong data-besch-zahl></strong><button type="button" class="tsvp-linkbtn" data-besch-leeren>Liste leeren</button></div>
            <ul></ul>
        </div>

        <div class="tsvp-besch__extra" data-besch-fuer="fz">
            <label>Anrede im Text („… dass für <em>Frau</em> …“)
                <select name="anrede"><option value="Frau">Frau</option><option value="Herrn">Herrn</option><option value="">ohne Anrede</option></select></label>
            <p class="tsvp-small tsvp-muted">Bei mehreren Personen gilt die Anrede für alle – bei gemischten Gruppen bitte einzeln erstellen oder „ohne Anrede“ wählen.</p>
        </div>

        <div class="tsvp-besch__extra" data-besch-fuer="mitglied">
            <div class="tsvp-besch__grid">
                <label class="tsvp-check"><input type="checkbox" name="abteilung_nennen" value="1" checked> Abteilung nennen („… in der Abteilung Turnen.“)</label>
                <label>Abteilung abweichend <small>optional</small>
                    <input type="text" name="abteilung_text" placeholder="sonst wie in MeinVerein (Ebene 1)"></label>
            </div>
            <div class="tsvp-besch__grid tsvp-besch__grid--3">
                <label>Beitrag für das Jahr
                    <input type="number" name="jahr" min="2000" max="2100" value="<?php echo esc_attr(wp_date('Y', time())); ?>"></label>
                <label>Betrag in €
                    <input type="text" name="betrag" inputmode="decimal" placeholder="automatisch nach Alter"></label>
                <label>Eingezogen im
                    <input type="text" name="eingezogen" placeholder="Februar <?php echo esc_attr(wp_date('Y', time())); ?>"></label>
            </div>
            <label class="tsvp-check"><input type="checkbox" name="ohne_beitrag" value="1"> Satz zum Beitrag weglassen</label>
            <p class="tsvp-small tsvp-muted">Ohne Eingabe nimmt das Portal je Person den Vereinsbeitrag nach Alter (85 / 95 / 115 €). Ein eingetragener Betrag gilt für alle ausgewählten Personen.</p>
        </div>

        <div class="tsvp-besch__fuss">
            <select name="format" class="tsvp-besch__format" aria-label="Format">
                <option value="pdf">als PDF herunterladen</option>
                <option value="word">als Word-Datei herunterladen</option>
                <option value="mail">per E-Mail an die Mitglieder</option>
            </select>
            <button class="tsvp-btn tsvp-btn--primary" type="submit" data-besch-los<?php disabled(!$stand); ?>>Dokument erstellen</button>
            <?php if ($stand) : ?><span class="tsvp-small tsvp-muted"><?php echo (int) $stand['anzahl']; ?> Mitglieder · Stand <?php echo esc_html(wp_date('d.m.Y', strtotime($stand['am']))); ?></span><?php endif; ?>
        </div>
    </form>

    <?php if ($verlauf) : ?>
    <section class="tsvp-section">
        <h3>Zuletzt erstellt</h3>
        <div class="tsvp-tablewrap"><table class="tsvp-table">
            <thead><tr><th>Datum</th><th>Mitglied</th><th>Bescheinigung</th><th>Erstellt von</th><th>Versand</th></tr></thead>
            <tbody><?php foreach ($verlauf as $v) : ?>
                <tr><td class="tsvp-nowrap"><?php echo esc_html(tsvp_datum_utc($v->created_at, 'd.m.Y, H:i')); ?></td>
                    <td><?php echo esc_html($v->name); ?></td>
                    <td><?php echo esc_html($arten[$v->art][0] ?? $v->art); ?></td>
                    <td><?php echo esc_html($v->von ?: '–'); ?></td>
                    <td><?php echo !empty($v->versand) ? 'per E-Mail an ' . esc_html($v->versand) : '<span class="tsvp-muted">heruntergeladen</span>'; ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
    <?php endif; ?>

    <details class="tsvp-card tsvp-besch__einst"<?php echo !$stand || $fehlt ? ' open' : ''; ?>>
        <summary><strong>Einstellungen</strong> – Mitglieder-Export und Vorlagen</summary>
        <div class="tsvp-besch__einstgrid">
            <form method="post" enctype="multipart/form-data" class="tsvp-form tsvp-besch__box">
                <?php tsvp_form_fields('mitglieder_import'); ?>
                <h4>Mitglieder aus MeinVerein</h4>
                <p class="tsvp-small tsvp-muted">In MeinVerein die Liste „Aktuelle Mitglieder“ als Excel exportieren und hier hochladen. Ersetzt den bisherigen Stand. Übernommen werden nur Name, Geburtstag, Anschrift, Abteilung und E-Mail.</p>
                <p class="tsvp-small"><?php echo $stand ? 'Aktuell: <strong>' . (int) $stand['anzahl'] . ' Mitglieder</strong>, hochgeladen am ' . esc_html(wp_date('d.m.Y', strtotime($stand['am']))) . ' von ' . esc_html($stand['von']) . '.' : 'Noch kein Export hochgeladen.'; ?></p>
                <input type="file" name="export" accept=".xlsx" required>
                <button class="tsvp-btn tsvp-btn--sm" type="submit">Export hochladen</button>
            </form>
            <?php foreach ($arten as $k => $a) : $da = is_file(tsvp_besch_vorlage_pfad($k)); ?>
                <form method="post" enctype="multipart/form-data" class="tsvp-form tsvp-besch__box">
                    <?php tsvp_form_fields('besch_vorlage'); ?><input type="hidden" name="art" value="<?php echo esc_attr($k); ?>">
                    <h4>Vorlage: <?php echo esc_html($a[0]); ?></h4>
                    <p class="tsvp-small"><?php echo $da ? '✓ Vorlage vorhanden · <a href="' . esc_url(add_query_arg(['tsvp_datei' => 'beschvorlage', 'art' => $k], tsvp_page_url())) . '">herunterladen</a>' : 'Noch keine Vorlage hochgeladen.'; ?></p>
                    <input type="file" name="vorlage" accept=".docx" required>
                    <button class="tsvp-btn tsvp-btn--sm" type="submit"><?php echo $da ? 'Vorlage ersetzen' : 'Vorlage hochladen'; ?></button>
                </form>
            <?php endforeach; ?>
        </div>
        <p class="tsvp-small tsvp-muted">Platzhalter in den Vorlagen: {{NAME}}, {{VORNAME}}, {{NACHNAME}}, {{GEBURTSDATUM}}, {{STRASSE}}, {{PLZ}}, {{ORT}}, {{ANSCHRIFT}}, {{ANREDE}}, {{ABTEILUNG}}, {{MITGLIED_NR}}, {{DATUM}}, {{BEITRAGSSATZ}}.</p>
    </details>
    <?php
}
