<?php
/**
 * E-Mail-Protokoll (welche Mails das Portal verschickt hat, welche fehlgeschlagen sind)
 * und Willkommensseite beim ersten Login für Abteilungs- und Übungsleitungen.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('TSVP_MAILLOG_TAGE', 90); // Einträge nach 90 Tagen löschen

/* ------------------------------------------------------------------ */
/* E-Mail-Protokoll                                                     */
/* ------------------------------------------------------------------ */

/** Fehlermeldung von wp_mail merken (für den Protokolleintrag). */
add_action('wp_mail_failed', function ($fehler) {
    $GLOBALS['tsvp_mail_fehler'] = is_wp_error($fehler) ? $fehler->get_error_message() : 'Unbekannter Fehler';
});

/** Eintrag schreiben – nur Empfänger, Betreff, Anhänge und Ergebnis, kein Inhalt. */
function tsvp_maillog($an, $betreff, $anhaenge, $ok)
{
    global $wpdb;
    $wpdb->insert(tsvp_t('mail_log'), [
        'empfaenger' => mb_substr(implode(', ', (array) $an), 0, 255),
        'betreff'    => mb_substr((string) $betreff, 0, 255),
        'anhaenge'   => (int) $anhaenge,
        'ok'         => $ok ? 1 : 0,
        'fehler'     => $ok ? '' : mb_substr((string) ($GLOBALS['tsvp_mail_fehler'] ?? 'Versand abgelehnt'), 0, 255),
        'created_at' => current_time('mysql', true),
    ]);
    unset($GLOBALS['tsvp_mail_fehler']);
}

/** Täglich: alte Einträge löschen. */
function tsvp_maillog_aufraeumen()
{
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM ' . tsvp_t('mail_log') . ' WHERE created_at < %s', gmdate('Y-m-d H:i:s', time() - TSVP_MAILLOG_TAGE * DAY_IN_SECONDS)));
}
add_action('tsvp_todo_erinnerung', 'tsvp_maillog_aufraeumen');

/** Anzahl fehlgeschlagener Mails der letzten 7 Tage (für die rote Zahl am Reiter). */
function tsvp_maillog_fehler_anzahl()
{
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . tsvp_t('mail_log') . ' WHERE ok = 0 AND created_at >= %s', gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)));
}

