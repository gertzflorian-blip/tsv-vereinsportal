<?php
/**
 * ToDo's des Vorstands: eigene Aufgabenliste mit Zuständigkeit, Priorität, Fälligkeit und Verlauf.
 * Zusätzlich erscheinen die offenen Anliegen der Art „ToDo“ aus den Abteilungen in der Liste.
 * Nur für die Rolle Vorstand; alle Vorstandsmitglieder sehen alle Aufgaben.
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_todo_prios()
{
    return ['hoch' => 'Hoch', 'normal' => 'Normal', 'niedrig' => 'Niedrig'];
}

function tsvp_todo_status()
{
    return ['offen' => 'Offen', 'arbeit' => 'In Arbeit', 'erledigt' => 'Erledigt'];
}

function tsvp_darf_todos($u)
{
    return $u && tsvp_is_vorstand($u) && !tsvp_in_ansicht($u);
}

/** Aktive Vorstandsmitglieder (für „Zuständig“). */
function tsvp_vorstand_personen()
{
    global $wpdb;
    return $wpdb->get_results('SELECT id, name, email, funktion FROM ' . tsvp_t('benutzer') . " WHERE rolle = 'vorstand' AND aktiv = 1 AND funktionskonto = 0 ORDER BY name");
}

function tsvp_get_todo($id)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare(
        'SELECT t.*, z.name AS zustaendig, z.email AS zustaendig_email, e.name AS ersteller, e.email AS ersteller_email
           FROM ' . tsvp_t('todos') . ' t
           LEFT JOIN ' . tsvp_t('benutzer') . ' z ON z.id = t.zustaendig_id
           LEFT JOIN ' . tsvp_t('benutzer') . ' e ON e.id = t.erstellt_von
          WHERE t.id = %d',
        $id
    ));
}

/** Geschäftsführung sieht alle ToDos (Startseite, rote Zahl); sonst nur die eigenen. */
function tsvp_todo_alle($u)
{
    return ($u->funktion ?? '') === 'geschaeftsfuehrer';
}

/** SQL-Bedingung „zuständig“ (leer bei Geschäftsführung = alle). */
function tsvp_todo_wer_sql($u, $spalte = 'zustaendig_id')
{
    global $wpdb;
    return tsvp_todo_alle($u) ? '1=1' : $wpdb->prepare($spalte . ' = %d', $u->id);
}

/** Anzahl offener ToDos von $u, die heute oder in den nächsten 2 Tagen fällig bzw. überfällig sind, plus angeforderte Führungszeugnis-Bestätigungen (für den Menüzähler). */
function tsvp_todos_dringend_anzahl($u)
{
    global $wpdb;
    if (!tsvp_darf_todos($u)) {
        return 0;
    }
    return (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM ' . tsvp_t('todos') . ' WHERE ' . tsvp_todo_wer_sql($u) . " AND status <> 'erledigt' AND ((faellig IS NOT NULL AND faellig <= %s) OR fz_person > 0)",
        date('Y-m-d', strtotime(current_time('Y-m-d') . ' +2 days'))
    ));
}

function tsvp_todo_link($id)
{
    return tsvp_link(['bereich' => 'todos', 'id' => (int) $id]);
}

/* ------------------------------------------------------------------ */
/* Aktionen                                                            */
/* ------------------------------------------------------------------ */

function tsvp_todo_mail_zugewiesen($t, $von)
{
    if (empty($t->zustaendig_email) || (int) $t->zustaendig_id === (int) $von->id) {
        return;
    }
    tsvp_mail($t->zustaendig_email, 'Neues ToDo für dich: ' . $t->titel, [
        'titel'     => 'Neues ToDo für dich',
        'name'      => strtok((string) $t->zustaendig, ' '),
        'text'      => [$von->name . ' hat dir ein ToDo zugewiesen.'],
        'fakten'    => ['Aufgabe' => $t->titel, 'Priorität' => tsvp_todo_prios()[$t->prio] ?? '', 'Fällig bis' => $t->faellig ? tsvp_datum($t->faellig) : ''],
        'kommentar' => $t->text,
        'button'    => ['ToDo öffnen', tsvp_page_url(['bereich' => 'todos', 'id' => $t->id])],
    ]);
}

