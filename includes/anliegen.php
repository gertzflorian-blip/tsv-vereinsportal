<?php
/**
 * Anliegen: Fragen, Anträge und ToDos der Abteilungsleitungen an den Vorstand – mit Verlauf statt E-Mail-Pingpong.
 *
 * - Stellen dürfen nur Abteilungsleitungen (beide AL-Rollen).
 * - Der Vorstand sieht alle Anliegen und bekommt bei neuen Anliegen und Antworten eine E-Mail.
 * - Abteilungsleitungen sehen ihre eigenen, die ihrer Abteilung und die, die der Antragsteller
 *   für alle Abteilungsleitungen freigegeben hat (dort nur lesen).
 * - Vorstand kann interne Notizen schreiben (nur für den Vorstand sichtbar).
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_anliegen_arten()
{
    return ['frage' => 'Frage', 'antrag' => 'Antrag', 'todo' => 'ToDo', 'hallen' => 'Hallen & Termine', 'sonstiges' => 'Sonstiges'];
}

function tsvp_anliegen_status()
{
    return [
        'neu'        => 'Neu',
        'bearbeitung'=> 'In Bearbeitung',
        'rueckfrage' => 'Rückfrage an Abteilung',
        'genehmigt'  => 'Genehmigt',
        'abgelehnt'  => 'Abgelehnt',
        'erledigt'   => 'Erledigt',
    ];
}

function tsvp_anliegen_offen_status()
{
    return ['neu', 'bearbeitung', 'rueckfrage'];
}

function tsvp_darf_anliegen($u)
{
    return $u && (tsvp_is_vorstand($u) || tsvp_is_al($u));
}

function tsvp_get_anliegen($id)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare(
        'SELECT x.*, b.name AS person, b.email AS person_email FROM ' . tsvp_t('anliegen') . ' x LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = x.benutzer_id WHERE x.id = %d',
        $id
    ));
}

/** SQL-Bedingung: welche Anliegen darf $u sehen? */
function tsvp_anliegen_scope_sql($u)
{
    global $wpdb;
    if (tsvp_is_vorstand($u)) {
        return '1=1';
    }
    if (tsvp_is_al($u)) {
        return $wpdb->prepare('(x.benutzer_id = %d OR (x.abteilung_id > 0 AND x.abteilung_id = %d) OR x.oeffentlich = 1)', $u->id, (int) $u->abteilung_id);
    }
    return '1=0';
}

function tsvp_kann_anliegen_sehen($u, $a)
{
    if (!$u || !$a || !tsvp_darf_anliegen($u)) {
        return false;
    }
    return tsvp_is_vorstand($u) || tsvp_kann_anliegen_antworten($u, $a) || (int) $a->oeffentlich === 1;
}

/** Antworten dürfen Vorstand, Antragsteller und die Abteilungsleitung derselben Abteilung. */
function tsvp_kann_anliegen_antworten($u, $a)
{
    if (!$u || !$a) {
        return false;
    }
    if (tsvp_is_vorstand($u)) {
        return true;
    }
    return tsvp_is_al($u) && ((int) $a->benutzer_id === (int) $u->id || ((int) $a->abteilung_id > 0 && (int) $a->abteilung_id === (int) $u->abteilung_id));
}

function tsvp_anliegen_dateien($json)
{
    $d = json_decode((string) $json, true);
    return is_array($d) ? $d : [];
}

function tsvp_anliegen_datei_url($aid, $bid, $n)
{
    return esc_url(add_query_arg(['tsvp_datei' => 'anliegen', 'id' => (int) $aid, 'b' => (int) $bid, 'n' => (int) $n], tsvp_page_url()));
}

/** Download (aus tsvp_handle_download). b = 0: Anhänge des Anliegens selbst, sonst eines Beitrags. */
function tsvp_anliegen_download($u, $id)
{
    global $wpdb;
    $a = tsvp_get_anliegen($id);
    if (!tsvp_kann_anliegen_sehen($u, $a)) {
        wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
    }
    $bid = absint($_GET['b'] ?? 0);
    $n   = absint($_GET['n'] ?? 0);
    if ($bid) {
        $b = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('anliegen_beitraege') . ' WHERE id = %d AND anliegen_id = %d', $bid, $a->id));
        if (!$b || ((int) $b->intern && !tsvp_is_vorstand($u))) {
            wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
        }
        $dateien = tsvp_anliegen_dateien($b->dateien);
    } else {
        $dateien = tsvp_anliegen_dateien($a->dateien);
    }
    if (!isset($dateien[$n])) {
        wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
    }
    $ft = wp_check_filetype($dateien[$n]['name'], tsvp_erlaubte_mimes());
    return [$dateien[$n]['datei'], $dateien[$n]['name'], $ft['type'] ?: 'application/octet-stream'];
}

/* ------------------------------------------------------------------ */
/* Gelesen / ungelesen                                                 */
/* ------------------------------------------------------------------ */

