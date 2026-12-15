<?php
/**
 * Selbst-Registrierung für Übungsleitungen.
 *
 * Ablauf: Registrieren (Name, E-Mail, Abteilung, Passwort, Zustimmung) → Konto ist noch gesperrt
 * (aktiv = 0, registrierung = 'offen') → Abteilungsleitung der gewählten Abteilung bzw. der Vorstand
 * bekommt eine E-Mail → prüft die Person in der Verwaltung, ergänzt Lizenz usw. und schaltet frei
 * (oder lehnt ab) → die Person bekommt eine E-Mail und kann sich sofort anmelden.
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_ist_registrierung_offen($p)
{
    return $p && ($p->registrierung ?? '') === 'offen';
}

/** Offene Registrierungen, die $u freischalten darf. */
function tsvp_registrierungen_offen($u)
{
    global $wpdb;
    $tab = tsvp_t('benutzer');
    if (tsvp_is_vorstand($u)) {
        return $wpdb->get_results("SELECT * FROM $tab WHERE registrierung = 'offen' ORDER BY registriert_am ASC LIMIT 50");
    }
    if (tsvp_is_al($u) && $u->abteilung_id) {
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $tab WHERE registrierung = 'offen' AND abteilung_id = %d ORDER BY registriert_am ASC LIMIT 50",
            (int) $u->abteilung_id
        ));
    }
    return [];
}

/** Formular „Registrieren“ (in der Anmeldekarte). */
function tsvp_view_registrieren()
{
    $abteilungen = tsvp_abteilungen();
    ?>
    <h2>Registrieren</h2>
    <p class="tsvp-muted">Für Übungsleitungen des TSV Much. Nach der Registrierung prüft deine Abteilungsleitung bzw. der Vorstand deine Angaben und schaltet deinen Zugang frei – du bekommst dann eine E-Mail.</p>
    <form method="post" class="tsvp-form" autocomplete="on">
        <?php tsvp_form_fields('registrieren'); ?>
        <input type="hidden" name="zeit" value="<?php echo (int) time(); ?>">
        <div class="tsvp-hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <label>Vor- und Nachname<input type="text" name="name" maxlength="120" required autocomplete="name"></label>
        <label>E-Mail <small>= dein Anmeldename</small><input type="email" name="email" maxlength="190" required autocomplete="email"></label>
        <label>Abteilung<select name="abteilung_id" required>
            <option value="">– bitte wählen –</option>
            <?php foreach ($abteilungen as $id => $name) : ?><option value="<?php echo (int) $id; ?>"><?php echo esc_html($name); ?></option><?php endforeach; ?>
        </select></label>
        <label>Gruppe / Hinweis <small>optional</small><input type="text" name="notiz" maxlength="250" placeholder="z. B. Kinderturnen dienstags"></label>
        <label>Passwort<input type="password" name="passwort" minlength="8" maxlength="128" required autocomplete="new-password" data-pw-neu></label>
        <label>Passwort wiederholen<input type="password" name="passwort2" minlength="8" maxlength="128" required autocomplete="new-password" data-pw-wdh></label>
        <?php tsvp_passwort_check(); ?>
        <details class="tsvp-reg-nutzung">
            <summary>Nutzungsbedingungen und Datenschutzhinweis lesen</summary>
            <div class="tsvp-nutzung-text"><?php echo wp_kses_post(wpautop(tsvp_nutzung_text())); ?></div>
        </details>
        <label class="tsvp-check"><input type="checkbox" name="zustimmung" value="1" required> Ich habe die Nutzungsbedingungen und den Datenschutzhinweis gelesen und stimme zu.</label>
        <button class="tsvp-btn tsvp-btn--primary tsvp-btn--block">Registrieren</button>
    </form>
    <p class="tsvp-small"><a href="<?php echo tsvp_link(); ?>">Zurück zur Anmeldung</a></p>
    <?php
}