function tsvp_action_todo_speichern($u)
{
    global $wpdb;
    if (!tsvp_darf_todos($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $id      = absint(tsvp_post('id'));
    $alt     = $id ? tsvp_get_todo($id) : null;
    $zurueck = ['bereich' => 'todos'] + ($id ? ['id' => $id, 'bearbeiten' => 1] : ['neu' => 1]);
    if ($id && !$alt) {
        tsvp_redirect(['bereich' => 'todos', 'tsvp_msg' => 'keine_rechte']);
    }
    $titel   = mb_substr(sanitize_text_field(tsvp_post('titel')), 0, 190);
    $text    = sanitize_textarea_field(tsvp_post('text'));
    $prio    = sanitize_key(tsvp_post('prio'));
    $faellig = sanitize_text_field(tsvp_post('faellig'));
    $zust    = absint(tsvp_post('zustaendig_id'));
    if ($titel === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if ($faellig !== '' && !tsvp_ist_datum($faellig)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'datum']);
    }
    $erlaubt = array_map('intval', wp_list_pluck(tsvp_vorstand_personen(), 'id'));
    if (!in_array($zust, $erlaubt, true)) {
        $zust = (int) $u->id;
    }
    $daten = [
        'titel'         => $titel,
        'text'          => $text,
        'prio'          => isset(tsvp_todo_prios()[$prio]) ? $prio : 'normal',
        'faellig'       => $faellig !== '' ? $faellig : null,
        'zustaendig_id' => $zust,
    ];
    $jetzt = tsvp_now();
    if ($alt) {
        // Neue Fälligkeit → Erinnerung wieder scharf schalten
        if ((string) $alt->faellig !== (string) $daten['faellig']) {
            $daten['erinnert'] = '';
        }
        $wpdb->update(tsvp_t('todos'), $daten + ['geaendert_am' => $jetzt], ['id' => $id]);
        $aenderung = [];
        if ((int) $alt->zustaendig_id !== $zust) {
            $neu_z = tsvp_get_benutzer($zust);
            $aenderung[] = 'Zuständig: ' . ($neu_z ? $neu_z->name : '–');
        }
        if ((string) $alt->faellig !== (string) $daten['faellig']) {
            $aenderung[] = 'Fällig bis: ' . ($daten['faellig'] ? tsvp_datum($daten['faellig']) : 'ohne');
        }
        if ($alt->prio !== $daten['prio']) {
            $aenderung[] = 'Priorität: ' . tsvp_todo_prios()[$daten['prio']];
        }
        if ($aenderung) {
            $wpdb->insert(tsvp_t('todo_beitraege'), ['todo_id' => $id, 'benutzer_id' => $u->id, 'text' => '', 'info' => implode(' · ', $aenderung), 'created_at' => $jetzt]);
        }
        if ((int) $alt->zustaendig_id !== $zust) {
            tsvp_todo_mail_zugewiesen(tsvp_get_todo($id), $u);
        }
    } else {
        $wpdb->insert(tsvp_t('todos'), $daten + ['status' => 'offen', 'erstellt_von' => $u->id, 'erinnert' => '', 'created_at' => $jetzt, 'geaendert_am' => $jetzt]);
        $id = (int) $wpdb->insert_id;
        tsvp_todo_mail_zugewiesen(tsvp_get_todo($id), $u);
    }
    tsvp_redirect(['bereich' => 'todos', 'id' => $id, 'tsvp_msg' => 'gespeichert']);
}

/** Kommentar und/oder Statuswechsel. Auch für den Schnell-Haken in der Liste (nur status). */
function tsvp_action_todo_beitrag($u)
{
    global $wpdb;
    $t = tsvp_get_todo(absint(tsvp_post('id')));
    if (!tsvp_darf_todos($u) || !$t) {
        tsvp_redirect(['bereich' => 'todos', 'tsvp_msg' => 'keine_rechte']);
    }
    $liste   = tsvp_post('von') === 'liste';
    $zurueck = $liste ? array_filter(['bereich' => 'todos', 'filter' => sanitize_key(tsvp_post('filter'))]) : ['bereich' => 'todos', 'id' => $t->id];
    $text    = sanitize_textarea_field(tsvp_post('text'));
    $status  = sanitize_key(tsvp_post('status'));
    $neu     = isset(tsvp_todo_status()[$status]) ? $status : $t->status;
    if ($text === '' && $neu === $t->status) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    $jetzt = tsvp_now();
    $wpdb->insert(tsvp_t('todo_beitraege'), [
        'todo_id'     => $t->id,
        'benutzer_id' => $u->id,
        'text'        => $text,
        'info'        => $neu !== $t->status ? 'Status: ' . tsvp_todo_status()[$t->status] . ' → ' . tsvp_todo_status()[$neu] : '',
        'created_at'  => $jetzt,
    ]);
    $upd = ['status' => $neu, 'geaendert_am' => $jetzt];
    if ($neu === 'erledigt' && $t->status !== 'erledigt') {
        $upd['erledigt_am'] = $jetzt;
    } elseif ($neu !== 'erledigt') {
        $upd['erledigt_am'] = null;
    }
    $wpdb->update(tsvp_t('todos'), $upd, ['id' => $t->id]);

    // Zuständige Person und Ersteller informieren (nicht sich selbst)
    $an = [];
    foreach ([[$t->zustaendig_id, $t->zustaendig_email], [$t->erstellt_von, $t->ersteller_email]] as $x) {
        if ($x[1] && (int) $x[0] !== (int) $u->id) {
            $an[strtolower($x[1])] = true;
        }
    }
    foreach (array_keys($an) as $mail) {
        tsvp_mail($mail, ($neu === 'erledigt' && $t->status !== 'erledigt' ? 'Erledigt: ' : 'Neues zum ToDo: ') . $t->titel, [
            'titel'     => $neu === 'erledigt' && $t->status !== 'erledigt' ? 'ToDo erledigt' : 'Neues zum ToDo',
            'text'      => [$u->name . ($text !== '' ? ' hat einen Kommentar geschrieben.' : ' hat den Status geändert.')],
            'fakten'    => ['Aufgabe' => $t->titel, 'Status' => tsvp_todo_status()[$neu]],
            'kommentar' => $text,
            'button'    => ['ToDo öffnen', tsvp_page_url(['bereich' => 'todos', 'id' => $t->id])],
            'ton'       => $neu === 'erledigt' ? 'ok' : 'info',
        ]);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => $neu === 'erledigt' && $t->status !== 'erledigt' ? 'todo_erledigt' : 'anliegen_antwort']);
}