function tsvp_anliegen_gelesen_setzen($u, $aid)
{
    global $wpdb;
    if ((function_exists('tsvp_in_ansicht') && tsvp_in_ansicht($u)) || !empty($u->ansicht_person)) {
        return;   // Vorschau / als Person angemeldet: nicht als gelesen markieren
    }
    $tab = tsvp_t('anliegen_gelesen');
    $wpdb->query($wpdb->prepare(
        "INSERT INTO $tab (benutzer_id, anliegen_id, am) VALUES (%d, %d, %s) ON DUPLICATE KEY UPDATE am = VALUES(am)",
        $u->id, $aid, tsvp_now()
    ));
}

/** SQL-Ausdruck „ungelesen für $u“ (Vorstand: jede Aktivität; AL: nur öffentliche Antworten). */
function tsvp_anliegen_ungelesen_sql($u)
{
    global $wpdb;
    $g = tsvp_t('anliegen_gelesen');
    if (tsvp_is_vorstand($u)) {
        return $wpdb->prepare("(x.letzte_von <> %d AND (g.am IS NULL OR x.aktiv_am > g.am))", $u->id);
    }
    return $wpdb->prepare("(x.letzte_oeff_von <> %d AND (g.am IS NULL OR x.aktiv_oeff_am > g.am))", $u->id);
}

function tsvp_anliegen_ungelesen_anzahl($u)
{
    global $wpdb;
    if (!tsvp_darf_anliegen($u) || tsvp_in_ansicht($u)) {
        return 0;
    }
    $sql = 'SELECT COUNT(*) FROM ' . tsvp_t('anliegen') . ' x LEFT JOIN ' . tsvp_t('anliegen_gelesen') . ' g ON g.anliegen_id = x.id AND g.benutzer_id = ' . (int) $u->id
        . ' WHERE ' . tsvp_anliegen_scope_sql($u) . ' AND ' . tsvp_anliegen_ungelesen_sql($u);
    if (!tsvp_is_vorstand($u)) {
        // AL: nur eigene bzw. der eigenen Abteilung zählen, nicht fremde öffentliche
        $sql .= $wpdb->prepare(' AND (x.benutzer_id = %d OR (x.abteilung_id > 0 AND x.abteilung_id = %d))', $u->id, (int) $u->abteilung_id);
    }
    return (int) $wpdb->get_var($sql);
}

/* ------------------------------------------------------------------ */
/* Aktionen                                                            */
/* ------------------------------------------------------------------ */

function tsvp_action_anliegen_speichern($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'anliegen', 'neu' => 1];
    if (!tsvp_darf_anliegen($u)) {
        tsvp_redirect(['bereich' => 'anliegen', 'tsvp_msg' => 'keine_rechte']);
    }
    $vorstand = tsvp_is_vorstand($u);
    // Vorstand: optional an eine Abteilung richten (deren Leitung sieht und beantwortet es), sonst nur Vorstand
    $abteilung = $vorstand ? absint(tsvp_post('abteilung_id')) : (int) $u->abteilung_id;
    if ($vorstand && $abteilung && !isset(tsvp_abteilungen()[$abteilung])) {
        $abteilung = 0;
    }
    $art     = sanitize_key(tsvp_post('art'));
    $betreff = mb_substr(sanitize_text_field(tsvp_post('betreff')), 0, 190);
    $text    = sanitize_textarea_field(tsvp_post('text'));
    $frist   = sanitize_text_field(tsvp_post('frist'));
    $betrag  = $art === 'antrag' ? tsvp_parse_amount(tsvp_post('betrag')) : 0;
    if (!isset(tsvp_anliegen_arten()[$art]) || $betreff === '' || $text === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if ($frist !== '' && !tsvp_ist_datum($frist)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'datum']);
    }
    $dateien = tsvp_store_uploads('anhaenge', 10);
    if ($dateien === null) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'upload']);
    }
    $jetzt = tsvp_now();
    $wpdb->insert(tsvp_t('anliegen'), [
        'benutzer_id'     => $u->id,
        'abteilung_id'    => $abteilung,
        'art'             => $art,
        'betreff'         => $betreff,
        'text'            => $text,
        'betrag'          => $betrag > 0 ? round($betrag, 2) : null,
        'frist'           => $frist !== '' ? $frist : null,
        'status'          => 'neu',
        'oeffentlich'     => tsvp_post('oeffentlich') === '1' ? 1 : 0,
        'dateien'         => $dateien ? wp_json_encode($dateien) : null,
        'letzte_von'      => $u->id,
        'aktiv_am'        => $jetzt,
        'letzte_oeff_von' => $u->id,
        'aktiv_oeff_am'   => $jetzt,
        'created_at'      => $jetzt,
    ]);
    $id = (int) $wpdb->insert_id;
    tsvp_anliegen_gelesen_setzen($u, $id);

    $art_l  = tsvp_anliegen_arten()[$art];
    $fakten = ['Betreff' => $betreff, 'Art' => $art_l, 'Abteilung' => $abteilung ? tsvp_abteilung_name($abteilung) : '', 'Betrag' => $betrag > 0 ? tsvp_money($betrag) : '', 'Erledigen bis' => $frist !== '' ? tsvp_datum($frist) : '', 'Anhänge' => $dateien ? count($dateien) . ' Datei(en)' : ''];
    $link   = tsvp_page_url(['bereich' => 'anliegen', 'id' => $id]);
    tsvp_mail_rolle('vorstand', null, $u->id, 'Neues Anliegen (' . $art_l . '): ' . $betreff, [
        'titel'  => 'Neues Anliegen: ' . $art_l,
        'text'   => [$vorstand
            ? $u->name . ' (Vorstand) hat ein Anliegen angelegt' . ($abteilung ? ' und an die Abteilung ' . tsvp_abteilung_name($abteilung) . ' gerichtet' : '') . '.'
            : $u->name . ' (' . tsvp_abteilung_name($u->abteilung_id) . ') hat ein Anliegen an den Vorstand gestellt. Bitte antworte direkt im Portal – dann bleibt alles an einem Ort.'],
        'fakten' => $fakten,
        'kommentar' => mb_strimwidth($text, 0, 600, ' …'),
        'button' => ['Anliegen öffnen', $link],
    ]);
    if ($vorstand && $abteilung) {
        tsvp_mail_rolle('abteilungsleiter', $abteilung, $u->id, 'Anliegen vom Vorstand: ' . $betreff, [
            'titel'  => 'Anliegen vom Vorstand',
            'text'   => [$u->name . ' (Vorstand) hat ein Anliegen an deine Abteilung gerichtet. Bitte antworte direkt im Portal.'],
            'fakten' => $fakten,
            'kommentar' => mb_strimwidth($text, 0, 600, ' …'),
            'button' => ['Anliegen öffnen', $link],
        ]);
    }
    tsvp_redirect(['bereich' => 'anliegen', 'id' => $id, 'tsvp_msg' => 'anliegen_gesendet']);
}

