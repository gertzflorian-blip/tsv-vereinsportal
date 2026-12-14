<?php
/**
 * Ansicht wechseln: Der Vorstand kann das Portal mit den Augen einer bestimmten
 * Person ansehen (ihre Abrechnungen, Entwürfe, Angaben …) – und wieder zurück.
 * In dieser Vorschau ist nur Lesen möglich, Änderungen sind gesperrt.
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
        $ansicht                 = clone $p;
        $ansicht->ansicht        = 'p' . $pid;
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
    if (!tsvp_in_ansicht($u)) {
        return;
    }
    ?>
    <div class="tsvp-ansicht" role="status">
        <div class="tsvp-ansicht__text">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
            <?php if (!empty($u->ansicht_person)) : ?>
                <span><strong>Vorschau:</strong> Du siehst das Portal als <strong><?php echo esc_html($u->name); ?></strong> (<?php echo esc_html(tsvp_rollen()[$u->rolle] ?? $u->rolle); ?><?php echo $u->abteilung_id ? ' · ' . esc_html(tsvp_abteilung_name($u->abteilung_id)) : ''; ?>) – mit allen Einträgen dieser Person. Änderungen sind in dieser Ansicht gesperrt.</span>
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