function tsvp_action_todo_loeschen($u)
{
    global $wpdb;
    $t = tsvp_get_todo(absint(tsvp_post('id')));
    if (!tsvp_darf_todos($u) || !$t) {
        tsvp_redirect(['bereich' => 'todos', 'tsvp_msg' => 'keine_rechte']);
    }
    $wpdb->delete(tsvp_t('todo_beitraege'), ['todo_id' => $t->id]);
    $wpdb->delete(tsvp_t('todos'), ['id' => $t->id]);
    tsvp_redirect(['bereich' => 'todos', 'tsvp_msg' => 'geloescht']);
}

/* ------------------------------------------------------------------ */
/* Erinnerung (täglich)                                                */
/* ------------------------------------------------------------------ */

add_action('init', function () {
    if (!wp_next_scheduled('tsvp_todo_erinnerung')) {
        $start = new DateTime('tomorrow 07:15', wp_timezone());
        wp_schedule_event($start->getTimestamp(), 'daily', 'tsvp_todo_erinnerung');
    }
});
add_action('tsvp_todo_erinnerung', 'tsvp_todo_erinnerung_senden');

/** 2 Tage vor Fälligkeit („bald“) und am Tag nach Fälligkeit („ueber“) je einmal erinnern. */
function tsvp_todo_erinnerung_senden()
{
    global $wpdb;
    $heute = current_time('Y-m-d');
    $bald  = date('Y-m-d', strtotime($heute . ' +2 days'));
    $rows  = $wpdb->get_results($wpdb->prepare(
        'SELECT t.*, z.name AS zustaendig, z.email AS zustaendig_email FROM ' . tsvp_t('todos') . ' t
           LEFT JOIN ' . tsvp_t('benutzer') . " z ON z.id = t.zustaendig_id
          WHERE t.status <> 'erledigt' AND t.faellig IS NOT NULL AND t.faellig <= %s",
        $bald
    ));
    $n = 0;
    foreach ($rows as $t) {
        $stufe = $t->faellig < $heute ? 'ueber' : 'bald';
        if ((string) $t->erinnert === $stufe || ((string) $t->erinnert === 'ueber') || empty($t->zustaendig_email)) {
            continue;
        }
        $ueber = $stufe === 'ueber';
        tsvp_mail($t->zustaendig_email, ($ueber ? 'Überfällig: ' : 'Bald fällig: ') . $t->titel, [
            'titel'  => $ueber ? 'ToDo ist überfällig' : 'ToDo ist bald fällig',
            'name'   => strtok((string) $t->zustaendig, ' '),
            'text'   => [$ueber ? 'dieses ToDo ist überfällig. Bitte erledige es oder trage ein neues Datum ein.' : 'kleine Erinnerung: Dieses ToDo ist bald fällig.'],
            'fakten' => ['Aufgabe' => $t->titel, 'Fällig bis' => tsvp_datum($t->faellig), 'Priorität' => tsvp_todo_prios()[$t->prio] ?? ''],
            'button' => ['ToDo öffnen', tsvp_page_url(['bereich' => 'todos', 'id' => $t->id])],
            'ton'    => $ueber ? 'warn' : 'info',
        ]);
        $wpdb->update(tsvp_t('todos'), ['erinnert' => $stufe], ['id' => $t->id]);
        $n++;
    }
    return $n;
}