function tsvp_action_anliegen_antwort($u)
{
    global $wpdb;
    $a = tsvp_get_anliegen(absint(tsvp_post('id')));
    if (!$a || !tsvp_kann_anliegen_antworten($u, $a)) {
        tsvp_redirect(['bereich' => 'anliegen', 'tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = ['bereich' => 'anliegen', 'id' => $a->id];
    $vorstand = tsvp_is_vorstand($u);
    $text   = sanitize_textarea_field(tsvp_post('text'));
    $intern = $vorstand && tsvp_post('intern') === '1' ? 1 : 0;
    $status = sanitize_key(tsvp_post('status'));
    $labels = tsvp_anliegen_status();

    // Neuer Status: Vorstand frei wählbar; Abteilungsleitung kann nur „erledigt“ setzen (z. B. hat sich erledigt).
    if ($vorstand) {
        $neu = isset($labels[$status]) ? $status : $a->status;
        if ($intern) {
            $neu = $a->status;   // interne Notizen ändern den Status nicht
        }
        if ($neu === 'neu' && $text !== '' && !$intern) {
            $neu = 'bearbeitung';
        }
    } else {
        $neu = tsvp_post('erledigt') === '1' ? 'erledigt' : ($a->status === 'rueckfrage' || in_array($a->status, ['erledigt', 'genehmigt', 'abgelehnt'], true) && $text !== '' ? 'bearbeitung' : $a->status);
    }
    $dateien = tsvp_store_uploads('anhaenge', 10);
    if ($dateien === null) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'upload']);
    }
    if ($text === '' && !$dateien && $neu === $a->status) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }

    $jetzt = tsvp_now();
    $wpdb->insert(tsvp_t('anliegen_beitraege'), [
        'anliegen_id' => $a->id,
        'benutzer_id' => $u->id,
        'text'        => $text,
        'intern'      => $intern,
        'status_alt'  => $neu !== $a->status ? $a->status : '',
        'status_neu'  => $neu !== $a->status ? $neu : '',
        'dateien'     => $dateien ? wp_json_encode($dateien) : null,
        'created_at'  => $jetzt,
    ]);
    $upd = ['status' => $neu, 'letzte_von' => $u->id, 'aktiv_am' => $jetzt];
    if (!$intern) {
        $upd += ['letzte_oeff_von' => $u->id, 'aktiv_oeff_am' => $jetzt];
    }
    if (in_array($neu, ['erledigt', 'genehmigt', 'abgelehnt'], true) && !in_array($a->status, ['erledigt', 'genehmigt', 'abgelehnt'], true)) {
        $upd['erledigt_am'] = $jetzt;
    }
    $wpdb->update(tsvp_t('anliegen'), $upd, ['id' => $a->id]);
    tsvp_anliegen_gelesen_setzen($u, $a->id);

    // Benachrichtigen
    $link   = tsvp_page_url($zurueck);
    $fakten = ['Betreff' => $a->betreff, 'Status' => $labels[$neu] . ($neu !== $a->status ? ' (vorher: ' . $labels[$a->status] . ')' : '')];
    if ($intern) {
        tsvp_mail_rolle('vorstand', null, $u->id, 'Interne Notiz zu: ' . $a->betreff, [
            'titel' => 'Interne Notiz zu einem Anliegen', 'text' => [$u->name . ' hat eine interne Notiz geschrieben (nur für den Vorstand sichtbar).'],
            'fakten' => $fakten, 'kommentar' => $text, 'button' => ['Anliegen öffnen', $link],
        ]);
    } elseif ($vorstand) {
        $autor = tsvp_get_benutzer($a->benutzer_id);
        $autor_vorstand = $autor && $autor->rolle === 'vorstand';
        if ($autor_vorstand && (int) $a->abteilung_id) {
            tsvp_mail_rolle('abteilungsleiter', (int) $a->abteilung_id, $u->id, 'Neue Nachricht vom Vorstand: ' . $a->betreff, [
                'titel' => $neu === 'rueckfrage' ? 'Rückfrage vom Vorstand' : 'Neue Nachricht vom Vorstand',
                'text'  => [$u->name . ' hat im Anliegen an deine Abteilung geschrieben. Bitte antworte direkt im Portal.'],
                'fakten' => $fakten, 'kommentar' => $text, 'button' => ['Anliegen öffnen', $link],
            ]);
        }
        if (!empty($a->person_email) && !$autor_vorstand) {
            tsvp_mail($a->person_email, 'Antwort vom Vorstand: ' . $a->betreff, [
                'titel'     => $neu === 'rueckfrage' ? 'Rückfrage vom Vorstand' : 'Antwort vom Vorstand',
                'name'      => strtok((string) $a->person, ' '),
                'text'      => [$u->name . ' hat auf dein Anliegen geantwortet.' . ($neu === 'rueckfrage' ? ' Bitte antworte direkt im Portal.' : '')],
                'fakten'    => $fakten,
                'kommentar' => $text,
                'button'    => ['Anliegen öffnen', $link],
                'ton'       => in_array($neu, ['genehmigt', 'erledigt'], true) ? 'ok' : ($neu === 'abgelehnt' ? 'warn' : 'info'),
            ]);
        }
        tsvp_mail_rolle('vorstand', null, $u->id, 'Vorstand hat geantwortet: ' . $a->betreff, [
            'titel' => 'Antwort auf ein Anliegen (zur Info)', 'text' => [$u->name . ' hat auf das Anliegen von ' . $a->person . ' geantwortet.'],
            'fakten' => $fakten, 'kommentar' => $text, 'button' => ['Anliegen öffnen', $link],
        ]);
    } else {
        tsvp_mail_rolle('vorstand', null, $u->id, 'Neue Antwort: ' . $a->betreff, [
            'titel'     => $neu === 'erledigt' && $a->status !== 'erledigt' ? 'Anliegen als erledigt markiert' : 'Neue Antwort auf ein Anliegen',
            'text'      => [$u->name . ' (' . tsvp_abteilung_name($u->abteilung_id) . ') hat im Anliegen geantwortet.'],
            'fakten'    => $fakten,
            'kommentar' => $text,
            'button'    => ['Anliegen öffnen', $link],
        ]);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => 'anliegen_antwort']);
}