function tsvp_action_registrieren()
{
    global $wpdb;
    $zurueck = ['ansicht' => 'registrieren'];

    // Spam-Schutz: verstecktes Feld, Mindestzeit, Begrenzung je IP
    $zeit = (int) tsvp_post('zeit');
    if (trim((string) tsvp_post('website')) !== '' || $zeit <= 0 || time() - $zeit < 3) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'reg_spam']);
    }
    $ip   = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $key  = 'tsvp_reg_' . md5($ip);
    $anz  = (int) get_transient($key);
    if ($anz >= 5) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'gesperrt']);
    }
    set_transient($key, $anz + 1, HOUR_IN_SECONDS);

    $name      = sanitize_text_field(tsvp_post('name'));
    $email     = strtolower(sanitize_email(tsvp_post('email')));
    $abteilung = absint(tsvp_post('abteilung_id'));
    $notiz     = mb_substr(sanitize_text_field(tsvp_post('notiz')), 0, 250);
    $pw        = (string) tsvp_post('passwort');
    $pw2       = (string) tsvp_post('passwort2');

    if ($name === '' || !$abteilung || !isset(tsvp_abteilungen()[$abteilung])) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if (!is_email($email)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'email']);
    }
    if (!tsvp_passwort_ok($pw)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pw_kurz']);
    }
    if ($pw !== $pw2) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pw_ungleich']);
    }
    if (!tsvp_post('zustimmung')) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'reg_zustimmung']);
    }
    $tab = tsvp_t('benutzer');
    if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $tab WHERE email = %s", $email))) {
        tsvp_redirect(['tsvp_msg' => 'reg_vorhanden']);
    }

    $jetzt = tsvp_now();
    $wpdb->insert($tab, [
        'name'                => $name,
        'email'               => $email,
        'pass_hash'           => password_hash($pw, PASSWORD_DEFAULT),
        'rolle'               => 'uebungsleiter',
        'abteilung_id'        => $abteilung,
        'aktiv'               => 0,
        'registrierung'       => 'offen',
        'registriert_am'      => $jetzt,
        'reg_notiz'           => $notiz,
        'zustimmung_version'  => tsvp_nutzung_version(),
        'zustimmung_am'       => $jetzt,
        'created_at'          => $jetzt,
    ]);
    $id = (int) $wpdb->insert_id;
    if (!$id) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'reg_fehler']);
    }

    $fakten = ['Name' => $name, 'E-Mail' => $email, 'Abteilung' => tsvp_abteilung_name($abteilung), 'Hinweis' => $notiz];
    tsvp_mail($email, 'Deine Registrierung ist eingegangen', [
        'titel'  => 'Registrierung eingegangen',
        'name'   => strtok($name, ' '),
        'text'   => [
            'vielen Dank für deine Registrierung im Vereinsportal des TSV Much.',
            'Deine Abteilungsleitung bzw. der Vorstand prüft jetzt deine Angaben und schaltet deinen Zugang frei. Sobald das passiert ist, bekommst du eine E-Mail und kannst dich mit deiner E-Mail-Adresse und deinem Passwort anmelden.',
        ],
        'fakten' => $fakten,
    ]);
    tsvp_mail_pruefer($abteilung, 0, 'Neue Registrierung: ' . $name, [
        'titel'  => 'Neue Registrierung zum Freischalten',
        'text'   => [$name . ' hat sich im Vereinsportal als Übungsleitung registriert. Bitte prüfe die Angaben, ergänze Lizenz und Stundensatz und schalte den Zugang frei – oder lehne die Registrierung ab.'],
        'fakten' => $fakten,
        'button' => ['Jetzt prüfen', tsvp_page_url(['bereich' => 'verwaltung', 'person' => $id])],
    ]);

    tsvp_redirect(['tsvp_msg' => 'registriert']);
}