/* ------------------------------------------------------------------ */
/* Ansichten                                                           */
/* ------------------------------------------------------------------ */

function tsvp_todo_badge($status)
{
    $k = ['offen' => 'eingereicht', 'arbeit' => 'pruefung_al', 'erledigt' => 'ausgezahlt'][$status] ?? 'eingereicht';
    return '<span class="tsvp-badge tsvp-badge--' . $k . '">' . esc_html(tsvp_todo_status()[$status] ?? $status) . '</span>';
}

function tsvp_todo_prio_tag($prio)
{
    return '<span class="tsvp-prio tsvp-prio--' . esc_attr($prio) . '">' . esc_html(tsvp_todo_prios()[$prio] ?? $prio) . '</span>';
}

function tsvp_todo_faellig_text($faellig, $erledigt)
{
    if (!$faellig) {
        return '';
    }
    $heute = current_time('Y-m-d');
    $tage  = (int) floor((strtotime($faellig) - strtotime($heute)) / DAY_IN_SECONDS);
    $klasse = '';
    if (!$erledigt && $tage < 0) {
        $klasse = 'tsvp-anl-ueber';
        $txt = 'überfällig seit ' . tsvp_datum($faellig);
    } elseif (!$erledigt && $tage === 0) {
        $klasse = 'tsvp-todo-heute';
        $txt = 'heute fällig';
    } elseif (!$erledigt && $tage === 1) {
        $klasse = 'tsvp-todo-heute';
        $txt = 'morgen fällig';
    } else {
        $txt = 'bis ' . tsvp_datum($faellig);
    }
    return '<span class="' . $klasse . '">' . esc_html($txt) . '</span>';
}

function tsvp_view_todos($u)
{
    if (!tsvp_darf_todos($u)) {
        tsvp_empty('Kein Zugriff', 'Die ToDo-Liste gibt es nur für den Vorstand.');
        return;
    }
    if (!empty($_GET['neu'])) {
        tsvp_view_todo_form($u, null);
        return;
    }
    $id = absint($_GET['id'] ?? 0);
    if ($id) {
        $t = tsvp_get_todo($id);
        if (!$t) {
            tsvp_back("ToDo's", ['bereich' => 'todos']);
            tsvp_empty('Nicht gefunden', 'Dieses ToDo gibt es nicht mehr.');
            return;
        }
        if (!empty($_GET['bearbeiten'])) {
            tsvp_view_todo_form($u, $t);
            return;
        }
        tsvp_view_todo_detail($u, $t);
        return;
    }
    tsvp_view_todo_liste($u);
}

