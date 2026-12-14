<?php
/**
 * Als Person anmelden: Der Vorstand kann im Portal als eine bestimmte Person
 * arbeiten – sehen und alles tun, was diese Person kann (Abrechnungen, Angaben …).
 * Jede Aktion wird protokolliert („durch … im Namen von …“). Zurück jederzeit über den Balken.
 */
if (!defined('ABSPATH')) {
    exit;
}

define('TSVP_ANSICHT_COOKIE', 'tsvp_ansicht');

function tsvp_ansicht_signatur($uid, $abt)
{
    $ziel = is_string($abt) && $abt !== '' && $abt[0] === 'p' ? $abt : (string) (int) $abt;
    return substr(wp_hash('tsvp_ansicht|' . (int) $uid . '|' . $ziel), 0, 32);
}

function tsvp_ansicht_cookie($wert, $expires)
{
    setcookie(TSVP_ANSICHT_COOKIE, $wert, [
        'expires'  => $expires,
        'path'     => COOKIEPATH ?: '/',
        'domain'   => COOKIE_DOMAIN ?: '',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if ($wert === '') {
        unset($_COOKIE[TSVP_ANSICHT_COOKIE]);
    } else {
        $_COOKIE[TSVP_ANSICHT_COOKIE] = $wert;
    }
}

/** Wendet eine aktive Vorschau auf den angemeldeten Vorstand an. */
function tsvp_ansicht_anwenden($user)
{
    if (!$user || $user->rolle !== 'vorstand' || empty($_COOKIE[TSVP_ANSICHT_COOKIE])) {
        return $user;
    }
    $teile = explode(':', sanitize_text_field(wp_unslash($_COOKIE[TSVP_ANSICHT_COOKIE])));
    if (count($teile) !== 3 || (int) $teile[0] !== (int) $user->id) {
        return $user;
    }
    // Ansicht als bestimmte Person: „p<ID>“
    if (preg_match('/^p(\d+)$/', $teile[1], $m)) {
        $pid = (int) $m[1];
        if (!hash_equals(tsvp_ansicht_signatur($user->id, 'p' . $pid), $teile[2]) || $pid === (int) $user->id) {
            return $user;
        }
        $p = tsvp_get_benutzer($pid);
        if (!$p || !empty($p->geloescht)) {
            return $user;
        }
        // Kein „ansicht“-Kennzeichen: Die Person kann hier alles tun, was sie selbst kann
        $ansicht                 = clone $p;
        $ansicht->ansicht_person = $pid;
        $ansicht->echte_rolle    = 'vorstand';
        $ansicht->echter_id      = (int) $user->id;
        $ansicht->echter_name    = $user->name;
        return $ansicht;
    }
    return $user;   // Ansicht als Abteilungsleitung gibt es nicht mehr
}

function tsvp_in_ansicht($u)
{
    return $u && !empty($u->ansicht);
}

/** Ist die Person eigentlich Vorstand (auch während der Vorschau)? */
function tsvp_ist_echter_vorstand($u)
{
    return $u && (($u->echte_rolle ?? $u->rolle) === 'vorstand');
}

function tsvp_action_ansicht($u)
{
    if (!tsvp_ist_echter_vorstand($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $pid = absint(tsvp_post('person_id'));
    if ($pid && $pid !== (int) ($u->echter_id ?? $u->id)) {
        $echt = (int) ($u->echter_id ?? $u->id);
        $p    = tsvp_get_benutzer($pid);
        if ($p && empty($p->geloescht)) {
            tsvp_ansicht_cookie($echt . ':p' . $pid . ':' . tsvp_ansicht_signatur($echt, 'p' . $pid), 0);
            tsvp_redirect(['tsvp_msg' => 'ansicht_an']);
        }
    }
    tsvp_ansicht_cookie('', time() - YEAR_IN_SECONDS);
    $zurueck = sanitize_key(tsvp_post('zurueck'));
    tsvp_redirect(array_filter(['bereich' => $zurueck === 'abteilungen' ? 'abteilungen' : '', 'tsvp_msg' => 'ansicht_aus']));
}

/** Hinweisbalken während der Vorschau. */
function tsvp_ansicht_balken($u)
{
    if (!tsvp_in_ansicht($u) && empty($u->ansicht_person)) {
        return;
    }
    ?>
    <div class="tsvp-ansicht" role="status">
        <div class="tsvp-ansicht__text">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
            <?php if (!empty($u->ansicht_person)) : ?>
                <span><strong>Angemeldet als <?php echo esc_html($u->name); ?></strong> (<?php echo esc_html(tsvp_rollen()[$u->rolle] ?? $u->rolle); ?><?php echo $u->abteilung_id ? ' · ' . esc_html(tsvp_abteilung_name($u->abteilung_id)) : ''; ?>). Alles, was du jetzt tust, geschieht im Namen dieser Person und wird mit deinem Namen protokolliert.</span>
            <?php endif; ?>
        </div>
        <div class="tsvp-ansicht__aktionen">
            <form method="post">
                <?php tsvp_form_fields('ansicht'); ?>
                <input type="hidden" name="abteilung_id" value="0">
                <button class="tsvp-btn tsvp-btn--primary tsvp-btn--sm">← Zurück zur Vorstandsansicht</button>
            </form>
        </div>
    </div>
    <?php
}

/* ------------------------------------------------------------------ */
/* Protokoll: was der Vorstand im Namen einer Person getan hat         */
/* ------------------------------------------------------------------ */

function tsvp_ansicht_aktion_label($action)
{
    $l = [
        'abrechnung_speichern' => 'Abrechnung eingereicht / zwischengespeichert', 'antrag_speichern' => 'Auszahlungsantrag eingereicht',
        'kurs_speichern' => 'Kursabrechnung eingereicht', 'abrechnung_status' => 'Abrechnung geprüft / freigegeben', 'antrag_status' => 'Auszahlungsantrag bearbeitet',
        'kurs_status' => 'Kursabrechnung bearbeitet', 'loeschen' => 'Eintrag gelöscht', 'konto_speichern' => 'Mein Konto geändert', 'passwort_aendern' => 'Passwort geändert',
        'vertrag_ul' => 'Vertrag ausgefüllt / unterschrieben', 'anliegen_speichern' => 'Anliegen gestellt', 'anliegen_antwort' => 'Auf Anliegen geantwortet',
        'todo_speichern' => 'ToDo gespeichert', 'todo_beitrag' => 'ToDo kommentiert', 'foto' => 'Foto geändert', 'lizenz_nachweis' => 'Lizenz-Nachweis hochgeladen',
        'zustimmung' => 'Nutzungsbedingungen bestätigt', 'willkommen_ok' => 'Willkommensseite geschlossen',
    ];
    return $l[$action] ?? $action;
}

/** Einen Eintrag merken (höchstens 1000, älteste fallen weg). */
function tsvp_ansicht_protokollieren($u, $action)
{
    if (empty($u->ansicht_person) || $action === 'ansicht') {
        return;
    }
    $log   = (array) get_option('tsvp_ansicht_protokoll', []);
    $log[] = ['am' => current_time('mysql'), 'von' => (int) ($u->echter_id ?? 0), 'von_name' => (string) ($u->echter_name ?? ''), 'person' => (int) $u->ansicht_person, 'aktion' => $action];
    if (count($log) > 1000) {
        $log = array_slice($log, -1000);
    }
    update_option('tsvp_ansicht_protokoll', $log, false);
}

/** Auf der Personenseite (Vorstand): was im Namen dieser Person getan wurde. */
function tsvp_ansicht_protokoll_box($p)
{
    if (!$p) {
        return;
    }
    $eintraege = array_reverse(array_filter((array) get_option('tsvp_ansicht_protokoll', []), function ($e) use ($p) {
        return (int) ($e['person'] ?? 0) === (int) $p->id;
    }));
    if (!$eintraege) {
        return;
    }
    ?>
    <section class="tsvp-card tsvp-ansicht-protokoll">
        <h3>Im Namen von <?php echo esc_html($p->name); ?> erledigt</h3>
        <ul class="tsvp-small">
            <?php foreach (array_slice($eintraege, 0, 20) as $e) : ?>
                <li><span class="tsvp-muted"><?php echo esc_html(mysql2date('d.m.Y, H:i', $e['am'])); ?> Uhr</span> · <?php echo esc_html(tsvp_ansicht_aktion_label($e['aktion'])); ?> · <span class="tsvp-muted">durch <?php echo esc_html($e['von_name']); ?></span></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php
}