/** Mail an die Person: Zugang freigeschaltet. */
function tsvp_mail_freigeschaltet($p)
{
    return tsvp_mail($p->email, 'Dein Zugang zum Vereinsportal ist freigeschaltet', [
        'titel'  => 'Zugang freigeschaltet',
        'name'   => strtok($p->name, ' '),
        'text'   => [
            'gute Nachrichten: Dein Zugang zum Vereinsportal des TSV Much ist jetzt freigeschaltet.',
            'Melde dich mit deiner E-Mail-Adresse und dem Passwort an, das du bei der Registrierung festgelegt hast.',
        ],
        'fakten' => ['Anmeldename' => $p->email, 'Abteilung' => $p->abteilung_id ? tsvp_abteilung_name($p->abteilung_id) : ''],
        'button' => ['Zum Vereinsportal', tsvp_page_url()],
        'ton'    => 'ok',
    ]);
}

/** Registrierung ablehnen: Eintrag löschen, Person informieren. */
function tsvp_action_registrierung_ablehnen($u)
{
    global $wpdb;
    $p = tsvp_get_benutzer(absint(tsvp_post('id')));
    if (!$p || !tsvp_ist_registrierung_offen($p) || !tsvp_darf_verwalten($u) || !tsvp_kann_person_bearbeiten($u, $p)) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tsvp_msg' => 'keine_rechte']);
    }
    $grund = sanitize_textarea_field(tsvp_post('grund'));
    $wpdb->delete(tsvp_t('benutzer'), ['id' => $p->id]);
    tsvp_mail($p->email, 'Deine Registrierung im Vereinsportal', [
        'titel'     => 'Registrierung nicht freigeschaltet',
        'name'      => strtok($p->name, ' '),
        'text'      => ['deine Registrierung im Vereinsportal des TSV Much wurde leider nicht freigeschaltet. Bei Fragen wende dich bitte an deine Abteilungsleitung oder an den Vorstand.'],
        'kommentar' => $grund,
        'ton'       => 'warn',
    ]);
    tsvp_redirect(['bereich' => 'verwaltung', 'tsvp_msg' => 'reg_abgelehnt']);
}

/** Hinweis oben in der Person, solange die Registrierung offen ist. */
function tsvp_registrierung_box($p)
{
    if (!tsvp_ist_registrierung_offen($p)) {
        return;
    }
    ?>
    <div class="tsvp-regbox">
        <strong>Neue Registrierung – wartet auf Freischaltung</strong>
        <span>Registriert am <?php echo esc_html(tsvp_datum_utc($p->registriert_am, 'd.m.Y \u\m H:i')); ?> Uhr für <?php echo esc_html($p->abteilung_id ? tsvp_abteilung_name($p->abteilung_id) : '–'); ?>. Passwort und Zustimmung zu den Nutzungsbedingungen liegen vor.</span>
        <?php if (($p->reg_notiz ?? '') !== '') : ?><span>Hinweis der Person: <em><?php echo esc_html($p->reg_notiz); ?></em></span><?php endif; ?>
        <span>Prüfe die Angaben, ergänze <strong>Lizenz</strong> und ggf. Führungszeugnis und tippe unten auf <strong>„Speichern & freischalten“</strong>.</span>
    </div>
    <?php
}

/** Ablehnen-Formular unter der Person. */
function tsvp_registrierung_ablehnen_form($p)
{
    if (!tsvp_ist_registrierung_offen($p)) {
        return;
    }
    ?>
    <details class="tsvp-card tsvp-regab">
        <summary>Registrierung ablehnen</summary>
        <form method="post" class="tsvp-form">
            <?php tsvp_form_fields('registrierung_ablehnen'); ?>
            <input type="hidden" name="id" value="<?php echo (int) $p->id; ?>">
            <p class="tsvp-muted">Der Eintrag wird gelöscht und <?php echo esc_html($p->name); ?> bekommt eine kurze E-Mail.</p>
            <label>Begründung <small>optional, steht in der E-Mail</small><textarea name="grund" rows="2"></textarea></label>
            <button class="tsvp-btn tsvp-btn--danger">Registrierung ablehnen</button>
        </form>
    </details>
    <?php
}