function tsvp_view_todo_liste($u)
{
    global $wpdb;
    // Geschäftsführung startet mit „Alle offenen“, alle anderen mit „Meine“
    $standard = ($u->funktion ?? '') === 'geschaeftsfuehrer' ? 'offen' : 'meine';
    $filter = isset($_GET['filter']) ? sanitize_key($_GET['filter']) : $standard;
    if (!in_array($filter, ['meine', 'offen', 'erledigt'], true)) {
        $filter = $standard;
    }
    $where = $filter === 'erledigt' ? "t.status = 'erledigt'" : "t.status <> 'erledigt'";
    if ($filter === 'meine') {
        $where .= $wpdb->prepare(' AND t.zustaendig_id = %d', $u->id);
    }
    $rows = $wpdb->get_results(
        'SELECT t.*, z.name AS zustaendig, (SELECT COUNT(*) FROM ' . tsvp_t('todo_beitraege') . ' c WHERE c.todo_id = t.id AND c.text <> \'\') AS kommentare
           FROM ' . tsvp_t('todos') . ' t LEFT JOIN ' . tsvp_t('benutzer') . ' z ON z.id = t.zustaendig_id
          WHERE ' . $where . ($filter === 'erledigt'
            ? ' ORDER BY t.erledigt_am DESC LIMIT 200'
            : " ORDER BY (t.faellig IS NULL), t.faellig ASC, FIELD(t.prio,'hoch','normal','niedrig'), t.created_at ASC LIMIT 300")
    );
    // ToDos aus den Anliegen der Abteilungen (offen) – nur bei „Meine“/„Alle offen“
    $anl = $filter === 'erledigt' ? [] : $wpdb->get_results(
        'SELECT x.*, b.name AS person FROM ' . tsvp_t('anliegen') . " x LEFT JOIN " . tsvp_t('benutzer') . " b ON b.id = x.benutzer_id
          WHERE x.art = 'todo' AND x.status IN ('neu','bearbeitung','rueckfrage') ORDER BY (x.frist IS NULL), x.frist ASC, x.created_at ASC LIMIT 100"
    );
    $chips = ['meine' => 'Meine', 'offen' => 'Alle offenen', 'erledigt' => 'Erledigt'];
    ?>
    <div class="tsvp-pagehead">
        <div><h2>ToDo's</h2><p class="tsvp-muted">Aufgaben des Vorstands – mit Zuständigkeit, Fälligkeit und Verlauf.</p></div>
        <?php if ($rows || $anl) : ?>
            <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'todos', 'neu' => 1]); ?>">+ Neues ToDo</a></div>
        <?php endif; ?>
    </div>
    <div class="tsvp-chips">
        <?php foreach ($chips as $k => $l) : ?>
            <a class="<?php echo $filter === $k ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'todos', 'filter' => $k]); ?>"><?php echo esc_html($l); ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (!$rows && !$anl) : ?>
        <div class="tsvp-empty tsvp-anl-leer">
            <strong><?php echo $filter === 'erledigt' ? 'Noch nichts erledigt' : ($filter === 'meine' ? 'Keine offenen ToDos für dich' : 'Keine offenen ToDos'); ?></strong>
            <p>Lege eine Aufgabe an, weise sie einem Vorstandsmitglied zu und setze ein Fälligkeitsdatum – das Portal erinnert rechtzeitig per E-Mail.</p>
            <a class="tsvp-btn tsvp-btn--primary tsvp-anl-leer__btn" href="<?php echo tsvp_link(['bereich' => 'todos', 'neu' => 1]); ?>">+ Neues ToDo</a>
        </div>
        <?php return;
    endif; ?>

    <?php if ($rows) : ?>
        <ul class="tsvp-todoliste">
            <?php foreach ($rows as $t) : $erl = $t->status === 'erledigt'; ?>
                <li class="tsvp-todo<?php echo $erl ? ' is-erledigt' : ''; ?> tsvp-todo--<?php echo esc_attr($t->prio); ?>">
                    <form method="post" class="tsvp-todo__haken">
                        <?php tsvp_form_fields('todo_beitrag'); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $t->id; ?>">
                        <input type="hidden" name="von" value="liste"><input type="hidden" name="filter" value="<?php echo esc_attr($filter); ?>">
                        <input type="hidden" name="status" value="<?php echo $erl ? 'offen' : 'erledigt'; ?>">
                        <button type="submit" class="tsvp-todo__check" title="<?php echo $erl ? 'Wieder öffnen' : 'Als erledigt abhaken'; ?>" aria-label="<?php echo $erl ? 'Wieder öffnen' : 'Erledigt'; ?>"><?php echo $erl ? '✓' : ''; ?></button>
                    </form>
                    <a class="tsvp-todo__inhalt" href="<?php echo tsvp_todo_link($t->id); ?>">
                        <strong><?php echo esc_html($t->titel); ?></strong>
                        <small>
                            <?php echo tsvp_todo_prio_tag($t->prio); ?>
                            <span><?php echo esc_html($t->zustaendig ?: '–'); ?></span>
                            <?php if ($t->faellig) : ?><span><?php echo tsvp_todo_faellig_text($t->faellig, $erl); ?></span><?php endif; ?>
                            <?php if ((int) $t->kommentare) : ?><span>💬 <?php echo (int) $t->kommentare; ?></span><?php endif; ?>
                            <?php if ($erl && $t->erledigt_am) : ?><span>erledigt am <?php echo esc_html(tsvp_datum_utc($t->erledigt_am, 'd.m.Y')); ?></span><?php endif; ?>
                        </small>
                    </a>
                    <span class="tsvp-todo__status"><?php echo tsvp_todo_badge($t->status); ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php elseif ($filter !== 'erledigt') : ?>
        <p class="tsvp-muted"><?php echo $filter === 'meine' ? 'Keine eigenen offenen ToDos.' : 'Keine offenen ToDos.'; ?></p>
    <?php endif; ?>

    <?php if ($anl) : ?>
        <section class="tsvp-section">
            <div class="tsvp-section__head"><h3>ToDos aus den Abteilungen</h3><a href="<?php echo tsvp_link(['bereich' => 'anliegen', 'art' => 'todo']); ?>">In Anliegen öffnen</a></div>
            <ul class="tsvp-list">
                <?php foreach ($anl as $r) : ?>
                    <li><a href="<?php echo tsvp_link(['bereich' => 'anliegen', 'id' => $r->id]); ?>">
                        <span class="tsvp-tag tsvp-tag--anl-todo">Anliegen</span>
                        <span class="tsvp-list__main"><strong><?php echo esc_html($r->betreff); ?></strong>
                            <small><?php echo esc_html(($r->abteilung_id ? tsvp_abteilung_name($r->abteilung_id) : 'Gesamtverein') . ' · ' . $r->person); ?><?php echo $r->frist ? ' · ' . tsvp_todo_faellig_text($r->frist, false) : ''; ?></small></span>
                        <span class="tsvp-list__end"><?php echo tsvp_anliegen_badge($r->status); ?></span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif;
}