function tsvp_view_maillog($u)
{
    global $wpdb;
    if (!tsvp_is_vorstand($u)) {
        return;
    }
    $nur_fehler = !empty($_GET['fehler']);
    $suche = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
    $wo = ['1=1'];
    if ($nur_fehler) {
        $wo[] = 'ok = 0';
    }
    if ($suche !== '') {
        $like = '%' . $wpdb->esc_like($suche) . '%';
        $wo[] = $wpdb->prepare('(empfaenger LIKE %s OR betreff LIKE %s)', $like, $like);
    }
    $rows = $wpdb->get_results('SELECT * FROM ' . tsvp_t('mail_log') . ' WHERE ' . implode(' AND ', $wo) . ' ORDER BY id DESC LIMIT 300');
    $tab = tsvp_t('mail_log');
    $gesamt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tab WHERE created_at >= %s", gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)));
    $fehler = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tab WHERE ok = 0 AND created_at >= %s", gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)));
    ?>
    <div class="tsvp-mlog__kopf">
        <div class="tsvp-mlog__zahl"><span>Letzte 30 Tage</span><strong><?php echo $gesamt; ?></strong><small>E-Mails verschickt</small></div>
        <div class="tsvp-mlog__zahl<?php echo $fehler ? ' is-fehler' : ''; ?>"><span>Davon fehlgeschlagen</span><strong><?php echo $fehler; ?></strong><small><?php echo $fehler ? 'bitte prüfen' : 'alle vom Mailserver angenommen'; ?></small></div>
    </div>
    <form method="get" class="tsvp-mlog__filter">
        <?php foreach (['bereich' => 'verwaltung', 'tab' => 'mails'] as $k => $v) : ?><input type="hidden" name="<?php echo $k; ?>" value="<?php echo esc_attr($v); ?>"><?php endforeach; ?>
        <?php if (isset($_GET['page_id'])) : ?><input type="hidden" name="page_id" value="<?php echo (int) $_GET['page_id']; ?>"><?php endif; ?>
        <input type="search" name="q" value="<?php echo esc_attr($suche); ?>" placeholder="Empfänger oder Betreff suchen">
        <label class="tsvp-check"><input type="checkbox" name="fehler" value="1"<?php checked($nur_fehler); ?> onchange="this.form.submit()"> nur fehlgeschlagene</label>
        <button class="tsvp-btn tsvp-btn--sm">Suchen</button>
    </form>
    <?php if (!$rows) : ?>
        <div class="tsvp-card"><p class="tsvp-muted" style="margin:0">Noch keine E-Mails protokolliert<?php echo $nur_fehler || $suche !== '' ? ' für diese Auswahl' : ' – das Protokoll beginnt mit diesem Update'; ?>.</p></div>
    <?php else : ?>
        <div class="tsvp-tablewrap">
            <table class="tsvp-table tsvp-table--karten tsvp-mlog">
                <thead><tr><th>Zeitpunkt</th><th>Empfänger</th><th>Betreff</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r) : ?>
                    <tr<?php echo $r->ok ? '' : ' class="is-fehler"'; ?>>
                        <td data-label="Zeitpunkt"><?php echo esc_html(tsvp_datum_utc($r->created_at, 'd.m.Y, H:i')); ?></td>
                        <td data-label="Empfänger" class="tsvp-mlog__an"><?php echo esc_html($r->empfaenger); ?></td>
                        <td data-label="Betreff"><?php echo esc_html($r->betreff); ?><?php echo $r->anhaenge ? ' <small class="tsvp-muted">· ' . (int) $r->anhaenge . ' Anhang' . ($r->anhaenge > 1 ? 'e' : '') . '</small>' : ''; ?></td>
                        <td data-label="Status"><?php echo $r->ok ? '<span class="tsvp-st tsvp-st--gruen">✓ verschickt</span>' : '<span class="tsvp-st tsvp-st--rot" title="' . esc_attr($r->fehler) . '">fehlgeschlagen</span><small class="tsvp-mlog__fehler">' . esc_html($r->fehler) . '</small>'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <p class="tsvp-small tsvp-muted">„Verschickt“ heißt: Der Mailserver hat die E-Mail angenommen. Gespeichert werden nur Empfänger, Betreff und Ergebnis, kein Inhalt – Einträge werden nach <?php echo TSVP_MAILLOG_TAGE; ?> Tagen gelöscht.</p>
    <?php
}

/* ------------------------------------------------------------------ */
/* Willkommensseite beim ersten Login                                   */
/* ------------------------------------------------------------------ */

/** Zeigen? Abteilungs- und Übungsleitungen, solange nicht weggeklickt; Vorstand per ?willkommen=al|ul als Vorschau. */
function tsvp_willkommen_rolle($u)
{
    if (tsvp_is_vorstand($u) && !tsvp_in_ansicht($u)) {
        $v = isset($_GET['willkommen']) ? sanitize_key($_GET['willkommen']) : '';
        return in_array($v, ['al', 'ul'], true) ? $v : '';
    }
    if (!empty($u->willkommen) || tsvp_in_ansicht($u)) {
        return '';
    }
    return tsvp_is_al($u) ? 'al' : 'ul';
}