function tsvp_action_anliegen_loeschen($u)
{
    global $wpdb;
    $a = tsvp_get_anliegen(absint(tsvp_post('id')));
    if (!$a || !tsvp_is_vorstand($u)) {
        tsvp_redirect(['bereich' => 'anliegen', 'tsvp_msg' => 'keine_rechte']);
    }
    foreach (tsvp_anliegen_dateien($a->dateien) as $d) {
        tsvp_delete_file($d['datei']);
    }
    foreach ($wpdb->get_results($wpdb->prepare('SELECT dateien FROM ' . tsvp_t('anliegen_beitraege') . ' WHERE anliegen_id = %d', $a->id)) as $b) {
        foreach (tsvp_anliegen_dateien($b->dateien) as $d) {
            tsvp_delete_file($d['datei']);
        }
    }
    $wpdb->delete(tsvp_t('anliegen_beitraege'), ['anliegen_id' => $a->id]);
    $wpdb->delete(tsvp_t('anliegen_gelesen'), ['anliegen_id' => $a->id]);
    $wpdb->delete(tsvp_t('anliegen'), ['id' => $a->id]);
    tsvp_redirect(['bereich' => 'anliegen', 'tsvp_msg' => 'geloescht']);
}

/* ------------------------------------------------------------------ */
/* Ansichten                                                           */
/* ------------------------------------------------------------------ */

function tsvp_anliegen_badge_klasse($status)
{
    return ['neu' => 'eingereicht', 'bearbeitung' => 'pruefung_al', 'rueckfrage' => 'rueckfrage', 'genehmigt' => 'freigegeben', 'erledigt' => 'ausgezahlt', 'abgelehnt' => 'abgelehnt'][$status] ?? 'eingereicht';
}

function tsvp_anliegen_badge($status)
{
    $l = tsvp_anliegen_status();
    return '<span class="tsvp-badge tsvp-badge--' . esc_attr(tsvp_anliegen_badge_klasse($status)) . '">' . esc_html($l[$status] ?? $status) . '</span>';
}