function tsvp_view_todo_form($u, $t)
{
    $personen = tsvp_vorstand_personen();
    tsvp_back($t ? $t->titel : "ToDo's", $t ? ['bereich' => 'todos', 'id' => $t->id] : ['bereich' => 'todos']);
    ?>
    <div class="tsvp-pagehead"><div><h2><?php echo $t ? 'ToDo bearbeiten' : 'Neues ToDo'; ?></h2>
        <p class="tsvp-muted">Die zuständige Person bekommt eine E-Mail – und 2 Tage vor Fälligkeit eine Erinnerung.</p></div></div>
    <form method="post" class="tsvp-card tsvp-form">
        <?php tsvp_form_fields('todo_speichern'); ?>
        <?php if ($t) : ?><input type="hidden" name="id" value="<?php echo (int) $t->id; ?>"><?php endif; ?>
        <label>Aufgabe<input type="text" name="titel" maxlength="190" required value="<?php echo esc_attr($t->titel ?? ''); ?>" placeholder="z. B. Hallenzeiten 2027 bei der Gemeinde beantragen"></label>
        <label>Beschreibung <small>optional</small><textarea name="text" rows="4"><?php echo esc_textarea($t->text ?? ''); ?></textarea></label>
        <div class="tsvp-grid tsvp-grid--3">
            <label>Zuständig<select name="zustaendig_id">
                <?php foreach ($personen as $p) : ?>
                    <option value="<?php echo (int) $p->id; ?>"<?php selected((int) ($t->zustaendig_id ?? $u->id), (int) $p->id); ?>><?php echo esc_html($p->name . ((int) $p->id === (int) $u->id ? ' (ich)' : '')); ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Priorität<select name="prio">
                <?php foreach (tsvp_todo_prios() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($t->prio ?? 'normal', $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
            </select></label>
            <label>Fällig bis <small>optional</small><input type="date" name="faellig" value="<?php echo esc_attr($t->faellig ?? ''); ?>"></label>
        </div>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary"><?php echo $t ? 'Speichern' : 'ToDo anlegen'; ?></button></div>
    </form>
    <?php
}

function tsvp_view_todo_detail($u, $t)
{
    global $wpdb;
    $verlauf = $wpdb->get_results($wpdb->prepare(
        'SELECT c.*, b.name AS person FROM ' . tsvp_t('todo_beitraege') . ' c LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = c.benutzer_id WHERE c.todo_id = %d ORDER BY c.created_at ASC, c.id ASC',
        $t->id
    ));
    $erl = $t->status === 'erledigt';
    tsvp_back("ToDo's", ['bereich' => 'todos']);
    ?>
    <div class="tsvp-pagehead">
        <div><h2><?php echo esc_html($t->titel); ?></h2>
            <p class="tsvp-muted">Angelegt von <?php echo esc_html($t->ersteller ?: '–'); ?> am <?php echo esc_html(tsvp_datum_utc($t->created_at, 'd.m.Y')); ?></p></div>
        <div class="tsvp-pagehead__actions"><?php echo tsvp_todo_badge($t->status); ?><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'todos', 'id' => $t->id, 'bearbeiten' => 1]); ?>">Bearbeiten</a></div>
    </div>
    <div class="tsvp-card">
        <dl class="tsvp-meta">
            <div><dt>Zuständig</dt><dd><?php echo esc_html($t->zustaendig ?: '–'); ?></dd></div>
            <div><dt>Priorität</dt><dd><?php echo tsvp_todo_prio_tag($t->prio); ?></dd></div>
            <div><dt>Fällig bis</dt><dd><?php echo $t->faellig ? tsvp_todo_faellig_text($t->faellig, $erl) : 'ohne Datum'; ?></dd></div>
            <?php if ($erl && $t->erledigt_am) : ?><div><dt>Erledigt am</dt><dd><?php echo esc_html(tsvp_datum_utc($t->erledigt_am, 'd.m.Y')); ?></dd></div><?php endif; ?>
        </dl>
        <?php if (trim((string) $t->text) !== '') : ?><div class="tsvp-anl-text"><?php echo nl2br(esc_html($t->text)); ?></div><?php endif; ?>
    </div>
    <?php $fzp = !empty($t->fz_person) ? tsvp_get_benutzer($t->fz_person) : null; if ($fzp && function_exists('tsvp_fz_werte')) : $fehlt = tsvp_fz_fehlende($fzp); ?>
    <div class="tsvp-card tsvp-fz-todo">
        <h3>Bestätigung über die ehrenamtliche Tätigkeit</h3>
        <dl class="tsvp-meta">
            <div><dt>Für</dt><dd><?php echo esc_html($fzp->name); ?></dd></div>
            <div><dt>Geburtsdatum</dt><dd><?php echo $fzp->geburtsdatum ? esc_html(tsvp_datum($fzp->geburtsdatum)) : '–'; ?></dd></div>
            <div><dt>Anschrift</dt><dd><?php echo esc_html(trim($fzp->strasse . ', ' . trim($fzp->plz . ' ' . $fzp->ort), ', ') ?: '–'); ?></dd></div>
            <div><dt>Abteilung</dt><dd><?php echo esc_html($fzp->abteilung_id ? tsvp_abteilung_name($fzp->abteilung_id) : '–'); ?></dd></div>
            <div><dt>E-Mail</dt><dd><?php echo esc_html($fzp->email); ?></dd></div>
        </dl>
        <?php if ($fehlt) : ?>
            <p class="tsvp-notice tsvp-notice--warn">Es fehlen noch: <?php echo esc_html(implode(', ', $fehlt)); ?> – bitte bei der <a href="<?php echo esc_url(tsvp_link(['bereich' => 'verwaltung', 'person' => $fzp->id])); ?>">Person</a> ergänzen.</p>
        <?php else : ?>
            <form method="post" class="tsvp-besch__fuss" data-fz-todo>
                <?php tsvp_form_fields('fz_todo_erstellen'); ?>
                <input type="hidden" name="id" value="<?php echo (int) $t->id; ?>">
                <button class="tsvp-btn" type="submit" name="format" value="vorschau" formtarget="_blank">Vorschau</button>
                <button class="tsvp-btn" type="submit" name="format" value="pdf" formtarget="_blank">PDF herunterladen</button>
                <button class="tsvp-btn tsvp-btn--primary" type="submit" name="format" value="mail" data-fz-mail="<?php echo esc_attr($fzp->name); ?>">Per E-Mail an <?php echo esc_html(strtok($fzp->name, ' ')); ?> senden</button>
            </form>
            <p class="tsvp-small tsvp-muted">Herunterladen oder Senden erledigt das ToDo automatisch.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($verlauf) : ?>
        <h3 class="tsvp-anl-verlauf-titel">Verlauf</h3>
        <ol class="tsvp-anl-verlauf">
            <?php foreach ($verlauf as $b) : ?>
                <li class="tsvp-anl-beitrag<?php echo $b->text === '' ? ' is-info' : ''; ?>">
                    <div class="tsvp-anl-beitrag__kopf"><strong><?php echo esc_html($b->person ?: '–'); ?></strong><span><?php echo esc_html(tsvp_datum_utc($b->created_at, 'd.m.Y, H:i')); ?></span></div>
                    <?php if ($b->info !== '') : ?><div class="tsvp-anl-statuswechsel"><?php echo esc_html($b->info); ?></div><?php endif; ?>
                    <?php if ($b->text !== '') : ?><div class="tsvp-anl-beitrag__text"><?php echo nl2br(esc_html($b->text)); ?></div><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>

    <form method="post" class="tsvp-card tsvp-form tsvp-anl-antwort">
        <?php tsvp_form_fields('todo_beitrag'); ?>
        <input type="hidden" name="id" value="<?php echo (int) $t->id; ?>">
        <h3>Kommentar / Zwischenstand</h3>
        <label>Nachricht<textarea name="text" rows="3" placeholder="z. B. Angebot angefragt, Rückmeldung bis Freitag"></textarea></label>
        <div class="tsvp-grid">
            <label>Status<select name="status">
                <?php foreach (tsvp_todo_status() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($t->status, $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
            </select></label>
        </div>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Speichern</button></div>
    </form>

    <form method="post" class="tsvp-form tsvp-form--inline tsvp-anl-loeschen" onsubmit="return confirm('ToDo mit Verlauf löschen?');">
        <?php tsvp_form_fields('todo_loeschen'); ?>
        <input type="hidden" name="id" value="<?php echo (int) $t->id; ?>">
        <button class="tsvp-btn tsvp-btn--sm">ToDo löschen</button>
    </form>
    <?php
}

/** Dringende offene ToDos von $u (wie die rote Zahl im Menü). */
function tsvp_todos_dringend($u)
{
    global $wpdb;
    if (!tsvp_darf_todos($u)) {
        return [];
    }
    return $wpdb->get_results($wpdb->prepare(
        'SELECT t.*, z.name AS zustaendig FROM ' . tsvp_t('todos') . ' t LEFT JOIN ' . tsvp_t('benutzer') . ' z ON z.id = t.zustaendig_id WHERE ' . tsvp_todo_wer_sql($u, 't.zustaendig_id') . " AND t.status <> 'erledigt'
           AND ((t.faellig IS NOT NULL AND t.faellig <= %s) OR t.fz_person > 0)
         ORDER BY (t.faellig IS NULL), t.faellig ASC, FIELD(t.prio,'hoch','normal','niedrig') LIMIT 20",
        date('Y-m-d', strtotime(current_time('Y-m-d') . ' +2 days'))
    ));
}

/** Startseite: dringende ToDos ganz oben, auffällig. */
function tsvp_todos_dringend_start($u)
{
    $rows = tsvp_todos_dringend($u);
    if (!$rows) {
        return;
    }
    $heute = current_time('Y-m-d'); ?>
    <section class="tsvp-dringend" aria-label="Dringende ToDo's">
        <div class="tsvp-dringend__kopf"><span class="tsvp-dringend__zahl"><?php echo count($rows); ?></span>
            <strong><?php echo count($rows) === 1 ? 'ToDo muss erledigt werden' : 'ToDos müssen erledigt werden'; ?></strong></div>
        <ul>
            <?php foreach ($rows as $t) : $ueber = $t->faellig && $t->faellig < $heute; ?>
                <li><a href="<?php echo tsvp_todo_link($t->id); ?>">
                    <span><strong><?php echo esc_html($t->titel); ?></strong>
                        <small class="<?php echo $ueber ? 'is-ueber' : ''; ?>"><?php echo $t->faellig ? tsvp_todo_faellig_text($t->faellig, false) : 'ohne Fälligkeit'; ?><?php echo (int) $t->zustaendig_id !== (int) $u->id && !empty($t->zustaendig) ? ' · ' . esc_html($t->zustaendig) : ''; ?></small></span>
                    <span class="tsvp-dringend__los">Öffnen →</span>
                </a></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php
}

/** Startseite Vorstand: meine offenen ToDos (max. 5), ohne die dringenden (stehen oben). */
function tsvp_todos_start($u)
{
    global $wpdb;
    if (!tsvp_darf_todos($u)) {
        return;
    }
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT t.*, z.name AS zustaendig FROM ' . tsvp_t('todos') . ' t LEFT JOIN ' . tsvp_t('benutzer') . ' z ON z.id = t.zustaendig_id WHERE ' . tsvp_todo_wer_sql($u, 't.zustaendig_id') . " AND t.status <> 'erledigt'
           AND NOT ((t.faellig IS NOT NULL AND t.faellig <= %s) OR t.fz_person > 0)
          ORDER BY (t.faellig IS NULL), t.faellig ASC, FIELD(t.prio,'hoch','normal','niedrig') LIMIT " . (tsvp_todo_alle($u) ? 10 : 5),
        date('Y-m-d', strtotime(current_time('Y-m-d') . ' +2 days'))
    ));
    if (!$rows) {
        return;
    } ?>
    <section class="tsvp-section">
        <div class="tsvp-section__head"><h3><?php echo tsvp_todo_alle($u) ? 'Offene ToDo\'s' : 'Meine ToDo\'s'; ?></h3><a href="<?php echo tsvp_link(['bereich' => 'todos']); ?>">Alle anzeigen</a></div>
        <ul class="tsvp-list">
            <?php foreach ($rows as $t) : ?>
                <li><a href="<?php echo tsvp_todo_link($t->id); ?>">
                    <?php echo tsvp_todo_prio_tag($t->prio); ?>
                    <span class="tsvp-list__main"><strong><?php echo esc_html($t->titel); ?></strong>
                        <small><?php echo $t->faellig ? tsvp_todo_faellig_text($t->faellig, false) : 'ohne Fälligkeit'; ?><?php echo (int) $t->zustaendig_id !== (int) $u->id && !empty($t->zustaendig) ? ' · ' . esc_html($t->zustaendig) : ''; ?></small></span>
                    <span class="tsvp-list__end"><?php echo tsvp_todo_badge($t->status); ?></span>
                </a></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php
}