function tsvp_willkommen($u)
{
    $rolle = tsvp_willkommen_rolle($u);
    if ($rolle === '') {
        return;
    }
    $vorschau = tsvp_is_vorstand($u);
    $abt = !empty($u->abteilung_id) ? tsvp_abteilung_name($u->abteilung_id) : '';
    $punkte = $rolle === 'al' ? [
        ['verwaltung', 'Übungsleiter', 'Lege die Übungsleitungen deiner Abteilung an bzw. schalte neue Registrierungen frei. Pflege dort Lizenzen und das erweiterte Führungszeugnis.'],
        ['abrechnungen', 'Abrechnungen prüfen', 'Abrechnungen und Auszahlungsanträge deiner Übungsleitungen landen auf der Startseite unter „Zu prüfen“. Du prüfst und gibst frei – ausgezahlt wird vom Vorstand.'],
        ['aufnahmen', 'Aufnahmeanträge', 'Neue Mitglieder deiner Abteilung gibst du unter „Aufnahmen“ frei.'],
        ['vertraege', 'Übungsleiterverträge', 'Verträge deiner Übungsleitungen unterschreibst du direkt im Portal – mit Finger oder Maus.'],
        ['hallen', 'Hallen & Protokolle', 'Im Hallenplan siehst du alle Belegungen; unter „Protokolle“ findest du JHV und Vereinsrat.'],
        ['konto', 'Mein Konto', 'Bitte trag einmal deine persönlichen Angaben und deine IBAN ein und lade gern ein Profilfoto hoch.'],
    ] : [
        ['abrechnungen', 'Abrechnung einreichen', 'Unter „+ Abrechnung“ trägst du deine Trainingszeiten ein. Deine Abteilungsleitung prüft, der Vorstand zahlt aus.'],
        ['auszahlung', 'Auslagen erstatten', 'Unter „+ Auszahlung“ reichst du Belege für Auslagen ein.'],
        ['vertraege', 'Dein Vertrag', 'Deinen Übungsleitervertrag unterschreibst du direkt im Portal.'],
        ['hallen', 'Hallenplan', 'Hier siehst du, wann welche Halle belegt ist.'],
        ['konto', 'Mein Konto', 'Bitte trag einmal deine persönlichen Angaben und deine IBAN ein und lade gern ein Profilfoto hoch. Dort forderst du auch die Bestätigung für dein erweitertes Führungszeugnis an.'],
    ];
    ?>
    <section class="tsvp-willkommen" aria-label="Willkommen">
        <div class="tsvp-willkommen__kopf">
            <div>
                <h3>Willkommen im Vereinsportal<?php echo $u->name && !$vorschau ? ', ' . esc_html(strtok($u->name, ' ')) : ''; ?>! 👋</h3>
                <p><?php echo $rolle === 'al'
                    ? 'Als Abteilungsleitung' . ($abt && !$vorschau ? ' ' . esc_html($abt) : '') . ' erledigst du hier alles rund um deine Übungsleitungen und neue Mitglieder – ohne Papier.'
                    : 'Hier erledigst du als Übungsleitung alles rund um Abrechnung, Auslagen und deinen Vertrag – ohne Papier.'; ?></p>
            </div>
            <?php if ($vorschau) : ?><span class="tsvp-tag">Vorschau</span><?php endif; ?>
        </div>
        <ol class="tsvp-willkommen__liste">
            <?php foreach ($punkte as $i => [$k, $titel, $text]) : ?>
                <li><span class="tsvp-willkommen__nr"><?php echo $i + 1; ?></span><div><strong><?php echo esc_html($titel); ?></strong><p><?php echo esc_html($text); ?></p></div></li>
            <?php endforeach; ?>
        </ol>
        <div class="tsvp-willkommen__fuss">
            <a href="<?php echo tsvp_link(['bereich' => 'hilfe']); ?>">Zur Anleitung</a>
            <?php if ($vorschau) : ?>
                <a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'start']); ?>">Vorschau schließen</a>
            <?php else : ?>
                <form method="post" class="tsvp-form--inline"><?php tsvp_form_fields('willkommen_ok'); ?>
                    <button class="tsvp-btn tsvp-btn--primary">Alles klar, los geht's</button></form>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

function tsvp_action_willkommen_ok($u)
{
    global $wpdb;
    $wpdb->update(tsvp_t('benutzer'), ['willkommen' => current_time('mysql', true)], ['id' => (int) $u->id]);
    tsvp_redirect(['bereich' => 'start']);
}