function tsvp_view_anliegen($u)
{
    if (!tsvp_darf_anliegen($u)) {
        tsvp_empty('Kein Zugriff', 'Anliegen gibt es nur für Abteilungsleitungen und den Vorstand.');
        return;
    }
    if (!empty($_GET['neu'])) {
        tsvp_view_anliegen_neu($u);
        return;
    }
    $id = absint($_GET['id'] ?? 0);
    if ($id) {
        tsvp_view_anliegen_detail($u, $id);
        return;
    }
    tsvp_view_anliegen_liste($u);
}

function tsvp_view_anliegen_liste($u)
{
    global $wpdb;
    $filter = isset($_GET['filter']) ? sanitize_key($_GET['filter']) : 'offen';
    $art    = isset($_GET['art'], tsvp_anliegen_arten()[$_GET['art']]) ? sanitize_key($_GET['art']) : '';
    $where  = tsvp_anliegen_scope_sql($u);
    if ($filter === 'offen') {
        $where .= " AND x.status IN ('neu','bearbeitung','rueckfrage')";
    } elseif ($filter === 'erledigt') {
        $where .= " AND x.status IN ('erledigt','genehmigt','abgelehnt')";
    } elseif ($filter === 'meine' && !tsvp_is_vorstand($u)) {
        $where .= $wpdb->prepare(' AND x.benutzer_id = %d', $u->id);
    } elseif ($filter === 'andere' && !tsvp_is_vorstand($u)) {
        $where .= $wpdb->prepare(' AND x.oeffentlich = 1 AND x.benutzer_id <> %d AND (x.abteilung_id = 0 OR x.abteilung_id <> %d)', $u->id, (int) $u->abteilung_id);
    }
    if ($art) {
        $where .= $wpdb->prepare(' AND x.art = %s', $art);
    }
    $rows = $wpdb->get_results(
        'SELECT x.*, b.name AS person, (SELECT COUNT(*) FROM ' . tsvp_t('anliegen_beitraege') . ' c WHERE c.anliegen_id = x.id' . (tsvp_is_vorstand($u) ? '' : ' AND c.intern = 0') . ') AS antworten, '
        . tsvp_anliegen_ungelesen_sql($u) . ' AS ungelesen
         FROM ' . tsvp_t('anliegen') . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = x.benutzer_id
         LEFT JOIN ' . tsvp_t('anliegen_gelesen') . ' g ON g.anliegen_id = x.id AND g.benutzer_id = ' . (int) $u->id . '
         WHERE ' . $where . "
         ORDER BY FIELD(x.status,'neu','rueckfrage','bearbeitung','genehmigt','abgelehnt','erledigt'), x.aktiv_am DESC LIMIT 300"
    );
    $chips = ['offen' => 'Offen', 'erledigt' => 'Erledigt', 'alle' => 'Alle'];
    if (!tsvp_is_vorstand($u)) {
        $chips += ['meine' => 'Von mir', 'andere' => 'Anderer Abteilungen'];
    }
    $heute = current_time('Y-m-d');
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Anliegen</h2><p class="tsvp-muted"><?php echo tsvp_is_vorstand($u)
            ? 'Fragen, Anträge und ToDos der Abteilungsleitungen an den Vorstand.'
            : 'Fragen, Anträge und ToDos an den Vorstand – mit Antworten und Verlauf an einem Ort.'; ?></p></div>
        <?php if (!tsvp_in_ansicht($u) && $rows) : ?>
            <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'anliegen', 'neu' => 1]); ?>">+ Neues Anliegen</a></div>
        <?php endif; ?>
    </div>
    <div class="tsvp-anl-filter">
        <div class="tsvp-chips">
            <?php foreach ($chips as $k => $l) : ?>
                <a class="<?php echo $filter === $k ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(array_filter(['bereich' => 'anliegen', 'filter' => $k, 'art' => $art])); ?>"><?php echo esc_html($l); ?></a>
            <?php endforeach; ?>
        </div>
        <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-anl-art">
            <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
            <input type="hidden" name="bereich" value="anliegen"><input type="hidden" name="filter" value="<?php echo esc_attr($filter); ?>">
            <select name="art" onchange="this.form.submit()" aria-label="Art">
                <option value="">Alle Arten</option>
                <?php foreach (tsvp_anliegen_arten() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($art, $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if (!$rows) : ?>
        <div class="tsvp-empty tsvp-anl-leer">
            <strong><?php echo $filter === 'offen' ? 'Keine offenen Anliegen' : 'Keine Anliegen'; ?></strong>
            <p><?php echo tsvp_is_vorstand($u)
                ? 'Hier erscheinen Fragen, Anträge und ToDos der Abteilungsleitungen – oder du legst selbst eins an, z. B. ein ToDo für den Vorstand oder eine Frage an eine Abteilung.'
                : 'Stell dem Vorstand eine Frage, einen Antrag oder ein ToDo – Antworten und Verlauf bleiben hier an einem Ort.'; ?></p>
            <?php if (!tsvp_in_ansicht($u)) : ?>
                <a class="tsvp-btn tsvp-btn--primary tsvp-anl-leer__btn" href="<?php echo tsvp_link(['bereich' => 'anliegen', 'neu' => 1]); ?>">+ Neues Anliegen</a>
            <?php endif; ?>
        </div>
        <?php return;
    endif; ?>
    <ul class="tsvp-list tsvp-anl-liste">
        <?php foreach ($rows as $r) :
            $ueberfaellig = $r->frist && $r->frist < $heute && in_array($r->status, tsvp_anliegen_offen_status(), true);
            $teile = [($r->abteilung_id ? tsvp_abteilung_name($r->abteilung_id) : 'Gesamtverein') . ' · ' . $r->person, tsvp_datum_utc($r->created_at, 'd.m.Y')];
            if ((int) $r->antworten) {
                $teile[] = (int) $r->antworten . ((int) $r->antworten === 1 ? ' Antwort' : ' Antworten');
            }
            if ($r->betrag) {
                $teile[] = tsvp_money($r->betrag);
            } ?>
            <li class="<?php echo (int) $r->ungelesen ? 'is-ungelesen' : ''; ?>"><a href="<?php echo tsvp_link(['bereich' => 'anliegen', 'id' => $r->id]); ?>">
                <span class="tsvp-tag tsvp-tag--anl-<?php echo esc_attr($r->art); ?>"><?php echo esc_html(tsvp_anliegen_arten()[$r->art] ?? $r->art); ?></span>
                <span class="tsvp-list__main"><strong><?php if ((int) $r->ungelesen) : ?><i class="tsvp-punkt" title="Neu für dich"></i><?php endif; ?><?php echo esc_html($r->betreff); ?><?php if ((int) $r->oeffentlich) : ?> <span class="tsvp-anl-alle" title="Für alle Abteilungsleitungen sichtbar">👥</span><?php endif; ?></strong>
                    <small><?php echo esc_html(implode(' · ', $teile)); ?><?php if ($r->frist) : ?> · <span class="<?php echo $ueberfaellig ? 'tsvp-anl-ueber' : ''; ?>">bis <?php echo esc_html(tsvp_datum($r->frist)); ?><?php echo $ueberfaellig ? ' – überfällig' : ''; ?></span><?php endif; ?></small></span>
                <span class="tsvp-list__end"><?php echo tsvp_anliegen_badge($r->status); ?></span>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function tsvp_view_anliegen_neu($u)
{
    $vorstand = tsvp_is_vorstand($u);
    tsvp_back('Anliegen', ['bereich' => 'anliegen']);
    ?>
    <div class="tsvp-pagehead"><div><h2>Neues Anliegen</h2><p class="tsvp-muted"><?php echo $vorstand
        ? 'Für den Vorstand – z. B. ein ToDo. Richtest du es an eine Abteilung, bekommt deren Leitung eine E-Mail und kann antworten.'
        : 'Geht an den Vorstand. Alle Vorstandsmitglieder bekommen eine E-Mail, die Antwort kommt hier im Portal.'; ?></p></div></div>
    <form method="post" class="tsvp-card tsvp-form" enctype="multipart/form-data">
        <?php tsvp_form_fields('anliegen_speichern'); ?>
        <div class="tsvp-grid">
            <label>Art<select name="art" required data-anl-art>
                <?php foreach (tsvp_anliegen_arten() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($l); ?></option><?php endforeach; ?>
            </select></label>
            <label>Erledigen bis <small>optional</small><input type="date" name="frist" min="<?php echo esc_attr(current_time('Y-m-d')); ?>"></label>
        </div>
        <?php if ($vorstand) : ?>
            <label>An Abteilung <small>optional</small><select name="abteilung_id">
                <option value="0">– keine, nur Vorstand –</option>
                <?php foreach (tsvp_abteilungen() as $aid => $aname) : ?><option value="<?php echo (int) $aid; ?>"><?php echo esc_html($aname); ?></option><?php endforeach; ?>
            </select></label>
        <?php endif; ?>
        <label>Betreff<input type="text" name="betreff" maxlength="190" required placeholder="z. B. Neue Bälle für die Jugend"></label>
        <label>Beschreibung<textarea name="text" rows="6" required placeholder="Worum geht es? Was brauchst du vom Vorstand?"></textarea></label>
        <label data-anl-betrag hidden>Betrag (€) <small>optional, z. B. bei Anschaffungen</small><input type="text" name="betrag" inputmode="decimal" placeholder="0,00"></label>
        <label>Anhänge <small>optional – bis zu 10 Dateien (PDF, Fotos, Office), je max. 20 MB</small><input type="file" name="anhaenge[]" multiple accept=".pdf,image/*,.doc,.docx,.xls,.xlsx"></label>
        <fieldset class="tsvp-fieldset">
            <legend>Wer darf das Anliegen sehen?</legend>
            <label class="tsvp-check"><input type="radio" name="oeffentlich" value="0" checked> <?php echo $vorstand ? 'Nur der Vorstand (und ggf. die gewählte Abteilung)' : 'Nur der Vorstand (und die Leitung meiner Abteilung)'; ?></label>
            <label class="tsvp-check"><input type="radio" name="oeffentlich" value="1"> Auch alle anderen Abteilungsleitungen <small class="tsvp-muted">– sie können es lesen, aber nicht antworten</small></label>
        </fieldset>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary"><?php echo $vorstand ? 'Anliegen anlegen' : 'An den Vorstand senden'; ?></button></div>
    </form>
    <?php
}

function tsvp_anliegen_dateiliste($aid, $bid, $dateien)
{
    if (!$dateien) {
        return;
    }
    echo '<ul class="tsvp-anl-dateien">';
    foreach ($dateien as $n => $d) {
        echo '<li><a href="' . tsvp_anliegen_datei_url($aid, $bid, $n) . '" target="_blank" rel="noopener">📎 ' . esc_html($d['name']) . '</a></li>';
    }
    echo '</ul>';
}

function tsvp_view_anliegen_detail($u, $id)
{
    global $wpdb;
    $a = tsvp_get_anliegen($id);
    tsvp_back('Anliegen', ['bereich' => 'anliegen']);
    if (!tsvp_kann_anliegen_sehen($u, $a)) {
        tsvp_empty('Nicht gefunden', 'Dieses Anliegen gibt es nicht oder du darfst es nicht sehen.');
        return;
    }
    $vorstand = tsvp_is_vorstand($u);
    $antworten = tsvp_kann_anliegen_antworten($u, $a);
    if (!tsvp_in_ansicht($u)) {
        tsvp_anliegen_gelesen_setzen($u, $a->id);
    }
    $beitraege = $wpdb->get_results($wpdb->prepare(
        'SELECT c.*, b.name AS person, b.rolle AS person_rolle FROM ' . tsvp_t('anliegen_beitraege') . ' c LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = c.benutzer_id
         WHERE c.anliegen_id = %d' . ($vorstand ? '' : ' AND c.intern = 0') . ' ORDER BY c.created_at ASC, c.id ASC',
        $a->id
    ));
    $labels = tsvp_anliegen_status();
    $heute  = current_time('Y-m-d');
    $offen  = in_array($a->status, tsvp_anliegen_offen_status(), true);
    ?>
    <div class="tsvp-pagehead">
        <div><h2><?php echo esc_html($a->betreff); ?></h2>
            <p class="tsvp-muted"><?php echo esc_html((tsvp_anliegen_arten()[$a->art] ?? $a->art) . ' von ' . $a->person . ' · ' . ($a->abteilung_id ? tsvp_abteilung_name($a->abteilung_id) : 'Gesamtverein')); ?></p></div>
        <div class="tsvp-pagehead__actions"><?php echo tsvp_anliegen_badge($a->status); ?></div>
    </div>

    <div class="tsvp-card">
        <dl class="tsvp-meta tsvp-anl-meta">
            <div><dt>Gestellt am</dt><dd><?php echo esc_html(tsvp_datum_utc($a->created_at, 'd.m.Y, H:i') . ' Uhr'); ?></dd></div>
            <?php if ($a->betrag) : ?><div><dt>Betrag</dt><dd><?php echo esc_html(tsvp_money($a->betrag)); ?></dd></div><?php endif; ?>
            <?php if ($a->frist) : ?><div><dt>Erledigen bis</dt><dd class="<?php echo $offen && $a->frist < $heute ? 'tsvp-anl-ueber' : ''; ?>"><?php echo esc_html(tsvp_datum($a->frist)); ?><?php echo $offen && $a->frist < $heute ? ' – überfällig' : ''; ?></dd></div><?php endif; ?>
            <div><dt>Sichtbar für</dt><dd><?php echo (int) $a->oeffentlich ? 'Vorstand und alle Abteilungsleitungen' : ((int) $a->abteilung_id ? 'Vorstand und Abteilung ' . esc_html(tsvp_abteilung_name($a->abteilung_id)) : 'nur Vorstand'); ?></dd></div>
        </dl>
        <div class="tsvp-anl-text"><?php echo nl2br(esc_html($a->text)); ?></div>
        <?php tsvp_anliegen_dateiliste($a->id, 0, tsvp_anliegen_dateien($a->dateien)); ?>
    </div>

    <?php if ($beitraege) : ?>
        <h3 class="tsvp-anl-verlauf-titel">Verlauf</h3>
        <ol class="tsvp-anl-verlauf">
            <?php foreach ($beitraege as $b) :
                $vom_vorstand = $b->person_rolle === 'vorstand';
                $klasse = (int) $b->intern ? 'is-intern' : ($vom_vorstand ? 'is-vorstand' : 'is-abteilung'); ?>
                <li class="tsvp-anl-beitrag <?php echo esc_attr($klasse); ?>">
                    <div class="tsvp-anl-beitrag__kopf">
                        <strong><?php echo esc_html($b->person ?: 'Gelöschte Person'); ?></strong>
                        <span><?php echo $vom_vorstand ? 'Vorstand' : 'Abteilungsleitung'; ?> · <?php echo esc_html(tsvp_datum_utc($b->created_at, 'd.m.Y, H:i')); ?></span>
                        <?php if ((int) $b->intern) : ?><span class="tsvp-anl-intern">Interne Notiz – nur Vorstand</span><?php endif; ?>
                    </div>
                    <?php if ($b->status_neu !== '') : ?>
                        <div class="tsvp-anl-statuswechsel">Status: <?php echo esc_html($labels[$b->status_alt] ?? $b->status_alt); ?> → <?php echo tsvp_anliegen_badge($b->status_neu); ?></div>
                    <?php endif; ?>
                    <?php if ($b->text !== '') : ?><div class="tsvp-anl-beitrag__text"><?php echo nl2br(esc_html($b->text)); ?></div><?php endif; ?>
                    <?php tsvp_anliegen_dateiliste($a->id, $b->id, tsvp_anliegen_dateien($b->dateien)); ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>

    <?php if ($antworten && !tsvp_in_ansicht($u)) : ?>
        <form method="post" class="tsvp-card tsvp-form tsvp-anl-antwort" enctype="multipart/form-data">
            <?php tsvp_form_fields('anliegen_antwort'); ?>
            <input type="hidden" name="id" value="<?php echo (int) $a->id; ?>">
            <h3><?php echo $vorstand ? 'Antworten' : ($a->status === 'rueckfrage' ? 'Rückfrage beantworten' : 'Nachricht an den Vorstand'); ?></h3>
            <label>Nachricht<textarea name="text" rows="4" placeholder="<?php echo $vorstand ? 'Antwort an ' . esc_attr($a->person) : 'Deine Nachricht'; ?>"></textarea></label>
            <label>Anhänge <small>optional</small><input type="file" name="anhaenge[]" multiple accept=".pdf,image/*,.doc,.docx,.xls,.xlsx"></label>
            <?php if ($vorstand) : ?>
                <div class="tsvp-grid">
                    <label>Status<select name="status">
                        <?php foreach ($labels as $k => $l) : if ($k === 'neu' && $a->status !== 'neu') { continue; } ?>
                            <option value="<?php echo esc_attr($k); ?>"<?php selected($a->status === 'neu' ? 'bearbeitung' : $a->status, $k); ?>><?php echo esc_html($l); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label class="tsvp-check tsvp-anl-internwahl"><input type="checkbox" name="intern" value="1"> Interne Notiz (nur für den Vorstand, ändert den Status nicht)</label>
                </div>
            <?php elseif ($offen) : ?>
                <label class="tsvp-check"><input type="checkbox" name="erledigt" value="1"> Mein Anliegen hat sich erledigt</label>
            <?php endif; ?>
            <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Senden</button></div>
        </form>
    <?php elseif (!$antworten) : ?>
        <p class="tsvp-muted tsvp-small">Dieses Anliegen einer anderen Abteilung wurde für alle Abteilungsleitungen freigegeben – du kannst es lesen, aber nicht antworten.</p>
    <?php endif; ?>

    <?php if ($vorstand && !tsvp_in_ansicht($u)) : ?>
        <form method="post" class="tsvp-form tsvp-form--inline tsvp-anl-loeschen" onsubmit="return confirm('Anliegen mit allen Antworten und Anhängen löschen?');">
            <?php tsvp_form_fields('anliegen_loeschen'); ?>
            <input type="hidden" name="id" value="<?php echo (int) $a->id; ?>">
            <button class="tsvp-btn tsvp-btn--danger tsvp-btn--sm tsvp-btn--ghost">Anliegen löschen</button>
        </form>
    <?php endif; ?>
    <?php
}

/** Startseite: offene Anliegen bzw. neue Antworten. */
function tsvp_anliegen_startliste($u)
{
    global $wpdb;
    if (!tsvp_darf_anliegen($u)) {
        return [];
    }
    $where = tsvp_anliegen_scope_sql($u);
    if (tsvp_is_vorstand($u)) {
        $where .= " AND (x.status IN ('neu','bearbeitung') OR " . tsvp_anliegen_ungelesen_sql($u) . ')';
    } else {
        $where .= $wpdb->prepare(' AND (x.benutzer_id = %d OR (x.abteilung_id > 0 AND x.abteilung_id = %d))', $u->id, (int) $u->abteilung_id)
            . " AND (x.status = 'rueckfrage' OR " . tsvp_anliegen_ungelesen_sql($u) . ')';
    }
    return $wpdb->get_results(
        'SELECT x.*, b.name AS person, ' . tsvp_anliegen_ungelesen_sql($u) . ' AS ungelesen FROM ' . tsvp_t('anliegen') . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = x.benutzer_id
         LEFT JOIN ' . tsvp_t('anliegen_gelesen') . ' g ON g.anliegen_id = x.id AND g.benutzer_id = ' . (int) $u->id . '
         WHERE ' . $where . " ORDER BY FIELD(x.status,'neu','rueckfrage','bearbeitung'), x.aktiv_am DESC LIMIT 20"
    );
}
