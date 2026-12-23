<?php
if (!defined('ABSPATH')) {
    exit;
}

/* ------------------------------------------------------------------ */
/* Kleine Bausteine                                                    */
/* ------------------------------------------------------------------ */

function tsvp_form_fields($action)
{
    echo '<input type="hidden" name="tsvp_action" value="' . esc_attr($action) . '">';
    echo '<input type="hidden" name="_tsvp" value="' . esc_attr(tsvp_nonce($action)) . '">';
}

function tsvp_abteilung_options($selected = 0, $leer = 'Gesamtverein')
{
    $out = $leer !== null ? '<option value="0">' . esc_html($leer) . '</option>' : '';
    foreach (tsvp_abteilungen() as $id => $name) {
        $out .= '<option value="' . (int) $id . '"' . selected((int) $selected, $id, false) . '>' . esc_html($name) . '</option>';
    }
    return $out;
}

function tsvp_back($label, $args)
{
    echo '<a class="tsvp-back" href="' . tsvp_link($args) . '">← ' . esc_html($label) . '</a>';
}

function tsvp_empty($titel, $text = '')
{
    echo '<div class="tsvp-empty"><strong>' . esc_html($titel) . '</strong>' . ($text ? '<p>' . esc_html($text) . '</p>' : '') . '</div>';
}

function tsvp_notice()
{
    if (empty($_GET['tsvp_msg'])) {
        return;
    }
    $m = [
        'abgemeldet'        => ['ok', 'Du wurdest abgemeldet.'],
        'vertrag_vorhanden'    => ['warn', 'Es gibt schon einen laufenden Vertrag. Lösche ihn zuerst, wenn ein neuer abgeschlossen werden soll.'],
        'todo_erledigt'        => ['ok', 'Erledigt – gut gemacht! ✓'],
        'hochgeladen_niemand'  => ['warn', 'Protokoll hochgeladen – es wurde aber niemand informiert (keine aktive Abteilungsleitung mit E-Mail gefunden).'],
        'hochgeladen_info'     => ['ok', 'Protokoll hochgeladen – alle Abteilungsleitungen wurden per E-Mail informiert.'],
        'anliegen_gesendet'    => ['ok', 'Dein Anliegen ist beim Vorstand – alle Vorstandsmitglieder wurden per E-Mail informiert.'],
        'anliegen_antwort'     => ['ok', 'Gesendet.'],
        'foto_gespeichert'     => ['ok', 'Foto gespeichert.'],
        'alt_ueberwiesen'      => ['ok', 'Als überwiesen markiert. Die Person wurde per E-Mail informiert, falls eine Adresse hinterlegt ist.'],
        'alt_verbucht'         => ['ok', 'Als verbucht markiert.'],
        'alt_geloescht'        => ['ok', 'Eintrag gelöscht.'],
        'alt_geloescht_mehr'   => ['ok', 'Die ausgewählten Einträge wurden gelöscht.'],
        'aufn_sammel_status'   => ['ok', 'Status der ausgewählten Anträge aktualisiert.'],
        'aufn_sammel_geloescht'=> ['ok', 'Die ausgewählten Anträge wurden gelöscht.'],
        'besch_import_ok'      => ['ok', 'Mitgliederliste aktualisiert.'],
        'abtl_gesendet'        => ['ok', 'Mitgliederlisten verschickt.'],
        'eingereicht_fb_knapp' => ['ok', 'Abrechnung eingereicht. Hinweis: Damit sind über 80 % des Übungsleiterfreibetrags für dieses Jahr erreicht.'],
        'eingereicht_fb_ueber' => ['error', 'Abrechnung eingereicht – damit liegst du über dem Übungsleiterfreibetrag für dieses Jahr. Abteilungsleitung und Vorstand sind informiert.'],
        'person_geloescht'     => ['ok', 'Die Person wurde gelöscht.'],
        'person_anonymisiert'  => ['ok', 'Zugang und persönliche Daten wurden gelöscht. Der Name bleibt nur an den bisherigen Belegen stehen.'],
        'abr_sammel'           => ['ok', 'Die ausgewählten Einträge sind als erledigt markiert.'],
        'abr_sammel_keine'     => ['error', 'Keiner der ausgewählten Einträge war freigegeben – nur freigegebene lassen sich als ausgezahlt bzw. verbucht markieren.'],
        'abtl_fehler'          => ['error', 'Nicht alle Listen konnten verschickt werden – siehe Verwaltung → Versendete E-Mails.'],
        'jubi_gesendet'        => ['ok', 'Jubiläumslisten an die Abteilungsleitungen verschickt.'],
        'jubi_keine'           => ['error', 'Keine Abteilung mit Abteilungsleitung und Anlässen – nichts verschickt.'],
        'abtl_leer'            => ['error', 'Für diese Abteilung stehen keine Mitglieder in der Liste.'],
        'besch_import_datei'   => ['err', 'Bitte den Excel-Export (.xlsx) aus MeinVerein auswählen.'],
        'besch_import_leer'    => ['err', 'In der Datei wurden keine Mitglieder gefunden.'],
        'besch_import_spalten' => ['err', 'Die Spalten „Nachname“ und „Vorname“ fehlen – ist das der Export „Aktuelle Mitglieder“?'],
        'besch_vorlage_ok'     => ['ok', 'Vorlage gespeichert.'],
        'besch_vorlage_datei'  => ['err', 'Bitte eine Word-Datei (.docx) auswählen.'],
        'besch_keine_vorlage'  => ['err', 'Für diese Bescheinigung ist noch keine Vorlage hochgeladen.'],
        'besch_geloescht'      => ['ok', 'Eintrag gelöscht.'],
        'besch_nicht_mehr'     => ['err', 'Diese Person ist nicht mehr in der Mitgliederliste – die Bescheinigung kann nicht neu erstellt werden.'],
        'sitzung_versendet'    => ['ok', 'E-Mail verschickt.'],
        'sitzung_gespeichert'  => ['ok', 'Entwurf gespeichert.'],
        'sitzung_geloescht'    => ['ok', 'Entwurf gelöscht.'],
        'sitzung_fertig'       => ['warn', 'Dieses Protokoll ist bereits abgeschlossen.'],
        'sitzung_unvollstaendig' => ['err', 'Zum Abschließen brauchen Datum und mindestens ein Tagesordnungspunkt.'],
        'sitzung_keine_vorlage' => ['err', 'Für die Word-Datei bitte zuerst unter „Protokolle“ das Geschäftspapier hochladen.'],
        'sitzung_vorlage_ok'   => ['ok', 'Geschäftspapier gespeichert.'],
        'sitzung_abgeschlossen' => ['ok', 'Protokoll abgeschlossen und unter „Protokolle“ abgelegt.'],
        'sitzung_pdf_neu' => ['ok', 'PDF mit der aktuellen Vorlage neu erzeugt – unter „Protokolle“ liegt jetzt die neue Fassung.'],
        'besch_keine_art'      => ['err', 'Bitte mindestens eine Bescheinigung ankreuzen.'],
        'besch_kein_mitglied'  => ['err', 'Bitte ein Mitglied aus der Vorschlagsliste auswählen.'],
        'alt_offen'            => ['ok', 'Status auf „offen“ zurückgesetzt.'],
        'alt_fehler'           => ['err', 'Der Eintrag konnte nicht geändert werden.'],
        'alt_freigegeben'      => ['ok', 'Freigegeben durch den Vorstand und archiviert. Der alte Freigabe-Link der Abteilungsleitung ist damit gesperrt.'],
        'alt_schon_frei'       => ['err', 'Diese Abrechnung wurde inzwischen schon freigegeben.'],
        'foto_geloescht'       => ['ok', 'Foto entfernt.'],
        'foto_fehler'          => ['err', 'Das Foto konnte nicht verarbeitet werden. Bitte ein JPG- oder PNG-Bild (max. 20 MB) wählen.'],
        'nachweis_hochgeladen' => ['ok', 'Kopie der Lizenz hochgeladen.'],
        'nachweis_geloescht'   => ['ok', 'Kopie gelöscht.'],
        'registriert'       => ['ok', 'Danke für deine Registrierung! Deine Abteilungsleitung bzw. der Vorstand schaltet deinen Zugang frei – du bekommst dann eine E-Mail.'],
        'reg_wartet'        => ['warn', 'Deine Registrierung ist eingegangen, wurde aber noch nicht freigeschaltet. Du bekommst eine E-Mail, sobald es so weit ist.'],
        'reg_vorhanden'     => ['err', 'Für diese E-Mail-Adresse gibt es schon einen Zugang. Melde dich an oder nutze „Passwort vergessen?“.'],
        'reg_zustimmung'    => ['err', 'Bitte stimme den Nutzungsbedingungen und dem Datenschutzhinweis zu.'],
        'reg_spam'          => ['err', 'Das hat nicht geklappt. Bitte fülle das Formular noch einmal aus.'],
        'reg_fehler'        => ['err', 'Die Registrierung konnte nicht gespeichert werden. Bitte versuche es später noch einmal.'],
        'reg_abgelehnt'     => ['ok', 'Registrierung abgelehnt – die Person wurde per E-Mail informiert.'],
        'freigeschaltet'    => ['ok', 'Zugang freigeschaltet – die Person wurde per E-Mail informiert und kann sich jetzt anmelden.'],
        'sitzung'           => ['err', 'Das Formular war zu lange offen. Bitte versuche es noch einmal.'],
        'login'             => ['err', 'Bitte melde dich an.'],
        'login_falsch'      => ['err', 'E-Mail oder Passwort ist falsch.'],
        'gesperrt'          => ['err', 'Zu viele Fehlversuche. Bitte warte 15 Minuten.'],
        'token'             => ['err', 'Der Link ist ungültig oder abgelaufen. Fordere hier einfach einen neuen an.'],
        'pw_kurz'           => ['err', 'Das Passwort ist nicht sicher genug: 8–128 Zeichen, Groß- und Kleinbuchstaben, mindestens eine Zahl und ein Sonderzeichen.'],
        'pw_ungleich'       => ['err', 'Die beiden Passwörter stimmen nicht überein.'],
        'pw_falsch'         => ['err', 'Das aktuelle Passwort ist falsch.'],
        'pw_gesetzt'        => ['ok', 'Dein Passwort ist gespeichert – willkommen im Vereinsportal!'],
        'link_gesendet'     => ['ok', 'Falls die Adresse bei uns hinterlegt ist, ist ein Link unterwegs. Schau auch im Spam-Ordner nach.'],
        'gespeichert'       => ['ok', 'Gespeichert.'],
        'eingereicht'       => ['ok', 'Eingereicht – die zuständige Person wurde per E-Mail benachrichtigt.'],
        'status'            => ['ok', 'Status aktualisiert.'],
        'geloescht'         => ['ok', 'Gelöscht.'],
        'hochgeladen'       => ['ok', 'Dokument hochgeladen.'],
        'keine_rechte'      => ['err', 'Dafür fehlen dir die Rechte.'],
        'pflicht'           => ['err', 'Bitte fülle alle Pflichtfelder aus.'],
        'positionen'        => ['err', 'Bitte trag bei mindestens einem Trainingstag die Stunden ein (höchstens 12 Stunden pro Tag).'],
        'monat_passt'       => ['err', 'Abrechnen kannst du Tage ab Januar des Vorjahres bis zum Ende des laufenden Quartals.'],
        'entwurf'           => ['ok', 'Zwischengespeichert. Deine Einträge sind gesichert – du kannst jederzeit hier weitermachen.'],
        'backup_pw'         => ['err', 'Bitte ein Passwort mit mindestens 8 Zeichen eingeben und zweimal gleich wiederholen.'],
        'backup_fehler'     => ['err', 'Das Backup konnte nicht erstellt werden.'],
        'entwurf_weg'       => ['ok', 'Der Zwischenstand wurde gelöscht.'],
        'minijob_monat'     => ['err', 'Als Minijobber rechnest du monatlich ab: Bitte reich jeden Monat als eigene Abrechnung ein.'],
        'minijob_zeiten'    => ['err', 'Bitte prüfe die Zeiten: Bei jedem Arbeitstag braucht es Beginn und Ende, und das Ende muss nach dem Beginn liegen.'],
        'nur_minijob'       => ['err', 'Als Vorstandsmitglied kannst du nur als Minijobber abrechnen oder in einer Abteilung, in der du als Übungsleiter eingetragen bist.'],
        'quartal_mischen'   => ['err', 'Eine Abrechnung kann nur Monate aus einem Quartal enthalten. Bitte reich die anderen Monate getrennt ein.'],
        'fahrt'             => ['err', 'Bitte prüfe die Fahrtkosten: Anzahl Tage (höchstens so viele wie Trainingstage) und Kilometer angeben.'],
        'unterschrift'      => ['err', 'Bitte unterschreibe im Unterschriftenfeld.'],
        'positionen_antrag' => ['err', 'Bitte gib für jeden Beleg einen Verwendungszweck und einen Betrag an.'],
        'kurs_datum'        => ['err', 'Das Kursende liegt vor dem Kursbeginn.'],
        'kurs_teilnehmer'   => ['err', 'Bitte gib mindestens eine teilnehmende Person an.'],
        'kein_satz'         => ['err', 'Für dich ist noch kein Stundensatz hinterlegt. Bitte wende dich an deine Abteilungsleitung.'],
        'doppelt'           => ['err', 'Für mindestens einen dieser Monate hast du bereits eine Abrechnung eingereicht.'],
        'kommentar'         => ['err', 'Bitte gib bei einer Ablehnung eine kurze Begründung an.'],
        'upload'            => ['err', 'Die Datei konnte nicht hochgeladen werden. Erlaubt sind PDF, Bilder und Office-Dateien bis 20 MB.'],
        'korr_ok'               => ['ok', 'Korrektur gespeichert. Sie steht mit deinem Namen auf dem Beleg.'],
        'korr_nichts'           => ['info', 'Es wurde nichts geändert.'],
        'korr_satz'             => ['err', 'Bitte einen gültigen Stundensatz eintragen.'],
        'aufnahme_korrigiert'   => ['ok', 'Änderungen gespeichert. Sie sind im Antrag vermerkt.'],
        'aufnahme_unveraendert' => ['info', 'Es wurde nichts geändert.'],
        'iban'              => ['err', 'Die IBAN ist nicht gültig. Bitte prüfe sie noch einmal.'],
        'email'             => ['err', 'Bitte gib eine gültige E-Mail-Adresse an.'],
        'email_vergeben'    => ['err', 'Diese E-Mail-Adresse hat bereits einen Zugang.'],
        'eingeladen'        => ['ok', 'Gespeichert und E-Mail mit Zugangslink verschickt.'],
        'mail_fehler'       => ['err', 'Gespeichert, aber die E-Mail konnte nicht verschickt werden. Prüfe den Mailversand von WordPress (z. B. mit einem SMTP-Plugin).'],
        'abteilung_belegt'  => ['err', 'Der Abteilung sind noch Personen zugeordnet – sie kann nicht gelöscht werden.'],
        'abteilung_fehlt'   => ['err', 'Eine Abteilungsleitung braucht eine Abteilung.'],
        'datum'             => ['err', 'Bitte ein gültiges Datum eingeben.'],
        'vertrag_bezeichnung'    => ['err', 'Bitte gib die Tätigkeit bzw. genaue Bezeichnung an.'],
        'vertrag_gestartet'      => ['ok', 'Der Vertrag wurde vorbereitet und per E-Mail zum Ausfüllen und Unterschreiben verschickt.'],
        'vertrag_daten'          => ['err', 'Bitte fülle Name, Vorname, Straße, Ort, Geburtsdatum und E-Mail vollständig aus.'],
        'vertrag_selbstauskunft' => ['err', 'Bitte kreuze bei der Selbstauskunft an, was auf dich zutrifft (bei Selbstständigkeit mit Finanzamt und Steuernummer).'],
        'vertrag_lizenz'         => ['err', 'Bitte kreuze deine Qualifikation/Lizenz an.'],
        'vertrag_vertreter'      => ['err', 'Bitte gib den Namen des gesetzlichen Vertreters an.'],
        'vertrag_unterschrieben' => ['ok', 'Danke! Dein Vertrag ist unterschrieben – jetzt unterschreibt die Abteilungsleitung für den Verein.'],
        'vertrag_gueltig'        => ['ok', 'Unterschrieben – der Vertrag ist jetzt gültig.'],
        'vertrag_hochgeladen'    => ['ok', 'Der Vertrag wurde hinterlegt.'],
        'zustimmung_fehlt'  => ['err', 'Bitte setze beide Häkchen, um das Portal zu nutzen.'],
        'zustimmung_ok'     => ['ok', 'Danke! Viel Spaß mit dem Vereinsportal.'],
        'hallen_alle_ok'        => ['ok', 'Die Übersicht wurde an alle Abteilungsleitungen verschickt.'],
        'hallen_test_ok'        => ['ok', 'Test-Mail verschickt. Schau bei der Abteilungsleitung (oder im Spam-Ordner) nach.'],
        'hallen_keine_daten'    => ['err', 'Im Hallenplan wurde im Portal noch nichts gespeichert. Trag zuerst eine Sperrung ein (oder importiere die Sperrliste).'],
        'hallen_keine_sperrung' => ['err', 'In den nächsten 60 Tagen gibt es keine Sperrung – für den Test bitte eine eintragen.'],
        'hallen_keine_al'       => ['err', 'Für diese Abteilung ist keine aktive Abteilungsleitung mit E-Mail-Adresse hinterlegt.'],
        'mail_test_ok'      => ['ok', 'Gespeichert und Test-Mail an dich verschickt – schau in dein Postfach (auch im Spam-Ordner).'],
        'fz_angefordert'    => ['ok', 'Angefordert – der Vorstand hat ein ToDo bekommen und erstellt die Bestätigung.'],
        'person_angaben'    => ['err', 'Bitte Geburtsdatum, Straße, PLZ und Ort ausfüllen.'],
        'fz_anf_daten'      => ['err', 'Für die Bestätigung fehlen noch Geburtsdatum oder Anschrift – bitte ergänzen.'],
        'fz_anf_schon'      => ['warn', 'Die Bestätigung ist bereits angefordert und liegt beim Vorstand.'],
        'fz_erstellt'       => ['ok', 'Bestätigung erstellt – ToDo ist erledigt.'],
        'fz_gesendet'       => ['ok', 'Bestätigung per E-Mail verschickt – ToDo ist erledigt.'],
        'fz_mail_fehler'    => ['err', 'Die E-Mail konnte nicht verschickt werden.'],
        'fz_datum'          => ['err', 'Bitte gib an, wann das Führungszeugnis eingesehen wurde (nicht in der Zukunft).'],
        'sitzung_datum'     => ['err', 'Bitte gib das Datum der Sitzung an.'],
        'abteilung_waehlen' => ['err', 'Bitte wähle die Abteilung aus, die das Dokument sehen soll.'],
        'selbst'            => ['err', 'Du kannst dich nicht selbst deaktivieren oder deine eigene Rolle ändern.'],
        'ansicht_an'        => ['ok', 'Du bist jetzt als diese Person angemeldet und kannst alles tun, was sie kann. Oben kommst du jederzeit zurück.'],
        'ansicht_aus'       => ['ok', 'Du bist wieder in der Vorstandsansicht.'],
        'ansicht_gesperrt'  => ['err', 'In der Vorschau kannst du nichts ändern. Wechsle zurück zur Vorstandsansicht, um zu speichern.'],
        'aufnahme_frei'     => ['ok', 'Antrag vollständig freigegeben – der Vorstand (info@tsv-much.de) wurde per E-Mail informiert.'],
        'aufnahme_teil'     => ['ok', 'Deine Freigabe ist gespeichert. Es fehlt noch die Zustimmung weiterer Abteilungen.'],
        'vertrag_erinnert'  => ['ok', 'Die Abteilungsleitung wurde per E-Mail erinnert – mit persönlichem Link zum Unterschreiben.'],
        'vertrag_erinnert_niemand' => ['err', 'Es ist niemand mit E-Mail-Adresse hinterlegt, der für den Verein unterschreiben kann.'],
        'aufn_erinnert'     => ['ok', 'Die Abteilungsleitung wurde per E-Mail erinnert.'],
        'aufn_erinnert_niemand' => ['err', 'Für diese Sportart ist keine Abteilungsleitung mit E-Mail-Adresse hinterlegt.'],
        'aufnahme_fehler'   => ['err', 'Der Antrag konnte nicht gespeichert werden. Bitte versuche es noch einmal.'],
    ];
    $key = sanitize_key($_GET['tsvp_msg']);
    if (!isset($m[$key])) {
        return;
    }
    echo '<div class="tsvp-notice tsvp-notice--' . $m[$key][0] . '" role="status">' . esc_html($m[$key][1]) . '</div>';
}

/* ------------------------------------------------------------------ */
/* Einstieg                                                            */
/* ------------------------------------------------------------------ */

function tsvp_render_portal()
{
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return '<p>[Vereinsportal]</p>';
    }
    ob_start();
    echo '<div class="tsvp" id="tsvp">';
    $u = tsvp_current_user();
    if (isset($_GET['vertrag']) || isset($_GET['vertrag_fertig'])) {
        // Persönlicher Vertragslink aus der E-Mail – funktioniert ohne Anmeldung
        tsvp_view_vertrag_link();
    } elseif (isset($_GET['vertrag_verein']) || isset($_GET['vertrag_verein_fertig'])) {
        // Persönlicher Link zur Vereinsunterschrift – ohne Anmeldung, nur dieser Vertrag
        tsvp_view_vertrag_verein_link();
    } elseif (isset($_GET['aufnahme']) || isset($_GET['aufnahme_fertig'])) {
        // Persönlicher Freigabe-Link für einen Aufnahmeantrag – ohne Anmeldung, nur dieser Antrag
        tsvp_view_aufnahme_link();
    } elseif (!$u) {
        tsvp_view_login();
    } else {
        tsvp_view_app($u);
    }
    echo '</div>';
    return ob_get_clean();
}

/* ------------------------------------------------------------------ */
/* Anmeldung                                                           */
/* ------------------------------------------------------------------ */

function tsvp_view_login()
{
    $ansicht = isset($_GET['ansicht']) ? sanitize_key($_GET['ansicht']) : '';
    echo '<div class="tsvp-auth"><div class="tsvp-card tsvp-auth__card">';
    echo '<div class="tsvp-auth__brand"><img class="tsvp-logo" src="' . esc_url(TSVP_URL . 'assets/logo.png') . '" alt="TSV Much" width="47" height="64"><div><strong>Vereinsportal</strong><span>' . esc_html(get_bloginfo('name')) . '</span></div></div>';
    tsvp_notice();

    if ($ansicht === 'passwort') {
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        $u     = tsvp_user_by_token($token);
        if (!$u) {
            echo '<div class="tsvp-notice tsvp-notice--err">Der Link ist ungültig oder abgelaufen.</div>';
            echo '<p><a class="tsvp-btn tsvp-btn--primary tsvp-btn--block" href="' . tsvp_link(['ansicht' => 'vergessen']) . '">Neuen Link anfordern</a></p>';
        } else { ?>
            <h2>Hallo <?php echo esc_html(strtok($u->name, ' ')); ?>!</h2>
            <p class="tsvp-muted">Lege jetzt dein Passwort für das Vereinsportal fest. Anmelden wirst du dich mit <strong><?php echo esc_html($u->email); ?></strong>.</p>
            <form method="post" class="tsvp-form">
                <?php tsvp_form_fields('passwort_setzen'); ?>
                <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
                <label>Neues Passwort<input type="password" name="passwort" minlength="8" maxlength="128" required autocomplete="new-password" data-pw-neu></label>
                <label>Passwort wiederholen<input type="password" name="passwort2" minlength="8" maxlength="128" required autocomplete="new-password" data-pw-wdh></label>
                <?php tsvp_passwort_check(); ?>
                <button class="tsvp-btn tsvp-btn--primary tsvp-btn--block">Passwort speichern</button>
            </form>
        <?php }
    } elseif ($ansicht === 'registrieren') {
        tsvp_view_registrieren();
    } elseif ($ansicht === 'vergessen') { ?>
        <h2>Passwort vergessen?</h2>
        <p class="tsvp-muted">Gib deine E-Mail-Adresse ein. Wir schicken dir einen Link, mit dem du ein neues Passwort festlegst.</p>
        <form method="post" class="tsvp-form">
            <?php tsvp_form_fields('passwort_vergessen'); ?>
            <label>E-Mail<input type="email" name="email" required autocomplete="username"></label>
            <button class="tsvp-btn tsvp-btn--primary tsvp-btn--block">Link anfordern</button>
        </form>
        <p class="tsvp-small"><a href="<?php echo tsvp_link(); ?>">Zurück zur Anmeldung</a></p>
    <?php } else { ?>
        <h2>Anmelden</h2>
        <form method="post" class="tsvp-form">
            <?php tsvp_form_fields('login'); ?>
            <?php foreach (tsvp_login_ziel($_GET) as $k => $w) : ?><input type="hidden" name="ziel_<?php echo esc_attr($k); ?>" value="<?php echo esc_attr($w); ?>"><?php endforeach; ?>
            <label>E-Mail<input type="email" name="email" required autocomplete="username"></label>
            <label>Passwort<input type="password" name="passwort" required autocomplete="current-password"></label>
            <button class="tsvp-btn tsvp-btn--primary tsvp-btn--block">Anmelden</button>
        </form>
        <p class="tsvp-small"><a href="<?php echo tsvp_link(['ansicht' => 'vergessen']); ?>">Passwort vergessen?</a></p>
        <p class="tsvp-small tsvp-muted">Noch keinen Zugang? <a href="<?php echo tsvp_link(['ansicht' => 'registrieren']); ?>"><strong>Jetzt registrieren</strong></a> – deine Abteilungsleitung bzw. der Vorstand schaltet dich dann frei.</p>
        <p class="tsvp-small tsvp-wplogin"><a href="<?php echo tsvp_link(['tsvp_wp_login' => 1]); ?>">Als Admin mit WordPress anmelden</a></p>
    <?php }
    echo '</div></div>';
}

/* ------------------------------------------------------------------ */
/* App-Rahmen                                                          */
/* ------------------------------------------------------------------ */

function tsvp_menu($u)
{
    $m = ['start' => 'Start', 'organigramm' => 'Organigramm'];
    if (tsvp_darf_dokumente($u)) {
        $m['dokumente'] = 'Protokolle';
    }
    if (tsvp_is_vorstand($u)) {
        $m['abteilungen'] = 'Abteilungen';
    }
    // Auszahlungsanträge liegen mit im Reiter „Abrechnungen“ (Umschalter oben).
    $m['hallen'] = 'Hallen';
    $m['abrechnungen'] = 'Abrechnungen';
    if (tsvp_darf_aufnahmen($u)) {
        $m['aufnahmen'] = 'Aufnahmen';
    }
    if (tsvp_darf_anliegen($u)) {
        $m['anliegen'] = 'Anliegen';
    }
    if (tsvp_darf_todos($u)) {
        $m['todos'] = "ToDo's";
    }
    if (function_exists('tsvp_darf_bescheinigungen') && tsvp_darf_bescheinigungen($u)) {
        $m['bescheinigungen'] = 'Bescheinigungen';
        $m['bestandsdaten'] = 'Bestandsdaten';
    }
    if (tsvp_darf_verwalten($u)) {
        // Abteilungsleitungen verwalten hier nur ihre Übungsleitungen – daher dort „Übungsleiter“
        $m['verwaltung'] = tsvp_is_vorstand($u) ? 'Verwaltung' : 'Übungsleiter';
    }
    if (tsvp_is_vorstand($u) || tsvp_is_al($u)) {
        $m['textilien'] = 'Textilien bestellen'; // externe Anfrageseite (neuer Tab)
    }
    return $m;
}

/** Ziel eines Menüpunkts (externe Seiten öffnen in neuem Tab). */
function tsvp_menu_href($key)
{
    if ($key === 'textilien') {
        return esc_url(apply_filters('tsvp_textilien_url', 'https://werbebeschriftungen-gertz.de/Angebot-Anfrage')) . '" target="_blank" rel="noopener';
    }
    return tsvp_link(['bereich' => $key]);
}

function tsvp_view_app($u)
{
    if (tsvp_braucht_zustimmung($u)) {
        tsvp_view_zustimmung($u);
        return;
    }
    $bereich = isset($_GET['bereich']) ? sanitize_key($_GET['bereich']) : 'start';
    $menu    = tsvp_menu($u);
    $nav_aktiv = in_array($bereich, ['auszahlungen', 'kurse'], true) ? 'abrechnungen' : $bereich;
    if (!isset($menu[$bereich]) && !in_array($bereich, ['konto', 'auszahlungen', 'kurse', 'hilfe', 'vertrag'], true)) {
        $bereich = 'start';
    }
    $rolle = tsvp_rolle_label($u);
    if ($u->abteilung_id) {
        $rolle .= ' · ' . tsvp_abteilung_name($u->abteilung_id);
    }
    if (tsvp_in_ansicht($u)) {
        $rolle .= ' (Vorschau)';
    }
    ?>
    <header class="tsvp-header">
        <a class="tsvp-brand" href="<?php echo tsvp_link(); ?>">
            <img class="tsvp-logo" src="<?php echo esc_url(TSVP_URL . 'assets/logo.png'); ?>" alt="TSV Much" width="34" height="46">
            <span><strong>Vereinsportal</strong><span><?php echo esc_html(get_bloginfo('name')); ?></span></span>
        </a>
        <div class="tsvp-user">
            <?php if (tsvp_is_vorstand($u) && !tsvp_in_ansicht($u)) : ?>
                <a class="tsvp-btn tsvp-btn--sm tsvp-mv-btn" href="<?php echo esc_url(apply_filters('tsvp_meinverein_url', 'https://www.buhl.de/mein-buhlkonto/?buhlparam=1050205&is_meinverein=1&bK_source=https%3A%2F%2Fwww.google.com%2F&bK_medium=organic&bK_campaign=%2F&bK_term&cookie_created=1734029310447&last_clickid=Cj0KCQiAqL28BhCrARIsACYJvkdUswrL2GEHcaZ_iYoiR29nR1MS45RD-PfpsnsesHcPdS2Ccf4Y0kYaAvJLEALw_wcB&_gl=1%2A1626w65%2A_gcl_aw%2AR0NMLjE3Mzc0ODQxMzUuQ2owS0NRaUFxTDI4QmhDckFSSXNBQ1lKdmtkVXN3ckwyR0VIY2FaX2lZb2lSMjluUjFNUzQ1UkQtUGZwc25zZXNIY1BkUzJDY2Y0WTBrWWFBdkpMRUFMd193Y0I.%2A_gcl_au%2AMTA2OTIzOTU1Ni4xNzM0MDI1NzEx')); ?>" target="_blank" rel="noopener" title="WISO MeinVerein in neuem Tab öffnen">MeinVerein <span aria-hidden="true">↗</span></a>
            <?php endif; ?>
            <?php if ((tsvp_is_vorstand($u) || tsvp_is_al($u)) && !tsvp_in_ansicht($u)) : ?>
                <a class="tsvp-btn tsvp-btn--sm tsvp-mv-btn" href="<?php echo esc_url(apply_filters('tsvp_textilien_url', 'https://werbebeschriftungen-gertz.de/Angebot-Anfrage')); ?>" target="_blank" rel="noopener" title="Textilien anfragen – öffnet in neuem Tab">Textilien bestellen <span aria-hidden="true">↗</span></a>
            <?php endif; ?>
            <a class="tsvp-user__name<?php echo $bereich === 'konto' ? ' is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'konto']); ?>">
                <?php echo tsvp_avatar($u); ?>
                <span><?php echo esc_html($u->name); ?><small><?php echo esc_html($rolle); ?></small></span>
            </a>
            <a class="tsvp-hilfe-btn<?php echo $bereich === 'hilfe' ? ' is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'hilfe']); ?>" title="Anleitung" aria-label="Anleitung"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.5-2.7 4.1"/><circle cx="12" cy="17.6" r=".6" fill="currentColor"/></svg></a>
            <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['tsvp_logout' => 1, 'n' => tsvp_nonce('logout')]); ?>"<?php echo tsvp_via_wordpress() ? ' title="Meldet dich nur im Portal ab – WordPress bleibt angemeldet"' : ''; ?>>Abmelden</a>
        </div>
    </header>
    <nav class="tsvp-nav" aria-label="Bereiche">
        <?php $anl_neu = isset($menu['anliegen']) ? tsvp_anliegen_ungelesen_anzahl($u) : 0;
        $todo_dringend = isset($menu['todos']) ? tsvp_todos_dringend_anzahl($u) : 0;
        // Handy: bei vielen Menüpunkten unten nur die wichtigsten, der Rest unter „Mehr“
        $haupt = count($menu) > 7 ? ['start', 'abrechnungen', 'anliegen', 'todos'] : array_keys($menu);
        $neben = array_diff(array_keys($menu), $haupt);
        $zahl  = function ($key) use ($anl_neu, $todo_dringend) {
            $n = $key === 'anliegen' ? $anl_neu : ($key === 'todos' ? $todo_dringend : 0);
            return $n ? '<span class="tsvp-nav__zahl">' . (int) $n . '</span>' : '';
        };
        foreach ($menu as $key => $label) : ?>
            <a href="<?php echo tsvp_menu_href($key); ?>" class="<?php echo trim(($key === $nav_aktiv ? 'is-active' : '') . (in_array($key, $neben, true) ? ' tsvp-nav__neben' : '') . ($key === 'textilien' ? ' tsvp-nav__nurmobil' : '')); ?>"<?php echo $key === $nav_aktiv ? ' aria-current="page"' : ''; ?>><?php echo tsvp_nav_icon($key); ?><?php echo $key === 'anliegen' && $anl_neu ? '<span class="tsvp-nav__zahl" title="' . (int) $anl_neu . ' neu">' . (int) $anl_neu . '</span>' : ''; ?><?php echo $key === 'todos' && $todo_dringend ? '<span class="tsvp-nav__zahl" title="' . (int) $todo_dringend . ' zu erledigen">' . (int) $todo_dringend . '</span>' : ''; ?><span class="tsvp-nav__lang"><?php echo esc_html($label); ?></span><span class="tsvp-nav__kurz"><?php echo esc_html(['abrechnungen' => 'Abrechnung', 'abteilungen' => 'Abteilung'][$key] ?? $label); ?></span></a>
            <?php $unter = $key === $nav_aktiv ? tsvp_menu_unter($u, $key, $bereich) : [];
            if ($unter) : ?>
                <div class="tsvp-nav__unter">
                    <?php foreach ($unter as $tl) : ?>
                        <a href="<?php echo tsvp_link($tl[1]); ?>" class="tsvp-nav__sub<?php echo $tl[2] ? ' is-aktiv' : ''; ?>"<?php echo $tl[2] ? ' aria-current="page"' : ''; ?>><?php echo esc_html($tl[0]); ?><?php echo !empty($tl[3]) ? ' <span class="tsvp-chipzahl" title="Fehlgeschlagen in den letzten 7 Tagen">' . (int) $tl[3] . '</span>' : ''; ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($neben) : $neben_aktiv = in_array($nav_aktiv, $neben, true); $neben_zahl = array_sum(array_map(function ($k) use ($anl_neu, $todo_dringend) { return $k === 'anliegen' ? $anl_neu : ($k === 'todos' ? $todo_dringend : 0); }, $neben)); ?>
            <button type="button" class="tsvp-nav__mehr<?php echo $neben_aktiv ? ' is-active' : ''; ?>" aria-expanded="false" aria-controls="tsvp-mehr" data-nav-mehr>
                <svg class="tsvp-nav__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg><?php echo $neben_zahl ? '<span class="tsvp-nav__zahl">' . (int) $neben_zahl . '</span>' : ''; ?><span class="tsvp-nav__kurz">Mehr</span>
            </button>
            <div class="tsvp-nav__panel" id="tsvp-mehr" hidden>
                <?php foreach ($neben as $key) : ?>
                    <a href="<?php echo tsvp_menu_href($key); ?>" class="<?php echo $key === $nav_aktiv ? 'is-active' : ''; ?>"><?php echo tsvp_nav_icon($key); ?><span><?php echo esc_html($menu[$key]); ?></span><?php echo $zahl($key); ?></a>
                <?php endforeach; ?>
                <a href="<?php echo tsvp_link(['bereich' => 'hilfe']); ?>"><?php echo tsvp_nav_icon('hilfe'); ?><span>Anleitung</span></a>
            </div>
        <?php endif; ?>
        <a href="<?php echo tsvp_link(['bereich' => 'hilfe']); ?>" class="tsvp-nav__hilfe<?php echo $bereich === 'hilfe' ? ' is-active' : ''; ?>"<?php echo $bereich === 'hilfe' ? ' aria-current="page"' : ''; ?>><?php echo tsvp_nav_icon('hilfe'); ?><span class="tsvp-nav__lang">Anleitung</span></a>
    </nav>
    <main class="tsvp-main">
        <?php
        tsvp_ansicht_balken($u);
        tsvp_notice();
        switch ($bereich) {
            case 'abrechnungen':
                tsvp_view_abrechnungen($u);
                break;
            case 'auszahlungen':
                tsvp_view_auszahlungen($u);
                break;
            case 'aufnahmen':
                tsvp_view_aufnahmen($u);
                break;
            case 'kurse':
                tsvp_view_kurse($u);
                break;
            case 'hilfe':
                tsvp_view_hilfe($u);
                break;
            case 'organigramm':
                tsvp_view_organigramm($u);
                break;
            case 'dokumente':
                if (isset($_GET['sitzung']) && function_exists('tsvp_view_sitzung')) {
                    tsvp_view_sitzung($u, $_GET['sitzung'] === 'neu' ? 'neu' : absint($_GET['sitzung']));
                    break;
                }
                tsvp_view_dokumente($u);
                break;
            case 'abteilungen':
                tsvp_view_abteilungen_uebersicht($u);
                break;
            case 'verwaltung':
                tsvp_view_verwaltung($u);
                break;
            case 'konto':
                tsvp_view_konto($u);
                break;
            case 'vertrag':
                tsvp_view_vertrag($u, absint($_GET['id'] ?? 0));
                break;
            case 'hallen':
                tsvp_view_hallen($u);
                break;
            case 'anliegen':
                tsvp_view_anliegen($u);
                break;
            case 'todos':
                tsvp_view_todos($u);
                break;
            case 'bescheinigungen':
                tsvp_view_bescheinigungen($u);
                break;
            case 'bestandsdaten':
                tsvp_view_bestandsdaten($u);
                break;
            default:
                tsvp_view_start($u);
        }
        ?>
    </main>
    <footer class="tsvp-footer">Vereinsportal · Version <?php echo esc_html(TSVP_VERSION); ?> · <a href="<?php echo esc_url(home_url('/')); ?>">Zur Homepage</a></footer>
    <?php
}

/** Kleine Symbole für die App-Navigation (auf dem Handy unten). */
function tsvp_nav_icon($key)
{
    $paths = [
        'start'        => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'abrechnungen' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'auszahlungen' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'aufnahmen'    => '<circle cx="10" cy="8" r="4"/><path d="M3 20c.8-3.6 3.6-5.5 7-5.5 1.3 0 2.5.3 3.5.8M18 14v6M15 17h6"/>',
        'abteilungen'  => '<rect x="3" y="3" width="7.5" height="7.5" rx="1.5"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="1.5"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="1.5"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.5"/>',
        'hallen'       => '<rect x="3" y="4.5" width="18" height="16" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4M7.5 13.5h3M13.5 13.5h3M7.5 17h3"/>',
        'dokumente'    => '<path d="M4 6a2 2 0 0 1 2-2h4l2 2h6a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/>',
        'bescheinigungen' => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h4"/>',
        'bestandsdaten'   => '<ellipse cx="12" cy="5.5" rx="7.5" ry="2.5"/><path d="M4.5 5.5v13c0 1.4 3.4 2.5 7.5 2.5s7.5-1.1 7.5-2.5v-13M4.5 12c0 1.4 3.4 2.5 7.5 2.5s7.5-1.1 7.5-2.5"/>',
        'textilien'       => '<path d="M8 3l-5 3 2 4 3-1.5V21h8V8.5L19 10l2-4-5-3c-.6 1.5-2.1 2.5-4 2.5S8.6 4.5 8 3z"/>',
        'organigramm'  => '<rect x="9" y="3" width="6" height="5" rx="1"/><rect x="3" y="16" width="6" height="5" rx="1"/><rect x="15" y="16" width="6" height="5" rx="1"/><path d="M12 8v4M6 16v-4h12v4"/>',
        'todos'        => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12.2l2.6 2.6L16 9.4"/>',
        'anliegen'     => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-4.5 4v-4h0A1.5 1.5 0 0 1 4 14.5z"/><path d="M8.5 8h7M8.5 11.5h4.5"/>',
        'hilfe'        => '<circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.5-2.7 4.1"/><circle cx="12" cy="17.6" r=".6" fill="currentColor"/>',
        'verwaltung'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.5 3.3-5.5 6.5-5.5s5.9 2 6.5 5.5M16 4.5a3.5 3.5 0 0 1 0 7M18 14.8c2 .7 3.2 2.6 3.5 5.2"/>',
    ];
    if (!isset($paths[$key])) {
        return '';
    }
    return '<svg class="tsvp-nav__icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$key] . '</svg>';
}

/* ------------------------------------------------------------------ */
/* Start                                                               */
/* ------------------------------------------------------------------ */

function tsvp_view_start($u)
{
    global $wpdb;
    $abr = tsvp_t('abrechnungen');
    $ant = tsvp_t('antraege');
    $ben = tsvp_t('benutzer');

    $meine_offen = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $abr WHERE benutzer_id = %d AND status IN ('eingereicht','freigegeben')",
        $u->id
    ));
    $meine_summe = (float) $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(SUM(betrag),0) FROM $abr WHERE benutzer_id = %d AND status = 'ausgezahlt' AND LEFT(monat,4) = %s",
        $u->id,
        current_time('Y')
    ));

    // Zu prüfen
    $pruefen = [];
    if (tsvp_is_vorstand($u)) {
        // Vorstand: alle offenen, auch die eigenen
        $pruefen = $wpdb->get_results(
            "SELECT x.*, b.name AS person FROM $abr x LEFT JOIN $ben b ON b.id = x.benutzer_id
             WHERE x.status = 'eingereicht' ORDER BY x.created_at ASC LIMIT 50"
        );
    } elseif (tsvp_is_al($u) && $u->abteilung_id) {
        $pruefen = $wpdb->get_results($wpdb->prepare(
            "SELECT x.*, b.name AS person FROM $abr x LEFT JOIN $ben b ON b.id = x.benutzer_id
             WHERE x.status = 'eingereicht' AND x.abteilung_id = %d AND x.benutzer_id <> %d ORDER BY x.created_at ASC LIMIT 20",
            $u->abteilung_id,
            $u->id
        ));
    }
    $antraege_pruefen = [];
    $kurse_pruefen    = [];
    $kur = tsvp_t('kurse');
    if (tsvp_is_al($u) && $u->abteilung_id) {
        $antraege_pruefen = $wpdb->get_results($wpdb->prepare(
            "SELECT x.*, b.name AS person FROM $ant x LEFT JOIN $ben b ON b.id = x.benutzer_id
             WHERE x.status = 'pruefung_al' AND x.abteilung_id = %d AND x.benutzer_id <> %d ORDER BY x.created_at ASC LIMIT 20",
            $u->abteilung_id,
            $u->id
        ));
        $kurse_pruefen = $wpdb->get_results($wpdb->prepare(
            "SELECT x.* FROM $kur x WHERE x.status = 'eingereicht' AND x.abteilung_id = %d AND x.benutzer_id <> %d ORDER BY x.created_at ASC LIMIT 20",
            $u->abteilung_id,
            $u->id
        ));
    } elseif (tsvp_is_vorstand($u)) {
        $kurse_pruefen = $wpdb->get_results(
            "SELECT x.* FROM $kur x WHERE x.status = 'eingereicht' ORDER BY x.created_at ASC LIMIT 20"
        );
    }
    // Verträge: Unterschrift für den Verein (Abteilungsleitung; Vorstand nur, wo es keine Leitung gibt)
    $ver = tsvp_t('vertraege');
    $vertraege_pruefen = [];
    if (empty($u->ansicht) && tsvp_is_al($u) && $u->abteilung_id) {
        $vertraege_pruefen = $wpdb->get_results($wpdb->prepare(
            "SELECT x.*, b.name AS person FROM $ver x LEFT JOIN $ben b ON b.id = x.benutzer_id
             WHERE x.status = 'verein_offen' AND x.abteilung_id = %d AND x.benutzer_id <> %d ORDER BY x.created_at ASC LIMIT 20",
            $u->abteilung_id,
            $u->id
        ));
    } elseif (tsvp_is_vorstand($u)) {
        $vertraege_pruefen = $wpdb->get_results($wpdb->prepare(
            "SELECT x.*, b.name AS person FROM $ver x LEFT JOIN $ben b ON b.id = x.benutzer_id
             WHERE x.status = 'verein_offen' AND x.benutzer_id <> %d
             ORDER BY x.created_at ASC LIMIT 50",
            $u->id
        ));
    }
    $reg_offen = tsvp_registrierungen_offen($u);
    $aufn_hinweis = tsvp_in_ansicht($u) && tsvp_is_vorstand($u) ? null : tsvp_aufnahme_start_hinweis($u);
    $mein_vertrag_offen = empty($u->ansicht) ? $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $ver WHERE benutzer_id = %d AND status = 'ul_offen' ORDER BY id DESC LIMIT 1",
        $u->id
    )) : null;

    $auszahlen_n = 0;
    $auszahlen_summe = 0.0;
    $eigene_offen = [];
    $zur_auszahlung = [];
    if (tsvp_is_vorstand($u)) {
        // Der Vorstand darf auch eigene Anträge genehmigen – daher alle offenen.
        $antraege_pruefen = $wpdb->get_results(
            "SELECT x.*, b.name AS person FROM $ant x LEFT JOIN $ben b ON b.id = x.benutzer_id
             WHERE x.status IN ('eingereicht','pruefung_al') ORDER BY x.created_at ASC LIMIT 50"
        );
        $a = $wpdb->get_row("SELECT COUNT(*) n, COALESCE(SUM(betrag),0) s FROM $abr WHERE status = 'freigegeben'");
        $b = $wpdb->get_row("SELECT COUNT(*) n, COALESCE(SUM(betrag),0) s FROM $ant WHERE status = 'genehmigt'");
        $auszahlen_n     = (int) $a->n + (int) $b->n;
        $auszahlen_summe = (float) $a->s + (float) $b->s;
        // Eigene Abrechnungen darf der Vorstand selbst freigeben – sie stehen oben bei „Prüfen“
        $eigene_offen = [];
        // Freigegeben, wartet auf Auszahlung
        $zur_auszahlung = $wpdb->get_results(
            "SELECT 'abrechnung' AS art, x.id, x.betrag, x.monat, x.abteilung_id, x.stunden, '' AS zweck, b.name AS person, x.created_at
               FROM $abr x LEFT JOIN $ben b ON b.id = x.benutzer_id WHERE x.status = 'freigegeben'
             UNION ALL
             SELECT 'antrag' AS art, x.id, x.betrag, '' AS monat, x.abteilung_id, 0 AS stunden, x.zweck, b.name AS person, x.created_at
               FROM $ant x LEFT JOIN $ben b ON b.id = x.benutzer_id WHERE x.status = 'genehmigt'
             ORDER BY created_at ASC LIMIT 50"
        );
    }

    $doks = tsvp_darf_dokumente($u) ? $wpdb->get_results(
        'SELECT x.* FROM ' . tsvp_t('dokumente') . ' x WHERE ' . tsvp_dokument_scope_sql($u) . ' ORDER BY x.created_at DESC LIMIT 5'
    ) : [];
    ?>
    <div class="tsvp-pagehead">
        <div>
            <h2>Hallo <?php echo esc_html(strtok($u->name, ' ')); ?> 👋</h2>
            <p class="tsvp-muted">Schön, dass du da bist. Hier siehst du, was gerade ansteht.</p>
        </div>
        <div class="tsvp-pagehead__actions">
            <a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'neu' => 1]); ?>">+ Abrechnung</a>
            <a class="tsvp-btn" href="<?php echo tsvp_link(['bereich' => 'auszahlungen', 'neu' => 1]); ?>">+ Auszahlung</a>
            <a class="tsvp-btn" href="<?php echo tsvp_link(['bereich' => 'kurse', 'neu' => 1]); ?>">+ Kurs</a>
        </div>
    </div>
    <?php if (function_exists('tsvp_willkommen')) { tsvp_willkommen($u); } ?>
    <?php if (function_exists('tsvp_todos_dringend_start')) { tsvp_todos_dringend_start($u); } ?>

    <?php tsvp_app_installieren_karte(true); ?>

    <?php if ($mein_vertrag_offen) : ?>
        <a class="tsvp-hinweiskarte" href="<?php echo tsvp_link(['bereich' => 'vertrag', 'id' => $mein_vertrag_offen]); ?>">
            <strong>Dein Übungsleitervertrag wartet auf dich</strong>
            <span>Bitte ergänze deine Angaben und unterschreibe den Vertrag online. →</span>
        </a>
    <?php endif; ?>

    <div class="tsvp-stats">
        <a class="tsvp-stat" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'filter' => 'meine']); ?>">
            <span>Meine offenen Abrechnungen</span><strong><?php echo (int) $meine_offen; ?></strong>
        </a>
        <div class="tsvp-stat">
            <span>Mir ausgezahlt <?php echo esc_html(current_time('Y')); ?></span><strong><?php echo esc_html(tsvp_money($meine_summe)); ?></strong>
        </div>
        <?php if (tsvp_darf_verwalten($u)) : ?>
            <?php $n_pruefen = count($pruefen) + count($antraege_pruefen) + count($kurse_pruefen) + count($reg_offen) + ($aufn_hinweis ? (int) $aufn_hinweis[0] : 0); ?>
            <?php
            $teile = [];
            $plural = function ($n, $eins, $mehr) { return $n . "\u{00A0}" . ($n === 1 ? $eins : $mehr); };
            $n_aufn = $aufn_hinweis ? (int) $aufn_hinweis[0] : 0;
            if ($n_aufn) { $teile[] = $plural($n_aufn, 'Aufnahmeantrag', 'Aufnahmeanträge'); }
            if ($pruefen) { $teile[] = $plural(count($pruefen), 'Abrechnung', 'Abrechnungen'); }
            if ($antraege_pruefen) { $teile[] = $plural(count($antraege_pruefen), 'Auszahlungsantrag', 'Auszahlungsanträge'); }
            if ($kurse_pruefen) { $teile[] = $plural(count($kurse_pruefen), 'Kursabrechnung', 'Kursabrechnungen'); }
            if ($reg_offen) { $teile[] = $plural(count($reg_offen), 'Registrierung', 'Registrierungen'); }
            ?>
            <a class="tsvp-stat<?php echo $n_pruefen ? ' tsvp-stat--hot' : ''; ?>" href="#tsvp-zu-pruefen">
                <span>Warten auf deine Prüfung</span>
                <ul class="tsvp-stat__teile<?php echo count($teile) > 2 ? ' is-viele' : ''; ?>"><?php if ($teile) { foreach ($teile as $t) { echo '<li>' . esc_html($t) . '</li>'; } } else { echo '<li>Nichts offen</li>'; } ?></ul>
            </a>
        <?php endif; ?>
        <?php
        // Verträge: was auf meine Unterschrift wartet + Stand meines eigenen Vertrags
        $mein_vertrag_verein = empty($u->ansicht) ? $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $ver WHERE benutzer_id = %d AND status = 'verein_offen' ORDER BY id DESC LIMIT 1",
            $u->id
        )) : null;
        $v_teile = [];
        if ($vertraege_pruefen) {
            $v_teile[] = count($vertraege_pruefen) === 1 ? '1 wartet auf deine Unterschrift' : count($vertraege_pruefen) . ' warten auf deine Unterschrift';
        }
        if ($mein_vertrag_offen) {
            $v_teile[] = 'Dein Vertrag wartet auf deine Angaben';
        }
        if ($mein_vertrag_verein) {
            $v_teile[] = 'Dein Vertrag wartet auf die Vereinsunterschrift';
        }
        if (tsvp_darf_verwalten($u) || $v_teile) :
            $v_link = $vertraege_pruefen ? (count($vertraege_pruefen) === 1 ? tsvp_link(['bereich' => 'vertrag', 'id' => $vertraege_pruefen[0]->id]) : '#tsvp-zu-pruefen')
                : (($mein_vertrag_verein ?: $mein_vertrag_offen) ? tsvp_link(['bereich' => 'vertrag', 'id' => $mein_vertrag_verein ?: $mein_vertrag_offen]) : '#');
            ?>
            <a class="tsvp-stat tsvp-stat--vertrag<?php echo $vertraege_pruefen ? ' tsvp-stat--hot' : ''; ?>" href="<?php echo $v_link; ?>">
                <span>Übungsleiterverträge</span>
                <ul class="tsvp-stat__teile"><?php if ($v_teile) { foreach ($v_teile as $t) { echo '<li>' . esc_html($t) . '</li>'; } } else { echo '<li>Keine offenen Verträge</li>'; } ?></ul>
            </a>
        <?php endif; ?>
    </div>

    <?php if (tsvp_darf_verwalten($u)) : ?>
        <section class="tsvp-section" id="tsvp-zu-pruefen">
            <h3>Zu prüfen</h3>
            <?php if (!$pruefen && !$eigene_offen && !$antraege_pruefen && !$kurse_pruefen && !$vertraege_pruefen && !$reg_offen && !$aufn_hinweis) : ?>
                <?php tsvp_empty('Alles erledigt', 'Gerade wartet nichts auf deine Freigabe.'); ?>
            <?php else : ?>
                <ul class="tsvp-list">
                    <?php foreach ($pruefen as $r) : ?>
                        <li><a href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'id' => $r->id]); ?>">
                            <span class="tsvp-tag">Abrechnung</span>
                            <span class="tsvp-list__main"><strong><?php echo esc_html($r->person); ?></strong>
                                <small><?php echo esc_html(tsvp_monat($r->monat) . ' · ' . tsvp_abteilung_name($r->abteilung_id) . ' · ' . tsvp_num($r->stunden) . ' Std.'); ?></small></span>
                            <span class="tsvp-list__end"><?php echo esc_html(tsvp_money($r->betrag)); ?></span>
                        </a></li>
                    <?php endforeach; ?>
                    <?php foreach ($eigene_offen as $r) : ?>
                        <li><a href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'id' => $r->id]); ?>">
                            <span class="tsvp-tag">Abrechnung</span>
                            <span class="tsvp-list__main"><strong><?php echo esc_html($r->person); ?> <span class="tsvp-muted">(deine eigene)</span></strong>
                                <small><?php echo esc_html(tsvp_monat($r->monat) . ' · ' . tsvp_abteilung_name($r->abteilung_id) . ' · Freigabe durch Abteilungsleitung oder anderes Vorstandsmitglied'); ?></small></span>
                            <span class="tsvp-list__end"><?php echo esc_html(tsvp_money($r->betrag)); ?></span>
                        </a></li>
                    <?php endforeach; ?>
                    <?php foreach ($antraege_pruefen as $r) : ?>
                        <li><a href="<?php echo tsvp_link(['bereich' => 'auszahlungen', 'id' => $r->id]); ?>">
                            <span class="tsvp-tag tsvp-tag--alt">Auszahlung</span>
                            <span class="tsvp-list__main"><strong><?php echo esc_html($r->zweck); ?></strong>
                                <small><?php echo esc_html($r->person . ' · ' . tsvp_abteilung_name($r->abteilung_id) . ($r->status === 'pruefung_al' && tsvp_is_vorstand($u) ? ' · Abteilungsleitung hat noch nicht befürwortet' : '')); ?></small></span>
                            <span class="tsvp-list__end"><?php echo esc_html(tsvp_money($r->betrag)); ?></span>
                        </a></li>
                    <?php endforeach; ?>
                    <?php if ($aufn_hinweis) : ?>
                        <li class="tsvp-aufn-hinweis<?php echo $aufn_hinweis[0] ? '' : ' is-ruhig'; ?>"><a href="<?php echo tsvp_link(['bereich' => 'aufnahmen', 'filter' => $aufn_hinweis[3]]); ?>">
                            <span class="tsvp-tag tsvp-tag--aufn">Aufnahmen</span>
                            <span class="tsvp-list__main"><strong><?php echo esc_html($aufn_hinweis[1]); ?></strong><small><?php echo esc_html($aufn_hinweis[2]); ?></small></span>
                            <span class="tsvp-list__end"><?php echo $aufn_hinweis[0] ? '<span class="tsvp-aufn-zahl">' . (int) $aufn_hinweis[0] . '</span>' : 'Ansehen'; ?></span>
                        </a></li>
                    <?php endif; ?>
                    <?php foreach ($reg_offen as $r) : ?>
                        <li><a href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'person' => $r->id]); ?>">
                            <span class="tsvp-tag tsvp-tag--reg">Registrierung</span>
                            <span class="tsvp-list__main"><strong><?php echo esc_html($r->name); ?></strong>
                                <small><?php echo esc_html(($r->abteilung_id ? tsvp_abteilung_name($r->abteilung_id) : 'ohne Abteilung') . ' · registriert am ' . tsvp_datum_utc($r->registriert_am, 'd.m.Y') . (($r->reg_notiz ?? '') !== '' ? ' · ' . $r->reg_notiz : '')); ?></small></span>
                            <span class="tsvp-list__end">Freischalten</span>
                        </a></li>
                    <?php endforeach; ?>
                    <?php foreach ($vertraege_pruefen as $r) : ?>
                        <li><a href="<?php echo tsvp_link(['bereich' => 'vertrag', 'id' => $r->id]); ?>">
                            <span class="tsvp-tag tsvp-tag--vertrag">Vertrag</span>
                            <span class="tsvp-list__main"><strong><?php echo esc_html($r->person); ?></strong>
                                <small><?php echo esc_html(tsvp_vertrag_arten()[$r->art] . ' · ' . tsvp_abteilung_name($r->abteilung_id) . ' · Unterschrift durch ' . tsvp_vertrag_unterzeichner_text($r, $u)); ?></small></span>
                            <span class="tsvp-list__end">Unterschreiben</span>
                        </a></li>
                    <?php endforeach; ?>
                    <?php foreach ($kurse_pruefen as $r) : ?>
                        <li><a href="<?php echo tsvp_link(['bereich' => 'kurse', 'id' => $r->id]); ?>">
                            <span class="tsvp-tag tsvp-tag--kurs">Kurs</span>
                            <span class="tsvp-list__main"><strong><?php echo esc_html($r->bezeichnung); ?></strong>
                                <small><?php echo esc_html($r->kursleiter . ' · ' . tsvp_abteilung_name($r->abteilung_id)); ?></small></span>
                            <span class="tsvp-list__end"><?php echo esc_html(tsvp_money($r->gesamt)); ?></span>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php tsvp_todos_start($u); ?>

    <?php $anl_start = tsvp_in_ansicht($u) ? [] : tsvp_anliegen_startliste($u);
    if ($anl_start) : ?>
        <section class="tsvp-section">
            <div class="tsvp-section__head"><h3><?php echo tsvp_is_vorstand($u) ? 'Offene Anliegen' : 'Anliegen – Antwort vom Vorstand'; ?></h3><a href="<?php echo tsvp_link(['bereich' => 'anliegen']); ?>">Alle anzeigen</a></div>
            <ul class="tsvp-list">
                <?php foreach ($anl_start as $r) : ?>
                    <li class="<?php echo (int) $r->ungelesen ? 'is-ungelesen' : ''; ?>"><a href="<?php echo tsvp_link(['bereich' => 'anliegen', 'id' => $r->id]); ?>">
                        <span class="tsvp-tag tsvp-tag--anl-<?php echo esc_attr($r->art); ?>"><?php echo esc_html(tsvp_anliegen_arten()[$r->art] ?? $r->art); ?></span>
                        <span class="tsvp-list__main"><strong><?php if ((int) $r->ungelesen) : ?><i class="tsvp-punkt"></i><?php endif; ?><?php echo esc_html($r->betreff); ?></strong>
                            <small><?php echo esc_html(($r->abteilung_id ? tsvp_abteilung_name($r->abteilung_id) : 'Gesamtverein') . ' · ' . $r->person . ($r->frist ? ' · bis ' . tsvp_datum($r->frist) : '')); ?></small></span>
                        <span class="tsvp-list__end"><?php echo tsvp_anliegen_badge($r->status); ?></span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if (function_exists('tsvp_aufnahme_statistik') && tsvp_darf_aufnahmen($u)) : ?>
        <div class="tsvp-klapp" data-klapp="aufnahmen"><?php tsvp_aufnahme_statistik($u); ?></div>
        <?php if (function_exists('tsvp_mitglieder_statistik_start')) { tsvp_mitglieder_statistik_start($u); } ?>
    <?php elseif (tsvp_darf_dokumente($u)) : ?>
    <section class="tsvp-section">
        <div class="tsvp-section__head"><h3>Neue Protokolle</h3><a href="<?php echo tsvp_link(['bereich' => 'dokumente']); ?>">Alle anzeigen</a></div>
        <?php if (!$doks) : ?>
            <?php tsvp_empty('Noch keine Protokolle', 'Protokolle der Jahreshauptversammlung und der Vereinsratssitzungen erscheinen hier, sobald sie hochgeladen sind.'); ?>
        <?php else : ?>
            <ul class="tsvp-list"><?php foreach ($doks as $d) {
                tsvp_dokument_item($u, $d, false);
            } ?></ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php
}

/* ------------------------------------------------------------------ */
/* Abrechnungen                                                        */
/* ------------------------------------------------------------------ */

/** Unterpunkte von „Verwaltung“ (nur Vorstand): Schlüssel => [Bezeichnung, Link-Parameter]. */
function tsvp_verwaltung_teile($u)
{
    if (!tsvp_is_vorstand($u)) {
        return [];
    }
    return [
        'personen' => ['Personen', ['bereich' => 'verwaltung', 'tab' => 'personen']],
        'nutzung'  => ['Nutzungsbedingungen', ['bereich' => 'verwaltung', 'tab' => 'nutzung']],
        'lizenzen' => ['Lizenzen', ['bereich' => 'verwaltung', 'tab' => 'lizenzen']],
        'email'    => ['E-Mail', ['bereich' => 'verwaltung', 'tab' => 'email']],
        'backup'   => ['Backup', ['bereich' => 'verwaltung', 'tab' => 'backup']],
        'mails'    => ['Versendete E-Mails', ['bereich' => 'verwaltung', 'tab' => 'mails']],
    ];
}

/** Unterpunkte eines Menüpunkts für das Seitenmenü: [[Bezeichnung, Link-Parameter, aktiv], …] */
function tsvp_menu_unter($u, $key, $bereich)
{
    $out = [];
    if ($key === 'abrechnungen') {
        $aktiv = tsvp_abrechnung_teil_aktiv($u, $bereich);
        foreach (tsvp_abrechnung_teile($u) as $k => $l) {
            $out[] = [$k === 'abrechnungen' ? 'ÜL-Abrechnungen' : $l[0], $l[2], $k === $aktiv];
        }
    } elseif ($key === 'verwaltung') {
        $aktiv = sanitize_key($_GET['tab'] ?? '');
        if ($aktiv === '') {
            $aktiv = tsvp_verwaltung_uebersicht_offen($u) ? '' : 'personen';
        }
        $mf = function_exists('tsvp_maillog_fehler_anzahl') ? tsvp_maillog_fehler_anzahl() : 0;
        foreach (tsvp_verwaltung_teile($u) as $k => $l) {
            $out[] = [$l[0], $l[1], $k === $aktiv, $k === 'mails' ? $mf : 0];
        }
    }
    return $out;
}

/** Unterpunkte von „Abrechnungen“: Schlüssel => [lang, kurz, Link-Parameter]. */
function tsvp_abrechnung_teile($u)
{
    $verw = tsvp_darf_verwalten($u);
    $t = $verw ? ['gesamt' => ['Gesamt', 'Gesamt', ['bereich' => 'abrechnungen', 'tab' => 'gesamt']]] : [];
    $t += [
        'abrechnungen' => ['Übungsleiter-Abrechnungen', 'Stunden', $verw ? ['bereich' => 'abrechnungen', 'tab' => 'ul'] : ['bereich' => 'abrechnungen']],
        'auszahlungen' => ['Auszahlungsanträge', 'Auszahlungen', ['bereich' => 'auszahlungen']],
        'kurse'        => ['Kursabrechnungen', 'Kurse', ['bereich' => 'kurse']],
    ];
    if ($verw && function_exists('tsvp_fb_box')) {
        $t['freibetrag'] = ['Freibetrag', 'Freibetrag', ['bereich' => 'abrechnungen', 'tab' => 'freibetrag']];
    }
    return $t;
}

/** Welcher Unterpunkt ist gerade offen (für das Seitenmenü, vor dem Inhalt berechnet)? */
function tsvp_abrechnung_teil_aktiv($u, $bereich)
{
    if ($bereich === 'auszahlungen' || $bereich === 'kurse') {
        return $bereich;
    }
    $tab = sanitize_key($_GET['tab'] ?? '');
    if ($tab === 'alt') {
        $art = sanitize_key($_GET['art'] ?? 'abrechnung');
        return $art === 'auszahlung' ? 'auszahlungen' : ($art === 'kurs' ? 'kurse' : 'abrechnungen');
    }
    if (in_array($tab, ['gesamt', 'freibetrag'], true) && tsvp_darf_verwalten($u)) {
        return $tab;
    }
    if (tsvp_darf_verwalten($u) && !array_diff(array_keys($_GET), ['bereich', 'tsvp_msg', 'page_id', 'n', 'ujahr'])) {
        return '';   // Übersicht: kein Unterpunkt markiert
    }
    return 'abrechnungen';
}

/** Umschalter zwischen Übungsleiter-Abrechnungen und Auszahlungsanträgen (am Computer stehen die Punkte im Seitenmenü). */
function tsvp_abrechnung_umschalter($u, $aktiv)
{
    echo '<div class="tsvp-seg tsvp-seg--abr" role="tablist">';
    foreach (tsvp_abrechnung_teile($u) as $k => $l) {
        printf(
            '<a href="%s" class="%s"%s><span class="tsvp-seg__lang">%s</span><span class="tsvp-seg__kurz">%s</span></a>',
            tsvp_link($l[2]),
            $k === $aktiv ? 'is-active' : '',
            $k === $aktiv ? ' aria-current="page"' : '',
            esc_html($l[0]),
            esc_html($l[1])
        );
    }
    echo '</div>';
    if ($aktiv === 'abrechnungen' && function_exists('tsvp_abr_entwurf_hinweis')) {
        tsvp_abr_entwurf_hinweis($u);
    }
}

function tsvp_view_abrechnungen($u)
{
    // Vorstand/Abteilungsleitung: „Abrechnungen“ öffnet die Übersicht (Grafik + Erklärung der Unterpunkte)
    if (tsvp_darf_verwalten($u) && function_exists('tsvp_abr_start') && !array_diff(array_keys($_GET), ['bereich', 'tsvp_msg', 'page_id', 'n', 'ujahr'])) : ?>
        <div class="tsvp-pagehead">
            <div><h2>Abrechnungen</h2><p class="tsvp-muted">Überblick über die Ausgaben – die einzelnen Listen findest du in den Unterpunkten.</p></div>
            <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'neu' => 1]); ?>">+ Neue Abrechnung</a></div>
        </div>
        <?php tsvp_abrechnung_umschalter($u, '');
        tsvp_abr_start($u);
        return;
    endif;
    if (($_GET['tab'] ?? '') === 'alt' && tsvp_darf_altsystem($u) && empty($_GET['alt']) && empty($_GET['druck'])) {
        // Das Archiv ist in die drei Bereiche eingegliedert
        $art = sanitize_key($_GET['art'] ?? 'abrechnung');
        if ($art === 'auszahlung') {
            tsvp_view_auszahlungen($u);
            return;
        }
        if ($art === 'kurs') {
            tsvp_view_kurse($u);
            return;
        }
    } elseif (($_GET['tab'] ?? '') === 'alt' && function_exists('tsvp_alt_darf_oeffnen') && tsvp_alt_darf_oeffnen($u, sanitize_key($_GET['art'] ?? 'abrechnung'), preg_replace('/[^a-z0-9]/', '', (string) ($_GET['alt'] ?? '')))) {
        ?>
        <?php tsvp_view_altsystem($u);
        return;
    }
    if (!empty($_GET['neu'])) {
        tsvp_view_abrechnung_form($u);
        return;
    }
    if (!empty($_GET['id'])) {
        tsvp_view_abrechnung_detail($u, absint($_GET['id']));
        return;
    }
    if (!empty($_GET['druck']) && function_exists('tsvp_abr_druck')) {
        tsvp_abr_druck($u);
        return;
    }
    if (($_GET['tab'] ?? '') === 'freibetrag' && tsvp_darf_verwalten($u) && function_exists('tsvp_fb_box')) : ?>
        <div class="tsvp-pagehead">
            <div><h2>Abrechnungen</h2><p class="tsvp-muted">Wie viel vom Übungsleiterfreibetrag jede Person in diesem Jahr schon ausgeschöpft hat.</p></div>
        </div>
        <?php tsvp_abrechnung_umschalter($u, 'freibetrag');
        tsvp_fb_box($u, true);
        return;
    endif;
    if (($_GET['tab'] ?? '') === 'gesamt' && tsvp_darf_verwalten($u) && function_exists('tsvp_abr_liste')) : ?>
        <div class="tsvp-pagehead">
            <div><h2>Abrechnungen</h2><p class="tsvp-muted">Alles auf einen Blick: Übungsleiter-Abrechnungen, Auszahlungsanträge und Kursabrechnungen.</p></div>
            <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'neu' => 1]); ?>">+ Neue Abrechnung</a></div>
        </div>
        <?php tsvp_abrechnung_umschalter($u, 'gesamt');
        tsvp_abr_liste($u, 'gesamt');
        return;
    endif;
    if (tsvp_darf_verwalten($u) && function_exists('tsvp_abr_liste')) : ?>
        <div class="tsvp-pagehead">
            <div><h2>Abrechnungen</h2><p class="tsvp-muted">Übungsleiterabrechnungen einreichen, prüfen und freigeben.</p></div>
            <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'neu' => 1]); ?>">+ Neue Abrechnung</a></div>
        </div>
        <?php tsvp_abrechnung_umschalter($u, 'abrechnungen');
        tsvp_abr_liste($u, 'abrechnung');
        return;
    endif;

    global $wpdb;
    $filter = isset($_GET['filter']) ? sanitize_key($_GET['filter']) : '';
    $labels = tsvp_status_abrechnung();
    $where  = tsvp_scope_sql($u);
    if (isset($labels[$filter])) {
        $where .= $wpdb->prepare(' AND x.status = %s', $filter);
    } elseif ($filter === 'meine') {
        $where .= $wpdb->prepare(' AND x.benutzer_id = %d', $u->id);
    }
    $rows = $wpdb->get_results(
        'SELECT x.*, b.name AS person FROM ' . tsvp_t('abrechnungen') . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . " b ON b.id = x.benutzer_id
         WHERE $where ORDER BY x.monat DESC, x.created_at DESC LIMIT 300"
    );
    $chips = ['' => 'Alle'];
    if (tsvp_darf_verwalten($u)) {
        $chips['meine'] = 'Meine';
    }
    $chips += $labels;
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Abrechnungen</h2>
            <p class="tsvp-muted"><?php echo tsvp_darf_verwalten($u) ? 'Übungsleiterabrechnungen einreichen, prüfen und freigeben.' : 'Reiche deine geleisteten Stunden einmal im Quartal ein.'; ?></p></div>
        <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'neu' => 1]); ?>">+ Neue Abrechnung</a></div>
    </div>
    <?php tsvp_abrechnung_umschalter($u, 'abrechnungen');
    if (function_exists('tsvp_fb_eigen')) {
        tsvp_fb_eigen($u);
    } ?>
    <div class="tsvp-chips">
        <?php foreach ($chips as $k => $l) : ?>
            <a class="<?php echo $k === $filter ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(array_filter(['bereich' => 'abrechnungen', 'filter' => $k])); ?>"><?php echo esc_html($l); ?></a>
        <?php endforeach; ?>
    </div>
    <?php
    if (!$rows) {
        tsvp_empty('Keine Abrechnungen', 'Hier ist noch nichts – leg mit „Neue Abrechnung“ los.');
        if (function_exists('tsvp_alt_eigene_box')) {
            tsvp_alt_eigene_box($u);
        }
        return;
    }
    $mit_person = tsvp_darf_verwalten($u);
    ?>
    <div class="tsvp-tablewrap"><table class="tsvp-table">
        <thead><tr><th>Zeitraum</th><?php if ($mit_person) : ?><th>Person</th><?php endif; ?><th class="tsvp-hide-sm">Abteilung</th><th class="num tsvp-hide-sm">Stunden</th><th class="num">Betrag</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r) : $link = tsvp_link(['bereich' => 'abrechnungen', 'id' => $r->id]); ?>
            <tr data-href="<?php echo $link; ?>">
                <td><a href="<?php echo $link; ?>"><?php echo esc_html(tsvp_monat($r->monat)); ?></a></td>
                <?php if ($mit_person) : ?><td><?php echo esc_html($r->person); ?></td><?php endif; ?>
                <td class="tsvp-hide-sm"><?php echo esc_html(tsvp_abteilung_name($r->abteilung_id)); ?></td>
                <td class="num tsvp-hide-sm"><?php echo esc_html(tsvp_num($r->stunden)); ?></td>
                <td class="num"><?php echo esc_html(tsvp_money($r->betrag)); ?></td>
                <td><?php echo tsvp_badge($r->status, $labels); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
    if (function_exists('tsvp_alt_eigene_box')) {
        tsvp_alt_eigene_box($u);
    }
}

function tsvp_view_abrechnung_form($u)
{
    // Minijobber: eigener Stundensatz; Vorstand rechnet nur als Minijobber ab
    $mini   = !empty($u->minijob);
    $nur_minijob = !$mini && tsvp_is_vorstand($u) && !(function_exists('tsvp_vorstand_als_ul') && tsvp_vorstand_als_ul($u));
    // Mehrere Abteilungen (Übungsleiter auch in anderen Abteilungen): Abteilung wählen
    $abts = function_exists('tsvp_person_abteilungen') ? tsvp_person_abteilungen($u) : [];
    $entwurf = function_exists('tsvp_abr_entwurf') ? tsvp_abr_entwurf($u->id) : null;
    $abt_wahl = (int) $u->abteilung_id ?: (int) ($abts[0] ?? 0);   // Vorstand als Übungsleiter: erste eingetragene Abteilung
    $entwurf_anders = false;
    if (count($abts) > 1) {
        $ew = (int) ($entwurf['abteilung_id'] ?? 0) ?: (int) $u->abteilung_id;
        $ga = isset($_GET['abt']) ? absint($_GET['abt']) : 0;
        $abt_wahl = in_array($ga, $abts, true) ? $ga : ($entwurf && in_array($ew, $abts, true) ? $ew : (int) $abts[0]);
        if ($entwurf && $ew !== $abt_wahl) {
            $entwurf_anders = $ew;   // Entwurf gehört zu einer anderen Abteilung – hier nicht laden
            $entwurf = null;
        }
    }
    $satz   = $nur_minijob ? 0.0 : ($mini ? (float) ($u->minijob_satz ?? 0) : tsvp_person_satz_in($u, $abt_wahl));
    $quals  = $mini ? [] : tsvp_person_lizenzen($u, $abt_wahl);
    $lizenz = $mini ? 'Minijob' : (($quals && !empty($u->lizenz) && $quals[0][0] !== $u->lizenz) ? $quals[0][1] : tsvp_lizenz_label($u->lizenz ?? ''));
    // Gruppen aus dem Hallenplan: je Gruppe eine Spalte, Stundensatz je Gruppe (Lizenz der Person)
    $gruppen = function_exists('tsvp_abr_spalten') ? tsvp_abr_spalten($u, $abt_wahl) : [];   // gleiche Gruppe (Sommer/Winter) = eine Spalte
    $mit_gruppen = (bool) $gruppen;
    $kalender = function_exists('tsvp_abr_kalender_daten') ? tsvp_abr_kalender_daten($u, $gruppen, $abt_wahl) : null;
    $mehrere = !$mit_gruppen && count($quals) > 1;
    $qual_select = '';
    if ($mehrere) {
        foreach ($quals as $i => $q) {
            $qual_select .= '<option value="' . (int) $i . '" data-satz="' . esc_attr(number_format($q[2], 2, '.', '')) . '">' . esc_html($q[1] . ' – ' . tsvp_money($q[2])) . '</option>';
        }
        $qual_select = '<select name="qual[]" aria-label="Lizenz / Qualifikation" data-qual>' . $qual_select . '</select>';
    }
    tsvp_back('Abrechnungen', ['bereich' => 'abrechnungen']);
    ?>
    <div class="tsvp-pagehead"><div><h2>Neue Abrechnung</h2><p class="tsvp-muted">Zeitraum wählen, dann bei jedem Trainingstag die Stunden eintragen.</p></div></div>
    <?php if ($nur_minijob) : ?>
        <div class="tsvp-notice tsvp-notice--warn">Als Vorstandsmitglied kannst du nur als <strong>Minijobber</strong> abrechnen. Dafür muss bei dir in der Verwaltung der Haken „Minijobber“ und ein Stundensatz hinterlegt sein.</div>
    <?php elseif ($mini && $satz <= 0) : ?>
        <div class="tsvp-notice tsvp-notice--warn">Für deinen Minijob ist noch kein Stundensatz hinterlegt. Du kannst die Abrechnung erst einreichen, wenn der Vorstand ihn in der Verwaltung eingetragen hat.</div>
    <?php elseif ($satz <= 0) : ?>
        <div class="tsvp-notice tsvp-notice--warn">Für dich ist noch kein Stundensatz hinterlegt. Du kannst die Abrechnung erst einreichen, wenn deine Abteilungsleitung oder der Vorstand deine Lizenz eingetragen hat.</div>
    <?php endif; ?>
    <?php if ($entwurf_anders) : ?>
        <div class="tsvp-notice tsvp-abentwurf">Du hast eine zwischengespeicherte Abrechnung für <strong><?php echo esc_html(tsvp_abteilung_name($entwurf_anders)); ?></strong>. <a href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'neu' => 1, 'abt' => $entwurf_anders]); ?>">Dort weitermachen</a></div>
    <?php endif;
    if ($entwurf) : ?>
        <div class="tsvp-notice tsvp-abentwurf">Dein Zwischenstand vom <strong><?php echo esc_html(mysql2date('d.m.Y, H:i', $entwurf['am'])); ?> Uhr</strong> ist geladen – trag weitere Tage ein und speichere erneut zwischen oder reiche ein.</div>
    <?php endif; ?>
    <form method="post" class="tsvp-card tsvp-form" data-tsvp-abrechnung<?php if ($entwurf) : ?> data-entwurf="<?php echo esc_attr(wp_json_encode(['tage' => $entwurf['tage'], 'jahr' => $entwurf['jahr'], 'monat' => $entwurf['monat']])); ?>"<?php endif; ?> data-satz="<?php echo esc_attr($satz); ?>"<?php echo !empty($u->minijob) ? ' data-minijob data-grenzen="' . esc_attr(wp_json_encode(['2026' => tsvp_minijob_werte(2026), '2027' => tsvp_minijob_werte(2027)])) . '"' : ''; ?> data-km="<?php echo esc_attr(TSVP_KM_SATZ); ?>"<?php echo $kalender ? ' data-kalender="' . esc_attr(wp_json_encode($kalender)) . '"' : ''; ?>>
        <?php tsvp_form_fields('abrechnung_speichern'); ?>
        <div class="tsvp-grid">
            <?php // Vorauswahl: der Vormonat (abgerechnet wird meist nach Monatsende)
            $j_jetzt = (int) current_time('Y');
            $vm = strtotime('first day of last month', strtotime(current_time('Y-m-d') . ' 12:00:00'));
            $m_jetzt = (int) date('n', $vm);
            $j_wahl  = (int) date('Y', $vm); ?>
            <label>Jahr<select data-abjahr>
                <?php foreach ([$j_jetzt, $j_jetzt - 1] as $j) : ?><option value="<?php echo (int) $j; ?>"<?php selected($j, $j_wahl); ?>><?php echo (int) $j; ?></option><?php endforeach; ?>
            </select></label>
            <label>Monat<select data-abmonat aria-label="Monat">
                <?php foreach (['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'] as $mi => $mn) : ?><option value="<?php echo sprintf('%02d', $mi + 1); ?>" data-name="<?php echo esc_attr($mn); ?>"<?php selected($mi + 1, $m_jetzt); ?>><?php echo esc_html($mn); ?></option><?php endforeach; ?>
            </select></label>
            <?php if (count($abts) > 1) : ?>
                <label>Für welche Abteilung?<select name="abteilung_id" data-abwahl>
                    <?php foreach ($abts as $a) : ?><option value="<?php echo (int) $a; ?>" data-href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'neu' => 1, 'abt' => $a]); ?>"<?php selected($a, $abt_wahl); ?>><?php echo esc_html(tsvp_abteilung_name($a)); ?></option><?php endforeach; ?>
                </select></label>
            <?php elseif ($u->abteilung_id) : ?>
                <div class="tsvp-field"><span>Abteilung</span><strong><?php echo esc_html(tsvp_abteilung_name($u->abteilung_id)); ?></strong></div>
            <?php elseif (count($abts) === 1) : ?>
                <input type="hidden" name="abteilung_id" value="<?php echo (int) $abts[0]; ?>">
                <div class="tsvp-field"><span>Abteilung</span><strong><?php echo esc_html(tsvp_abteilung_name($abts[0])); ?></strong></div>
            <?php elseif (tsvp_abteilungen()) : ?>
                <label>Abteilung<select name="abteilung_id"><?php echo tsvp_abteilung_options((int) ($entwurf['abteilung_id'] ?? 0)); ?></select></label>
            <?php endif; ?>
            <?php if ($mit_gruppen && !$mini) : ?>
                <div class="tsvp-field"><span>Deine Gruppen</span><strong><?php echo count($gruppen); ?> <?php echo count($gruppen) === 1 ? 'Gruppe' : 'Gruppen'; ?></strong><small class="tsvp-muted"><?php echo esc_html(implode(' · ', array_map(function ($g) use ($u, $abt_wahl) { return $g['name'] . ' ' . tsvp_money(tsvp_gruppe_satz($u, $g['lz'], $abt_wahl)[0]); }, $gruppen))); ?></small></div>
            <?php elseif ($mehrere) : ?>
                <div class="tsvp-field"><span>Deine Stundensätze</span><strong><?php echo count($quals); ?> Lizenzen</strong><small class="tsvp-muted">pro Trainingstag auswählen</small></div>
            <?php else : ?>
                <div class="tsvp-field"><span>Dein Stundensatz</span><strong><?php echo esc_html(tsvp_money($satz)); ?></strong><?php if ($lizenz) : ?><small class="tsvp-muted"><?php echo esc_html($lizenz); ?></small><?php endif; ?></div>
            <?php endif; ?>
        </div>

        <h3 class="tsvp-sec">Trainingstage</h3>
        <?php if ($mit_gruppen) : ?>
            <p class="tsvp-muted tsvp-small">Für deine Gruppen steht links der <strong>Vorschlag</strong> aus dem Hallenplan (ohne Hallensperrungen und Absagen). Passt er, setz den Haken <strong>„Stimmt“</strong> – sonst trag rechts ein, was <strong>tatsächlich</strong> war. Gezählt werden nur bestätigte oder eingetragene Stunden.</p>
        <?php else : ?>
            <label>Gruppe / Tätigkeit <small>optional, gilt für alle Tage</small><input type="text" name="taetigkeit_alle" maxlength="120" placeholder="z. B. Kinderturnen" value="<?php echo esc_attr($entwurf['taetigkeit'] ?? ''); ?>"></label>
        <?php endif; ?>
        <div class="tsvp-wtage" data-wtage role="group" aria-label="Wochentage anzeigen">
            <span class="tsvp-wtage__label">Wochentage anzeigen:</span>
            <?php foreach (['1' => 'Mo', '2' => 'Di', '3' => 'Mi', '4' => 'Do', '5' => 'Fr', '6' => 'Sa', '0' => 'So'] as $wd => $wl) : ?>
                <label class="tsvp-wtag"><input type="checkbox" value="<?php echo esc_attr($wd); ?>" checked data-wtag><span><?php echo esc_html($wl); ?></span></label>
            <?php endforeach; ?>
        </div>
        <p class="tsvp-muted tsvp-small"><?php echo !empty($u->minijob) ? 'Trag bei jedem Arbeitstag Beginn und Ende ein, die Dauer rechnet das Portal. Als <strong>Minijobber</strong> rechnest du monatlich ab: eine Abrechnung je Monat.' : 'Nur Tage mit Stunden werden abgerechnet. Halbe Stunden als 1,5 eintragen. Mehrere Monate auf einmal? Wähl oben einfach den nächsten Monat – alles Eingetragene kommt in eine Abrechnung.'; ?></p>
        <?php if ($mini) : list($mj_lohn, $mj_grenze) = tsvp_minijob_werte(); ?>
            <div class="tsvp-notice tsvp-abminijob">Für Minijobber verlangt das Mindestlohngesetz (§ 17) <strong>Beginn, Ende und Dauer</strong> jedes Arbeitstags – spätestens <strong>7 Tage</strong> nach dem Tag. Trag die Zeiten deshalb zeitnah ein und nutze „Zwischenspeichern“: Das Portal merkt sich, wann jeder Tag erfasst wurde.</div>
        <?php endif; ?>
        <div class="tsvp-abtage<?php echo $mehrere ? ' tsvp-abtage--qual' : ''; ?><?php echo $mini ? ' tsvp-abtage--zeit' : ''; ?><?php echo $mit_gruppen ? ' tsvp-abtage--gruppen' : ''; ?>" data-tage></div>
        <div class="tsvp-abzeitraum" data-abzeitraum hidden></div>
        <input type="hidden" name="entwurf_jahr" data-entwurf-jahr>
        <input type="hidden" name="entwurf_monat" data-entwurf-monat>
        <div class="tsvp-abspeichern" data-speicherleiste>
            <span class="tsvp-abspeichern__text"><strong data-speicherstatus><?php echo $entwurf ? 'Zwischenstand geladen' : 'Noch nichts gespeichert'; ?></strong>
                <small>Zwischenspeichern sichert alle Tage – später unter „Abrechnungen“ weitermachen.</small></span>
            <button type="submit" name="entwurf" value="1" class="tsvp-btn tsvp-abspeichern__btn" formnovalidate data-entwurf-btn><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/></svg> Zwischenspeichern</button>
        </div>
        <template data-tag-vorlage>
            <?php $gr_feld = $mit_gruppen ? '<input type="hidden" name="gruppe[]" data-tag-gruppe><input type="hidden" name="vorschlag[]" data-tag-vorschlag><input type="hidden" name="ok[]" value="0" data-tag-okfeld>' : '';
            // Mit Gruppen: Vorschlag aus dem Hallenplan + Haken „Stimmt“, daneben der tatsächliche Wert
            $vs_feld = $mit_gruppen ? '<span class="tsvp-abvorschlag" data-vorschlag-text>–</span><label class="tsvp-abstimmt is-aus" data-stimmt><input type="checkbox" data-tag-ok><span>Stimmt</span></label>' : ''; ?>
            <?php if ($mini) : // Minijob: Beginn und Ende je Tag (und Gruppe), die Dauer rechnet das Portal ?>
            <span class="tsvp-abzelle tsvp-abzelle--zeit" data-zelle>
                <small class="tsvp-abzelle__name" data-zelle-name></small>
                <input type="hidden" name="datum[]" data-tag-datum><?php echo $gr_feld; // phpcs:ignore ?>
                <?php echo $vs_feld; // phpcs:ignore ?>
                <input type="time" name="von[]" aria-label="Beginn" data-tag-von>
                <input type="time" name="bis[]" aria-label="Ende" data-tag-bis>
                <span class="tsvp-abtag__std"><input type="text" name="stunden[]" readonly tabindex="-1" placeholder="–" aria-label="Dauer in Stunden" data-tag-std><small>Std.</small></span>
            </span>
            <?php else : ?>
            <span class="tsvp-abzelle" data-zelle>
                <small class="tsvp-abzelle__name" data-zelle-name></small>
 <input type="hidden" name="datum[]" data-tag-datum><?php echo $gr_feld; // phpcs:ignore ?>
                <?php echo $vs_feld; // phpcs:ignore ?>
                <span class="tsvp-abtag__std"><input type="text" name="stunden[]" inputmode="decimal" autocomplete="off" placeholder="–" aria-label="Stunden" data-tag-std><small>Std.</small></span>
                <?php echo $qual_select; // phpcs:ignore -- oben escaped ?>
            </span>
            <?php endif; ?>
        </template>

        <h3 class="tsvp-sec">Fahrtkosten</h3>
        <label class="tsvp-check"><input type="checkbox" name="fahrt" value="1" data-fahrt<?php checked(!empty($entwurf['fahrt'])); ?>> Fahrtkosten abrechnen</label>
        <div class="tsvp-fahrt" data-fahrt-felder hidden>
            <p class="tsvp-muted tsvp-small">Erstattet werden <?php echo esc_html(number_format(TSVP_KM_SATZ, 2, ',', '')); ?> € je km (einfache Strecke), wenn der Weg vom Wohnort zum Übungsort mehr als 10 km beträgt.</p>
            <div class="tsvp-grid">
                <label>Anzahl Trainingstage<input type="number" name="fahrt_tage" min="1" max="92" data-fahrt-tage<?php echo !empty($entwurf['fahrt_tage']) ? ' value="' . (int) $entwurf['fahrt_tage'] . '" data-manuell="1"' : ''; ?>></label>
                <label>Einfache Strecke (km)<input type="number" name="fahrt_km" min="0" max="300" step="0.5" inputmode="decimal" placeholder="z. B. 15" data-fahrt-km value="<?php echo esc_attr($entwurf['fahrt_km'] ?? ''); ?>"></label>
            </div>
        </div>

        <?php if ($mini) : ?>
            <div class="tsvp-abzeitraum tsvp-abzeitraum--fehler" data-minijob-grenze-hinweis hidden></div>
        <?php endif; ?>
        <div class="tsvp-total__teile" data-sum-teile hidden></div>
        <div class="tsvp-total tsvp-total--mehr">
            <div><span><strong data-sum-h>0</strong> Std.<?php echo $mehrere ? '' : '<span data-sum-satz> × ' . esc_html(tsvp_money($satz)) . '</span>'; ?></span><span data-sum-fahrt-zeile hidden> + Fahrtkosten <strong data-sum-fahrt>0,00 €</strong></span></div>
            <strong class="tsvp-total__eur" data-sum-eur><?php echo esc_html(tsvp_money(0)); ?></strong>
        </div>

        <label>Bemerkung <small>optional</small><textarea name="bemerkung" rows="3" placeholder="z. B. Vertretung für …"><?php echo esc_textarea($entwurf['bemerkung'] ?? ''); ?></textarea></label>
        <?php tsvp_sig_feld('Unterschrift Übungsleitung – ' . $u->name); ?>
        <label class="tsvp-check"><input type="checkbox" required> Ich bestätige, dass meine Angaben vollständig und richtig sind.</label>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary" data-sig-pflicht<?php disabled($satz <= 0); ?>>Abrechnung einreichen</button>
            <?php if ($entwurf) : ?><button type="submit" name="entwurf_verwerfen" value="1" class="tsvp-btn tsvp-btn--ghost" formnovalidate data-confirm="Zwischenstand wirklich löschen? Die eingetragenen Tage gehen verloren.">Zwischenstand löschen</button><?php endif; ?></div>
    </form>
    <?php
}

function tsvp_view_abrechnung_detail($u, $id)
{
    $row = tsvp_get_abrechnung($id);
    tsvp_back('Abrechnungen', ['bereich' => 'abrechnungen']);
    if (!tsvp_kann_sehen($u, $row)) {
        tsvp_empty('Nicht gefunden', 'Diese Abrechnung gibt es nicht oder du darfst sie nicht sehen.');
        return;
    }
    if (!empty($_GET['bearbeiten']) && tsvp_korrektur_darf($u)) {
        tsvp_abrechnung_korrektur_form($u, $row);
        return;
    }
    $labels = tsvp_status_abrechnung();
    $pos    = json_decode($row->positionen, true) ?: [];
    $bearb  = $row->bearbeitet_von ? tsvp_get_benutzer($row->bearbeitet_von) : null;
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Abrechnung <?php echo esc_html(tsvp_ist_quartal($row->monat) ? tsvp_quartal_label($row->monat) : tsvp_monat($row->monat)); ?></h2>
            <p class="tsvp-muted"><?php echo esc_html($row->person . ' · ' . tsvp_abteilung_name($row->abteilung_id)); ?></p></div>
        <div class="tsvp-pagehead__actions"><?php echo tsvp_badge($row->status, $labels); ?>
            <?php if (tsvp_korrektur_darf($u)) : ?><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-noprint" href="<?php echo esc_url(tsvp_link(['bereich' => isset($row->zweck) ? 'auszahlungen' : 'abrechnungen', 'id' => $row->id, 'bearbeiten' => 1])); ?>">✎ Bearbeiten</a><?php endif; ?>
            <button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button></div>
    </div>
    <?php if (function_exists('tsvp_druck_kopf')) {
        tsvp_druck_kopf('Übungsleiter-Abrechnung', (string) $row->person, ['Zeitraum' => tsvp_ist_quartal($row->monat) ? tsvp_quartal_label($row->monat) : tsvp_monat($row->monat), 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Beleg-Nr.' => 'A-' . $row->id, 'Status' => $labels[$row->status] ?? '']);
    } ?>

    <div class="tsvp-card">
        <dl class="tsvp-meta">
            <div><dt>Person</dt><dd><?php echo esc_html($row->person); ?></dd></div>
            <?php if (!empty($row->person_email) && is_email($row->person_email)) : ?><div class="tsvp-meta__mail"><dt>E-Mail</dt><dd><a href="mailto:<?php echo esc_attr($row->person_email); ?>"><?php echo esc_html($row->person_email); ?></a></dd></div><?php endif; ?>
            <div><dt>Abteilung</dt><dd><?php echo esc_html(tsvp_abteilung_name($row->abteilung_id)); ?></dd></div>
            <div><dt>Eingereicht</dt><dd><?php echo esc_html(tsvp_datum_utc($row->created_at, 'd.m.Y, H:i')); ?> Uhr</dd></div>
            <div><dt>Stundensatz</dt><dd><?php echo (float) $row->stundensatz > 0 ? esc_html(tsvp_money($row->stundensatz)) : 'je Termin (siehe unten)'; ?></dd></div>
            <div><dt>Stunden</dt><dd><?php echo esc_html(tsvp_num($row->stunden)); ?></dd></div>
            <div><dt>Vergütung Stunden</dt><dd><?php echo esc_html(tsvp_money($row->betrag - (float) ($row->fahrt_betrag ?? 0))); ?></dd></div>
            <div><dt>Fahrtkosten</dt><dd><?php echo (float) ($row->fahrt_betrag ?? 0) > 0 ? esc_html(tsvp_money($row->fahrt_betrag)) : '–'; ?></dd></div>
            <div><dt>Gesamt</dt><dd><strong><?php echo esc_html(tsvp_money($row->betrag)); ?></strong></dd></div>
            <?php if (!empty($row->lizenz)) : ?><div><dt>Lizenz</dt><dd><?php echo esc_html($row->lizenz); ?></dd></div><?php endif; ?>
            <?php if (tsvp_is_vorstand($u) && $row->person_iban) : ?>
                <div class="tsvp-meta__iban"><dt>IBAN</dt><dd><?php echo esc_html(tsvp_iban_format($row->person_iban)); ?></dd></div>
            <?php endif; ?>
        </dl>

        <?php $lz_alle = array_unique(array_map(function ($p) { return ($p['lizenz'] ?? '') . '|' . ($p['satz'] ?? ''); }, $pos)); ?>
        <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-table--plain tsvp-postabelle<?php echo count($lz_alle) <= 1 ? ' is-eine-lizenz' : ''; ?>">
            <?php $je_termin = (bool) array_filter($pos, function ($p) { return isset($p['satz']); });
            $mit_lz = $je_termin && count($lz_alle) > 1;   // gleiche Lizenz an allen Tagen: steht schon oben bei den Angaben
            $mit_zeit = (bool) array_filter($pos, function ($p) { return !empty($p['von']); }); // neue Abrechnungen: nur Stunden je Tag
            $mit_erfasst = (bool) array_filter($pos, function ($p) { return !empty($p['erfasst']); }); // Minijob: Tag der Erfassung
            $mit_vs = (bool) array_filter($pos, function ($p) { return isset($p['vorschlag']); }); // Vorschlag aus dem Hallenplan ?>
            <thead><tr><th>Datum</th><?php if ($mit_zeit) : ?><th>Zeit</th><?php endif; ?><?php if ($mit_erfasst) : ?><th>Erfasst am</th><?php endif; ?><th>Gruppe / Tätigkeit</th><?php if ($mit_lz) : ?><th class="tsvp-lz-spalte">Lizenz</th><?php endif; ?><?php if ($mit_vs) : ?><th class="num tsvp-vs-spalte">Vorschlag</th><?php endif; ?><th class="num">Abgerechnete Stunden</th></tr></thead>
            <tbody>
            <?php foreach ($pos as $p) : ?>
                <tr><td><?php echo esc_html(tsvp_datum($p['datum'] ?? '')); ?></td><?php if ($mit_zeit) : ?><td><?php echo !empty($p['von']) ? esc_html($p['von'] . '–' . $p['bis']) : '–'; ?></td><?php endif; ?><?php if ($mit_erfasst) : ?><td><?php echo !empty($p['erfasst']) ? esc_html(tsvp_datum($p['erfasst'])) : '–'; ?></td><?php endif; ?><td><?php echo esc_html($p['taetigkeit'] ?? ''); ?></td><?php if ($mit_lz) : ?><td class="tsvp-lz-spalte"><?php echo esc_html(($p['lizenz'] ?? '') . (isset($p['satz']) ? ' (' . tsvp_money($p['satz']) . ')' : '')); ?></td><?php endif; ?><?php if ($mit_vs) : $abw = isset($p['vorschlag']) && abs((float) $p['vorschlag'] - (float) ($p['stunden'] ?? 0)) > 0.001; ?><td class="num tsvp-muted tsvp-vs-spalte"><?php echo isset($p['vorschlag']) ? esc_html(tsvp_num($p['vorschlag'])) : '–'; ?></td><?php endif; ?><td class="num<?php echo !empty($abw) ? ' tsvp-abweichung' : ''; ?>"<?php echo !empty($abw) ? ' title="Weicht vom Vorschlag aus dem Hallenplan ab"' : ''; ?>><?php echo esc_html(tsvp_num($p['stunden'] ?? 0)); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <?php $fcol = ($mit_lz ? 4 : 3) - ($mit_zeit ? 0 : 1) + ($mit_erfasst ? 1 : 0);
                $teile = [];   // Aufschlüsselung je Gruppe, wenn verschiedene Sätze
                foreach ($pos as $p) {
                    if (!isset($p['satz'])) { $teile = []; break; }
                    $k = ($p['taetigkeit'] ?? '') . '|' . (float) $p['satz'];
                    if (!isset($teile[$k])) { $teile[$k] = ['name' => $p['taetigkeit'] ?? '', 'satz' => (float) $p['satz'], 'h' => 0]; }
                    $teile[$k]['h'] += (float) ($p['stunden'] ?? 0);
                }
                $aufteilen = count($teile) > 1 && count(array_unique(array_column($teile, 'satz'))) > 1;
                if ($aufteilen) : foreach ($teile as $t) : ?>
                    <tr class="tsvp-teilzeile"><td colspan="<?php echo $fcol; ?>"><?php echo esc_html(tsvp_num($t['h']) . ' Std. ' . $t['name'] . ' × ' . tsvp_money($t['satz'])); ?></td><?php if ($mit_vs) : ?><td class="tsvp-vs-spalte"></td><?php endif; ?><td class="num"><?php echo esc_html(tsvp_money($t['h'] * $t['satz'])); ?></td></tr>
                <?php endforeach; endif; ?>
                <tr><td colspan="<?php echo $fcol; ?>"><?php echo esc_html(tsvp_num($row->stunden)); ?> Std.<?php echo $aufteilen ? ' gesamt' : ((float) $row->stundensatz > 0 ? ' × ' . esc_html(tsvp_money($row->stundensatz)) : ' (Sätze je Termin)'); ?></td><?php if ($mit_vs) : ?><td class="tsvp-vs-spalte"></td><?php endif; ?><td class="num"><?php echo esc_html(tsvp_money($row->betrag - (float) ($row->fahrt_betrag ?? 0))); ?></td></tr>
                <?php if ((float) ($row->fahrt_betrag ?? 0) > 0) : ?>
                    <tr><td colspan="<?php echo ($mit_lz ? 4 : 3) - ($mit_zeit ? 0 : 1) + ($mit_erfasst ? 1 : 0); ?>">Fahrtkosten: <?php echo (int) $row->fahrt_tage; ?> Tage × <?php echo esc_html(tsvp_num($row->fahrt_km)); ?> km × <?php echo esc_html(number_format(TSVP_KM_SATZ, 2, ',', '')); ?> €</td><?php if ($mit_vs) : ?><td class="tsvp-vs-spalte"></td><?php endif; ?><td class="num"><?php echo esc_html(tsvp_money($row->fahrt_betrag)); ?></td></tr>
                <?php endif; ?>
                <tr class="tsvp-table__total"><td colspan="<?php echo ($mit_lz ? 4 : 3) - ($mit_zeit ? 0 : 1) + ($mit_erfasst ? 1 : 0); ?>">Auszahlungsbetrag</td><?php if ($mit_vs) : ?><td class="tsvp-vs-spalte"></td><?php endif; ?><td class="num"><?php echo esc_html(tsvp_money($row->betrag)); ?></td></tr>
            </tfoot>
        </table></div>

        <?php if ($row->bemerkung !== '') : ?>
            <div class="tsvp-note"><strong>Bemerkung</strong><p><?php echo nl2br(esc_html($row->bemerkung)); ?></p></div>
        <?php endif; ?>
        <?php tsvp_korrektur_hinweis($row); ?>
        <?php $st_zeile = $bearb && !tsvp_vorstand_ohne_sig($row); // Vorstandsfreigabe steht schon unten bei den Unterschriften ?>
        <?php if ($row->kommentar !== '' || $st_zeile) : ?>
            <div class="tsvp-note tsvp-note--status"><?php if ($st_zeile) : ?><strong><?php echo esc_html(tsvp_status_text($labels[$row->status] ?? '', $row, $bearb)); ?></strong><?php endif; ?>
                <?php if ($row->kommentar !== '') : ?><p><?php echo nl2br(esc_html($row->kommentar)); ?></p><?php endif; ?></div>
        <?php endif; ?>
        <?php if (!empty($row->unterschrift)) : $frei = !empty($row->freigabe_von) ? tsvp_get_benutzer($row->freigabe_von) : null; ?>
            <h3 class="tsvp-sec">Unterschriften</h3>
            <div class="tsvp-sigs">
                <?php
                tsvp_sig_anzeige($row->unterschrift, 'Übungsleitung', $row->person . ', ' . tsvp_datum_utc($row->created_at));
                tsvp_sig_anzeige($row->unterschrift_freigabe ?? '', 'Freigabe', $frei ? $frei->name . ', ' . tsvp_datum_utc($row->freigabe_am) : 'noch offen');
                ?>
            </div>
        <?php endif; ?>
    </div>

    <?php tsvp_status_box($u, $row, 'abrechnung'); ?>
    <?php
}

/** Entscheidungs-Box für Abrechnungen und Anträge. */
function tsvp_status_box($u, $row, $typ)
{
    $sig_label = 'Unterschrift ' . $u->name;
    if ($typ === 'abrechnung') {
        $ok_status = 'freigegeben';
        $ok_label  = 'Freigeben';
        $kann_ok   = tsvp_kann_abrechnung_status($u, $row, 'freigegeben');
        $kann_aus  = tsvp_kann_abrechnung_status($u, $row, 'ausgezahlt');
        $aus_status = 'ausgezahlt';
    } elseif ($typ === 'kurs') {
        $ok_status = 'freigegeben';
        $ok_label  = 'Freigeben';
        $kann_ok   = tsvp_kann_kurs_status($u, $row, 'freigegeben');
        $kann_aus  = tsvp_kann_kurs_status($u, $row, 'verbucht');
        $aus_status = 'verbucht';
    } elseif ($row->status === 'pruefung_al' && tsvp_kann_antrag_status($u, $row, 'genehmigt')) {
        // Vorstand: direkt genehmigen, auch wenn die Abteilungsleitung noch nicht befürwortet hat
        $ok_status = 'genehmigt';
        $ok_label  = 'Genehmigen';
        $kann_ok   = true;
        $kann_aus  = false;
        $aus_status = 'ausgezahlt';
    } elseif ($row->status === 'pruefung_al') {
        $ok_status = 'eingereicht';
        $ok_label  = 'Befürworten & an Vorstand';
        $kann_ok   = tsvp_kann_antrag_status($u, $row, 'eingereicht');
        $kann_aus  = false;
        $aus_status = 'ausgezahlt';
    } else {
        $ok_status = 'genehmigt';
        $ok_label  = 'Genehmigen';
        $kann_ok   = tsvp_kann_antrag_status($u, $row, 'genehmigt');
        $kann_aus  = tsvp_kann_antrag_status($u, $row, 'ausgezahlt');
        $aus_status = 'ausgezahlt';
    }
    $kann_del = tsvp_kann_loeschen($u, $row);
    if (!$kann_ok && !$kann_aus && !$kann_del) {
        return;
    }
    $aktion = $typ === 'abrechnung' ? 'abrechnung' : ($typ === 'kurs' ? 'kurs' : 'antrag');
    echo '<div class="tsvp-card tsvp-decide">';
    if ($kann_ok) { ?>
        <form method="post" class="tsvp-form">
            <?php tsvp_form_fields($aktion . '_status'); ?>
            <input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
            <h3>Prüfen</h3>
            <?php tsvp_sig_feld($sig_label, 'unterschrift', 'Zum Freigeben unterschreiben – zum Ablehnen nicht nötig'); ?>
            <?php if (tsvp_is_vorstand($u)) : ?>
                <label class="tsvp-check tsvp-ohne-sig"><input type="checkbox" name="ohne_unterschrift" value="1" data-ohne-sig> Ohne Unterschrift freigeben <small class="tsvp-muted">– im Beleg steht dann „Freigegeben durch den Vorstand“ mit deinem Namen, Datum und Uhrzeit</small></label>
            <?php endif; ?>
            <label>Kommentar <small>bei Ablehnung Pflicht</small><textarea name="kommentar" rows="2"></textarea></label>
            <div class="tsvp-actions">
                <button class="tsvp-btn tsvp-btn--primary" name="status" value="<?php echo esc_attr($ok_status); ?>" data-sig-pflicht><?php echo esc_html($ok_label); ?></button>
                <button class="tsvp-btn tsvp-btn--danger" name="status" value="abgelehnt">Ablehnen</button>
            </div>
        </form>
    <?php }
    if ($kann_aus) { ?>
        <form method="post" class="tsvp-form">
            <?php tsvp_form_fields($aktion . '_status'); ?>
            <input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
            <?php if ($typ === 'kurs') : ?>
                <h3>Verbuchen</h3>
                <p class="tsvp-muted">Markiere die Kursabrechnung als erledigt, sobald die Einnahmen auf dem Vereinskonto eingegangen sind.</p>
                <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary" name="status" value="verbucht">Als verbucht markieren</button></div>
            <?php else : ?>
                <h3>Auszahlung</h3>
                <p class="tsvp-muted">Markiere den Vorgang als erledigt, sobald das Geld überwiesen ist.</p>
                <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary" name="status" value="<?php echo esc_attr($aus_status); ?>">Als ausgezahlt markieren</button></div>
            <?php endif; ?>
        </form>
    <?php }
    if ($kann_del) { ?>
        <form method="post" class="tsvp-form tsvp-form--inline">
            <?php tsvp_form_fields($aktion . '_loeschen'); ?>
            <input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" data-confirm="Wirklich löschen? Das lässt sich nicht rückgängig machen.">
                <?php echo (int) $row->benutzer_id === (int) $u->id && in_array($row->status, ['eingereicht', 'pruefung_al'], true) ? 'Zurückziehen & löschen' : 'Löschen'; ?></button>
        </form>
    <?php }
    echo '</div>';
}

/* ------------------------------------------------------------------ */
/* Auszahlungsanträge                                                  */
/* ------------------------------------------------------------------ */

function tsvp_view_auszahlungen($u)
{
    if (!empty($_GET['neu'])) {
        tsvp_view_antrag_form($u);
        return;
    }
    if (!empty($_GET['id'])) {
        tsvp_view_antrag_detail($u, absint($_GET['id']));
        return;
    }
    if (tsvp_darf_verwalten($u) && function_exists('tsvp_abr_liste')) : ?>
        <div class="tsvp-pagehead">
            <div><h2>Abrechnungen</h2><p class="tsvp-muted">Auszahlungsanträge für Auslagen, Anschaffungen, Startgelder & Co.</p></div>
            <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'auszahlungen', 'neu' => 1]); ?>">+ Neuer Antrag</a></div>
        </div>
        <?php tsvp_abrechnung_umschalter($u, 'auszahlungen');
        tsvp_abr_liste($u, 'auszahlung');
        return;
    endif;

    global $wpdb;
    $filter = isset($_GET['filter']) ? sanitize_key($_GET['filter']) : '';
    $labels = tsvp_status_antrag();
    $where  = tsvp_scope_sql($u);
    if (isset($labels[$filter])) {
        $where .= $wpdb->prepare(' AND x.status = %s', $filter);
    }
    $rows = $wpdb->get_results(
        'SELECT x.*, b.name AS person FROM ' . tsvp_t('antraege') . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . " b ON b.id = x.benutzer_id
         WHERE $where ORDER BY x.created_at DESC LIMIT 300"
    );
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Abrechnungen</h2><p class="tsvp-muted">Auszahlungsanträge für Auslagen, Anschaffungen, Startgelder & Co. – der Vorstand entscheidet.</p></div>
        <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'auszahlungen', 'neu' => 1]); ?>">+ Neuer Antrag</a></div>
    </div>
    <?php tsvp_abrechnung_umschalter($u, 'auszahlungen'); ?>
    <div class="tsvp-chips">
        <?php foreach (['' => 'Alle'] + $labels as $k => $l) : ?>
            <a class="<?php echo $k === $filter ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(array_filter(['bereich' => 'auszahlungen', 'filter' => $k])); ?>"><?php echo esc_html($l); ?></a>
        <?php endforeach; ?>
    </div>
    <?php
    if (!$rows) {
        tsvp_empty('Keine Anträge', 'Hier erscheinen Auszahlungsanträge, sobald jemand einen stellt.');
        return;
    }
    ?>
    <div class="tsvp-tablewrap"><table class="tsvp-table">
        <thead><tr><th class="tsvp-hide-sm">Datum</th><th>Zweck</th><th class="tsvp-hide-sm">Abteilung</th><th class="tsvp-hide-sm">Von</th><th class="num">Betrag</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r) : $link = tsvp_link(['bereich' => 'auszahlungen', 'id' => $r->id]); ?>
            <tr data-href="<?php echo $link; ?>">
                <td class="tsvp-hide-sm"><?php echo esc_html(tsvp_datum_utc($r->created_at)); ?></td>
                <td><a href="<?php echo $link; ?>"><?php echo esc_html($r->zweck); ?></a></td>
                <td class="tsvp-hide-sm"><?php echo esc_html(tsvp_abteilung_name($r->abteilung_id)); ?></td>
                <td class="tsvp-hide-sm"><?php echo esc_html($r->person); ?></td>
                <td class="num"><?php echo esc_html(tsvp_money($r->betrag)); ?></td>
                <td><?php echo tsvp_badge($r->status, $labels); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

function tsvp_view_antrag_form($u)
{
    tsvp_back('Auszahlungsanträge', ['bereich' => 'auszahlungen']);
    $ul = !tsvp_darf_verwalten($u);
    ?>
    <div class="tsvp-pagehead"><div><h2>Neuer Auszahlungsantrag</h2>
        <p class="tsvp-muted"><?php echo $ul ? 'Deine Abteilungsleitung prüft und unterschreibt, danach entscheidet der Vorstand.' : 'Der Vorstand wird automatisch per E-Mail informiert.'; ?></p></div></div>
    <form method="post" enctype="multipart/form-data" class="tsvp-card tsvp-form" data-tsvp-antrag>
        <?php tsvp_form_fields('antrag_speichern'); ?>
        <div class="tsvp-grid">
            <label>Wofür? <input type="text" name="zweck" maxlength="255" required placeholder="z. B. Material für die E-Jugend"></label>
            <?php if ($u->abteilung_id && !tsvp_is_vorstand($u)) : ?>
                <div class="tsvp-field"><span>Abteilung</span><strong><?php echo esc_html(tsvp_abteilung_name($u->abteilung_id)); ?></strong></div>
            <?php else : ?>
                <label>Abteilung<select name="abteilung_id"><?php echo tsvp_abteilung_options((int) $u->abteilung_id); ?></select></label>
            <?php endif; ?>
        </div>

        <h3 class="tsvp-sec">Belege</h3>
        <div class="tsvp-rows__head tsvp-rows__head--beleg"><span>Belegdatum</span><span>Art der Ausgabe / Aussteller / Verwendungszweck</span><span>Betrag (€)</span><span></span></div>
        <div class="tsvp-rows" data-rows>
            <div class="tsvp-row tsvp-row--beleg" data-row>
                <input type="date" name="pos_datum[]" aria-label="Belegdatum">
                <input type="text" name="pos_text[]" maxlength="190" required placeholder="z. B. Sporthaus Müller – 10 Bälle" aria-label="Verwendungszweck">
                <input type="number" name="pos_betrag[]" step="0.01" min="0.01" inputmode="decimal" required placeholder="0,00" aria-label="Betrag">
                <button type="button" class="tsvp-iconbtn" data-remove aria-label="Zeile entfernen"><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg></button>
            </div>
        </div>
        <button type="button" class="tsvp-btn tsvp-btn--ghost" data-add>+ Beleg hinzufügen</button>
        <div class="tsvp-total"><span>Gesamtbetrag</span><strong class="tsvp-total__eur" data-antrag-summe>0,00 €</strong></div>

        <label>Belegdateien <small>bis zu 10 Dateien (PDF, Fotos, Office), je max. 20 MB</small><input type="file" name="belege[]" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.odt,.ods" data-max-dateien="10"></label>
        <label>Beschreibung <small>optional</small><textarea name="beschreibung" rows="2" placeholder="Hintergrund, Anlass …"></textarea></label>

        <fieldset class="tsvp-fieldset">
            <legend>Auszahlung an</legend>
            <div class="tsvp-grid">
                <label>Kontoinhaber*in<input type="text" name="empfaenger" maxlength="190" required value="<?php echo esc_attr($u->name); ?>"></label>
                <label>IBAN<input type="text" name="iban" maxlength="42" required autocomplete="off" value="<?php echo esc_attr(tsvp_iban_format($u->iban)); ?>" placeholder="DE00 0000 0000 0000 0000 00"></label>
            </div>
        </fieldset>
        <?php tsvp_sig_feld('Unterschrift Antragsteller*in – ' . $u->name); ?>
        <label class="tsvp-check"><input type="checkbox" required> Ich bestätige, dass die Angaben richtig sind und die Belege vorliegen.</label>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary" data-sig-pflicht>Antrag stellen</button></div>
    </form>
    <?php
}

function tsvp_view_antrag_detail($u, $id)
{
    $row = tsvp_get_antrag($id);
    tsvp_back('Auszahlungsanträge', ['bereich' => 'auszahlungen']);
    if (!tsvp_kann_sehen($u, $row)) {
        tsvp_empty('Nicht gefunden', 'Diesen Antrag gibt es nicht oder du darfst ihn nicht sehen.');
        return;
    }
    if (!empty($_GET['bearbeiten']) && tsvp_korrektur_darf($u)) {
        tsvp_antrag_korrektur_form($u, $row);
        return;
    }
    $labels = tsvp_status_antrag();
    $bearb  = $row->bearbeitet_von ? tsvp_get_benutzer($row->bearbeitet_von) : null;
    ?>
    <div class="tsvp-pagehead">
        <div><h2><?php echo esc_html($row->zweck); ?></h2><p class="tsvp-muted"><?php echo esc_html('Antrag von ' . $row->person . ' · ' . tsvp_abteilung_name($row->abteilung_id)); ?></p></div>
        <div class="tsvp-pagehead__actions"><?php echo tsvp_badge($row->status, $labels); ?>
            <?php if (tsvp_korrektur_darf($u)) : ?><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-noprint" href="<?php echo esc_url(tsvp_link(['bereich' => isset($row->zweck) ? 'auszahlungen' : 'abrechnungen', 'id' => $row->id, 'bearbeiten' => 1])); ?>">✎ Bearbeiten</a><?php endif; ?>
            <button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button></div>
    </div>
    <?php if (function_exists('tsvp_druck_kopf')) {
        tsvp_druck_kopf('Auszahlungsantrag', (string) $row->person, ['Zweck' => $row->zweck, 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Beleg-Nr.' => 'B-' . $row->id, 'Status' => $labels[$row->status] ?? '']);
    } ?>
    <div class="tsvp-card">
        <div class="tsvp-amount"><?php echo esc_html(tsvp_money($row->betrag)); ?></div>
        <dl class="tsvp-meta">
            <div><dt>Beantragt von</dt><dd><?php echo esc_html($row->person); ?></dd></div>
            <div><dt>Abteilung</dt><dd><?php echo esc_html(tsvp_abteilung_name($row->abteilung_id)); ?></dd></div>
            <div><dt>Gestellt am</dt><dd><?php echo esc_html(tsvp_datum_utc($row->created_at, 'd.m.Y, H:i')); ?> Uhr</dd></div>
            <div><dt>Empfänger*in</dt><dd><?php echo esc_html($row->empfaenger); ?></dd></div>
            <?php if ($row->iban) : ?><div class="tsvp-meta__iban"><dt>IBAN</dt><dd><?php echo esc_html(tsvp_iban_format($row->iban)); ?></dd></div><?php endif; ?>
        </dl>
        <?php $pos = tsvp_antrag_positionen($row); if ($pos) : ?>
            <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-table--plain">
                <thead><tr><th>Belegdatum</th><th>Verwendungszweck</th><th class="num">Betrag</th></tr></thead>
                <tbody><?php foreach ($pos as $p) : ?>
                    <tr><td><?php echo !empty($p['datum']) ? esc_html(tsvp_datum($p['datum'])) : '–'; ?></td><td><?php echo esc_html($p['text'] ?? ''); ?></td><td class="num"><?php echo esc_html(tsvp_money($p['betrag'] ?? 0)); ?></td></tr>
                <?php endforeach; ?></tbody>
                <tfoot><tr class="tsvp-table__total"><td colspan="2">Gesamtbetrag</td><td class="num"><?php echo esc_html(tsvp_money($row->betrag)); ?></td></tr></tfoot>
            </table></div>
        <?php endif; ?>
        <?php $belege = tsvp_antrag_belege($row); if ($belege) : ?>
            <h3 class="tsvp-sec">Belegdateien</h3>
            <ul class="tsvp-dateien">
                <?php foreach ($belege as $n => $b) : ?>
                    <li><a href="<?php echo esc_url(add_query_arg(['tsvp_datei' => 'beleg', 'id' => $row->id, 'n' => $n], tsvp_page_url())); ?>" target="_blank" rel="noopener"><?php echo esc_html($b['name']); ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($row->beschreibung !== '') : ?>
            <div class="tsvp-note"><strong>Beschreibung</strong><p><?php echo nl2br(esc_html($row->beschreibung)); ?></p></div>
        <?php endif; ?>
        <?php tsvp_korrektur_hinweis($row); ?>
        <?php $st_zeile = $bearb && !tsvp_vorstand_ohne_sig($row); // Vorstandsfreigabe steht schon unten bei den Unterschriften ?>
        <?php if ($row->kommentar !== '' || $st_zeile) : ?>
            <div class="tsvp-note tsvp-note--status"><?php if ($st_zeile) : ?><strong><?php echo esc_html(tsvp_status_text($labels[$row->status] ?? '', $row, $bearb)); ?></strong><?php endif; ?>
                <?php if ($row->kommentar !== '') : ?><p><?php echo nl2br(esc_html($row->kommentar)); ?></p><?php endif; ?></div>
        <?php endif; ?>
        <?php if (!empty($row->unterschrift)) :
            $al   = !empty($row->al_von) ? tsvp_get_benutzer($row->al_von) : null;
            $frei = !empty($row->freigabe_von) ? tsvp_get_benutzer($row->freigabe_von) : null; ?>
            <h3 class="tsvp-sec">Unterschriften</h3>
            <div class="tsvp-sigs">
                <?php
                tsvp_sig_anzeige($row->unterschrift, 'Antragsteller*in', $row->person . ', ' . tsvp_datum_utc($row->created_at));
                if (!empty($row->unterschrift_al) || $row->status === 'pruefung_al') {
                    tsvp_sig_anzeige($row->unterschrift_al ?? '', 'Abteilungsleitung', $al ? $al->name . ', ' . tsvp_datum_utc($row->al_am) : 'noch offen');
                }
                tsvp_sig_anzeige($row->unterschrift_freigabe ?? '', 'Vorstand', $frei ? $frei->name . ', ' . tsvp_datum_utc($row->freigabe_am) : 'noch offen');
                ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
    tsvp_status_box($u, $row, 'antrag');
}

/* ------------------------------------------------------------------ */
/* Dokumente                                                           */
/* ------------------------------------------------------------------ */

function tsvp_dokument_item($u, $d, $mit_loeschen = true)
{
    $url  = esc_url(add_query_arg(['tsvp_datei' => 'dok', 'id' => $d->id], tsvp_page_url()));
    $kat  = tsvp_kategorien()[$d->kategorie] ?? '';
    $wann = !empty($d->sitzung_datum)
        ? '<span class="tsvp-doc__datum">Sitzung am ' . esc_html(tsvp_datum_de($d->sitzung_datum)) . '</span>'
        : 'hochgeladen am ' . esc_html(tsvp_datum_utc($d->created_at));
    $ts      = !empty($d->sitzung_datum) ? strtotime($d->sitzung_datum) : 0;
    $kuerzel = ['jahreshauptversammlung' => 'JHV', 'vereinsratssitzung' => 'VR', 'vorstandssitzung' => 'VS'][$d->kategorie] ?? tsvp_datei_typ($d->dateiname);
    $meta    = tsvp_datei_typ($d->dateiname) . ', ' . size_format((int) $d->groesse);
    ?>
    <li class="tsvp-doc tsvp-doc--<?php echo esc_attr($d->kategorie); ?>">
        <a href="<?php echo $url; ?>" target="_blank" rel="noopener">
            <?php if ($ts) : ?>
                <span class="tsvp-filetype tsvp-cal" title="Sitzung am <?php echo esc_attr(tsvp_datum($d->sitzung_datum)); ?>">
                    <b><?php echo esc_html(tsvp_datum_de($d->sitzung_datum, 'tag')); ?></b><span><?php echo esc_html(tsvp_datum_de($d->sitzung_datum, 'monat_kurz')); ?></span><span><?php echo esc_html(tsvp_datum_de($d->sitzung_datum, 'jahr')); ?></span>
                </span>
            <?php else : ?>
                <span class="tsvp-filetype" title="<?php echo esc_attr($kat); ?>"><?php echo esc_html($kuerzel); ?></span>
            <?php endif; ?>
            <span class="tsvp-list__main">
                <?php if ($kat !== '') : ?><span class="tsvp-badge tsvp-badge--<?php echo esc_attr($d->kategorie); ?>"><?php echo esc_html($kat); ?></span><?php endif; ?>
                <strong><?php echo esc_html($d->titel); ?></strong>
                <?php if ($d->beschreibung !== '') : ?><span class="tsvp-doc__desc"><?php echo esc_html($d->beschreibung); ?></span><?php endif; ?>
                <small><?php echo $wann; ?><span class="tsvp-doc__info"><?php echo esc_html($meta); ?></span></small></span>
        </a>
        <?php if ($mit_loeschen && (tsvp_is_vorstand($u) || (int) $d->benutzer_id === (int) $u->id)) : ?>
            <form method="post" class="tsvp-doc__del">
                <?php tsvp_form_fields('dokument_loeschen'); ?>
                <input type="hidden" name="id" value="<?php echo (int) $d->id; ?>">
                <button class="tsvp-iconbtn" aria-label="Dokument löschen" data-confirm="„<?php echo esc_attr($d->titel); ?>“ wirklich löschen?"><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg></button>
            </form>
        <?php endif; ?>
    </li>
    <?php
}

function tsvp_view_dokumente($u)
{
    global $wpdb;
    $kats  = tsvp_kategorien();
    $kat   = isset($_GET['kategorie']) ? sanitize_key($_GET['kategorie']) : '';
    $suche = isset($_GET['suche']) ? sanitize_text_field(wp_unslash($_GET['suche'])) : '';
    $where = tsvp_dokument_scope_sql($u);
    if (isset($kats[$kat])) {
        $where .= $wpdb->prepare(' AND x.kategorie = %s', $kat);
    }
    if ($suche !== '') {
        $like   = '%' . $wpdb->esc_like($suche) . '%';
        $where .= $wpdb->prepare(' AND (x.titel LIKE %s OR x.beschreibung LIKE %s)', $like, $like);
    }
    $docs = $wpdb->get_results('SELECT x.* FROM ' . tsvp_t('dokumente') . " x WHERE $where ORDER BY x.sitzung_datum DESC, x.created_at DESC LIMIT 500");
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Protokolle</h2><p class="tsvp-muted">Protokolle der Jahreshauptversammlung, der Vereinsrats- und Vorstandssitzungen – nur für Vorstand und Abteilungsleitungen (Vorstandssitzungen nur für den Vorstand).</p></div>
    </div>


    <?php
    // Startansicht: Kategorien als Kacheln.
    if (!isset($kats[$kat]) && $suche === '') {
        if (function_exists('tsvp_protokoll_box')) {
            tsvp_protokoll_box($u);
        }
        tsvp_dokument_kacheln($u, $kats);
        tsvp_dokument_suche($kat, $suche);
        tsvp_dokument_upload($u, $kats, $kat, !$docs);
        if (function_exists('tsvp_blanko_upload_box')) {
            tsvp_blanko_upload_box($u);
        }
        return;
    }

    if (isset($kats[$kat])) : ?>
        <a class="tsvp-back" href="<?php echo tsvp_link(['bereich' => 'dokumente']); ?>">← Alle Kategorien</a>
        <div class="tsvp-doctitel tsvp-doctitel--<?php echo esc_attr($kat); ?>">
            <span class="tsvp-kachel__icon"><?php echo tsvp_kategorie_icon($kat); ?></span>
            <h3><?php echo esc_html($kats[$kat]); ?></h3>
        </div>
    <?php else : ?>
        <a class="tsvp-back" href="<?php echo tsvp_link(['bereich' => 'dokumente']); ?>">← Alle Kategorien</a>
    <?php endif;
    tsvp_dokument_suche($kat, $suche);

    if (!$docs) {
        tsvp_empty($suche !== '' ? 'Nichts gefunden' : 'Noch keine Protokolle', $suche !== '' ? 'Versuch es mit einem anderen Suchbegriff.' : '');
    } else {
        echo '<ul class="tsvp-list">';
        foreach ($docs as $d) {
            tsvp_dokument_item($u, $d);
        }
        echo '</ul>';
    }
    if ($suche === '') {
        tsvp_dokument_upload($u, $kats, $kat, false);
    }
}

/** Formular „Protokoll hochladen“ (unter den Kacheln bzw. der Liste). */
function tsvp_dokument_upload($u, $kats, $kat, $offen)
{
    ?>
    <?php if (tsvp_darf_dokumente($u)) : ?>
        <details class="tsvp-card tsvp-upload"<?php echo $offen ? ' open' : ''; ?>>
            <summary>+ Protokoll hochladen</summary>
            <form method="post" enctype="multipart/form-data" class="tsvp-form">
                <?php tsvp_form_fields('dokument_hochladen'); ?>
                <div class="tsvp-grid">
                    <label>Titel<input type="text" name="titel" maxlength="190" required placeholder="z. B. Protokoll Jahreshauptversammlung 2026"></label>
                    <label>Kategorie<select name="kategorie">
                        <?php foreach ($kats as $k => $l) : if ($k === 'vorstandssitzung' && !tsvp_is_vorstand($u)) { continue; } ?><option value="<?php echo esc_attr($k); ?>"<?php selected($k, $kat ?: 'jahreshauptversammlung'); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
                    </select></label>
                </div>
                <div class="tsvp-grid">
                    <label>Datum der Sitzung<input type="date" name="sitzung_datum" required max="<?php echo esc_attr(current_time('Y-m-d')); ?>"></label>
                    <label>Kurzbeschreibung <small>optional</small><input type="text" name="beschreibung" maxlength="300"></label>
                </div>
                <p class="tsvp-small tsvp-muted">Sichtbar für Vorstand und Abteilungsleitungen<?php echo tsvp_is_vorstand($u) ? ' – Protokolle der Vorstandssitzung nur für den Vorstand' : ''; ?>.</p>
                <label>Datei <small>PDF, Bilder, Office – max. 20 MB</small><input type="file" name="datei" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.odt,.ods,.txt"></label>
                <label class="tsvp-check"><input type="checkbox" name="informieren" value="alle" checked> Alle Abteilungsleitungen per E-Mail informieren, dass es ein neues Protokoll gibt</label>
                <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Hochladen</button></div>
            </form>
        </details>
    <?php endif; ?>
    <?php
}

/** Suchfeld für die Dokumente. */
function tsvp_dokument_suche($kat, $suche)
{
    ?>
    <div class="tsvp-toolbar">
        <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-search">
            <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
            <input type="hidden" name="bereich" value="dokumente">
            <?php if ($kat) : ?><input type="hidden" name="kategorie" value="<?php echo esc_attr($kat); ?>"><?php endif; ?>
            <input type="search" name="suche" value="<?php echo esc_attr($suche); ?>" placeholder="<?php echo $kat ? 'In dieser Kategorie suchen …' : 'Alle Protokolle durchsuchen …'; ?>" aria-label="Protokolle durchsuchen">
        </form>
    </div>
    <?php
}

/** Symbol je Dokumenten-Kategorie. */
function tsvp_kategorie_icon($kat)
{
    $icons = [
        // Versammlung: Rednerpult mit Publikum
        'jahreshauptversammlung' => '<path d="M9 4h6v5H9z"/><path d="M12 9v4"/><path d="M8 13h8"/><circle cx="5" cy="17" r="1.6"/><circle cx="12" cy="17.5" r="1.6"/><circle cx="19" cy="17" r="1.6"/><path d="M2.5 21.5c.4-1.4 1.4-2.2 2.5-2.2s2.1.8 2.5 2.2M9.5 22c.4-1.4 1.4-2.2 2.5-2.2s2.1.8 2.5 2.2M16.5 21.5c.4-1.4 1.4-2.2 2.5-2.2s2.1.8 2.5 2.2"/>',
        // Sitzung: runder Tisch mit Stühlen
        // Vorstandssitzung: Tisch mit wenigen Stühlen
        'vorstandssitzung'       => '<rect x="6" y="9" width="12" height="6" rx="1.5"/><circle cx="9" cy="5.5" r="1.6"/><circle cx="15" cy="5.5" r="1.6"/><circle cx="9" cy="18.5" r="1.6"/><circle cx="15" cy="18.5" r="1.6"/>',
        'vereinsratssitzung'     => '<ellipse cx="12" cy="12" rx="5" ry="3.5"/><circle cx="12" cy="4.5" r="1.6"/><circle cx="12" cy="19.5" r="1.6"/><circle cx="3.8" cy="12" r="1.6"/><circle cx="20.2" cy="12" r="1.6"/><circle cx="6" cy="6.5" r="1.4"/><circle cx="18" cy="6.5" r="1.4"/>',
    ];
    $svg = $icons[$kat] ?? '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>';
    return '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg>';
}

/** Kachel-Übersicht der Kategorien. */
function tsvp_dokument_kacheln($u, $kats)
{
    global $wpdb;
    $rows  = $wpdb->get_results('SELECT x.kategorie, COUNT(*) AS anzahl, MAX(x.sitzung_datum) AS letzte FROM ' . tsvp_t('dokumente') . ' x WHERE ' . tsvp_dokument_scope_sql($u) . ' GROUP BY x.kategorie');
    $infos = [];
    foreach ($rows as $r) {
        $infos[$r->kategorie] = $r;
    }
    echo '<div class="tsvp-kacheln">';
    foreach ($kats as $k => $l) {
        $anzahl = isset($infos[$k]) ? (int) $infos[$k]->anzahl : 0;
        $letzte = isset($infos[$k]) && !empty($infos[$k]->letzte) ? $infos[$k]->letzte : '';
        ?>
        <a class="tsvp-kachel tsvp-kachel--<?php echo esc_attr($k); ?>" href="<?php echo tsvp_link(['bereich' => 'dokumente', 'kategorie' => $k]); ?>">
            <span class="tsvp-kachel__icon"><?php echo tsvp_kategorie_icon($k); ?></span>
            <span class="tsvp-kachel__text">
                <strong><?php echo str_replace(['Jahreshauptversammlung', 'Vereinsratssitzung', 'Vorstandssitzung'], ['Jahres&shy;haupt&shy;versammlung', 'Vereins&shy;rats&shy;sitzung', 'Vorstands&shy;sitzung'], esc_html($l)); ?></strong>
                <span class="tsvp-kachel__anzahl"><?php echo $anzahl === 1 ? '1 Protokoll' : $anzahl . ' Protokolle'; ?></span>
                <small><?php echo $letzte ? 'Letzte Sitzung: ' . esc_html(tsvp_datum_de($letzte)) : 'Noch nichts hochgeladen'; ?></small>
            </span>
            <span class="tsvp-kachel__pfeil" aria-hidden="true">›</span>
        </a>
        <?php
    }
    echo '</div>';
}

/* ------------------------------------------------------------------ */
/* Verwaltung                                                          */
/* ------------------------------------------------------------------ */

/** Öffnet „Verwaltung“ ohne weitere Angaben → Übersicht (nur Vorstand). */
function tsvp_verwaltung_uebersicht_offen($u)
{
    return tsvp_is_vorstand($u) && !array_diff(array_keys($_GET), ['bereich', 'page_id', 'n']);
}

function tsvp_view_verwaltung($u)
{
    if (tsvp_verwaltung_uebersicht_offen($u)) {
        tsvp_view_verwaltung_uebersicht($u);
        return;
    }
    $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'personen';
    if (in_array($tab, ['abteilungen', 'nutzung', 'email', 'lizenzen', 'mails', 'backup'], true) && !tsvp_is_vorstand($u)) {
        $tab = 'personen';
    }
    if ($tab === 'personen' && isset($_GET['person'])) {
        tsvp_view_person_form($u, $_GET['person'] === 'neu' ? 0 : absint($_GET['person']));
        return;
    }
    if ($tab === 'abteilungen') {
        // Abteilungen werden jetzt direkt unter „Abteilungen“ angelegt und umbenannt
        tsvp_view_abteilungen_uebersicht($u);
        return;
    }
    ?>
    <div class="tsvp-pagehead">
        <div><h2><?php echo tsvp_is_vorstand($u) ? 'Verwaltung' : 'Übungsleiter'; ?></h2><p class="tsvp-muted"><?php echo tsvp_is_vorstand($u) ? 'Alle Personen, Zugänge und Rollen – Abteilungen findest du unter „Abteilungen“.' : 'Übungsleitungen deiner Abteilung verwalten.'; ?></p></div>
        <?php if ($tab === 'personen') : ?>
            <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'person' => 'neu']); ?>">+ Person anlegen</a></div>
        <?php endif; ?>
    </div>
    <?php if (tsvp_is_vorstand($u)) : ?>
        <div class="tsvp-chips tsvp-chips--unter">
            <a class="<?php echo $tab === 'personen' ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'personen']); ?>">Personen</a>
            <a class="<?php echo $tab === 'nutzung' ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'nutzung']); ?>">Nutzungsbedingungen</a>
            <a class="<?php echo $tab === 'lizenzen' ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'lizenzen']); ?>">Lizenzen</a>
            <a class="<?php echo $tab === 'email' ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'email']); ?>">E-Mail</a>
            <?php $mf = function_exists('tsvp_maillog_fehler_anzahl') ? tsvp_maillog_fehler_anzahl() : 0; ?>
            <a class="<?php echo $tab === 'backup' ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'backup']); ?>">Backup</a>
            <a class="<?php echo $tab === 'mails' ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'mails']); ?>">Versendete E-Mails<?php echo $mf ? ' <span class="tsvp-chipzahl" title="Fehlgeschlagen in den letzten 7 Tagen">' . $mf . '</span>' : ''; ?></a>
        </div>
        <?php if ($tab === 'personen') : ?>
            <p class="tsvp-small tsvp-muted tsvp-willkommen-vorschau">Willkommensseite beim ersten Login ansehen: <a href="<?php echo tsvp_link(['bereich' => 'start', 'willkommen' => 'al']); ?>">Abteilungsleitung</a> · <a href="<?php echo tsvp_link(['bereich' => 'start', 'willkommen' => 'ul']); ?>">Übungsleitung</a></p>
        <?php endif; ?>
    <?php endif;

    if ($tab === 'lizenzen') {
        tsvp_view_lizenzen_verwaltung($u);
    } elseif ($tab === 'backup' && function_exists('tsvp_view_backup')) {
        tsvp_view_backup($u);
    } elseif ($tab === 'email') {
        tsvp_view_mail_einstellungen($u);
    } elseif ($tab === 'mails' && function_exists('tsvp_view_maillog')) {
        tsvp_view_maillog($u);
    } elseif ($tab === 'nutzung') {
        tsvp_view_nutzung_verwaltung($u);
    } elseif ($tab === 'abteilungen') {
        tsvp_view_abteilungen();
    } else {
        tsvp_view_personen($u);
    }
}

function tsvp_view_personen($u)
{
    global $wpdb;
    if (tsvp_is_vorstand($u) && !tsvp_abteilungen()) {
        echo '<div class="tsvp-notice tsvp-notice--warn">Tipp: Lege zuerst unter <a href="' . tsvp_link(['bereich' => 'abteilungen']) . '">Abteilungen</a> eure Abteilungen an – dann kannst du Personen zuordnen.</div>';
    }
    $tab = tsvp_t('benutzer');
    if (tsvp_is_vorstand($u)) {
        $rows = $wpdb->get_results("SELECT * FROM $tab WHERE geloescht = 0 ORDER BY aktiv DESC, FIELD(rolle,'vorstand','abteilungsleiter','al_ul','uebungsleiter'), name");
    } else {
        // eigene Abteilung + Übungsleiter anderer Abteilungen, die hier zusätzlich abrechnen
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $tab WHERE geloescht = 0 AND (abteilung_id = %d OR (abteilungen_weitere IS NOT NULL AND abteilungen_weitere <> '')) ORDER BY aktiv DESC, FIELD(rolle,'vorstand','abteilungsleiter','al_ul','uebungsleiter'), name", (int) $u->abteilung_id));
        $rows = array_values(array_filter((array) $rows, function ($r) use ($u) {
            return (int) $r->abteilung_id === (int) $u->abteilung_id || tsvp_person_auch_in($r, $u->abteilung_id);
        }));
    }
    if (!$rows) {
        tsvp_empty('Noch niemand angelegt');
        return;
    }

    // Status je Person berechnen
    $personen = [];
    foreach ($rows as $r) {
        $personen[] = ['p' => $r, 'st' => tsvp_person_status($r)];
    }

    // Kennzahlen (nur aktive Personen)
    $kz = ['angaben' => 0, 'vertrag' => 0, 'fz' => 0, 'lizenz' => 0, 'nutzung' => 0, 'zugang' => 0];
    $n_reg = count(array_filter($personen, function ($x) { return tsvp_ist_registrierung_offen($x['p']); }));
    foreach ($personen as $x) {
        if (!(int) $x['p']->aktiv) {
            continue;
        }
        foreach ($kz as $k => $n) {
            if (in_array($x['st'][$k][0], ['rot', 'gelb'], true)) {
                $kz[$k]++;
            }
        }
    }
    $filter = isset($_GET['filter']) ? sanitize_key($_GET['filter']) : '';
    $abt    = isset($_GET['abt']) ? ($_GET['abt'] === 'vorstand' ? 'vorstand' : absint($_GET['abt'])) : 0;
    $suche  = isset($_GET['suche']) ? sanitize_text_field(wp_unslash($_GET['suche'])) : '';
    $liste  = array_filter($personen, function ($x) use ($filter, $abt, $suche) {
        if ($filter === 'registrierung') {
            return tsvp_ist_registrierung_offen($x['p']);
        }
        if ($filter === 'inaktiv') {
            return !(int) $x['p']->aktiv && !tsvp_ist_registrierung_offen($x['p']);
        }
        if ($filter !== '' && (!(int) $x['p']->aktiv || !in_array($x['st'][$filter][0] ?? '', ['rot', 'gelb'], true))) {
            return false;
        }
        if ($abt === 'vorstand' ? $x['p']->rolle !== 'vorstand' : ($abt && (int) $x['p']->abteilung_id !== $abt && !tsvp_person_auch_in($x['p'], $abt))) {
            return false;
        }
        if ($suche !== '' && mb_stripos($x['p']->name . ' ' . $x['p']->email, $suche) === false) {
            return false;
        }
        return true;
    });

    // Sortierung (Dropdown)
    $sortierungen = ['abteilung' => 'Abteilung', 'name' => 'Name (A–Z)', 'rolle' => 'Rolle', 'handlung' => 'Handlungsbedarf zuerst', 'login' => 'Letzter Login'];
    $sort = isset($_GET['sort'], $sortierungen[$_GET['sort']]) ? sanitize_key($_GET['sort']) : 'abteilung';
    $rang_rolle = ['vorstand' => 0, 'abteilungsleiter' => 1, 'al_ul' => 2, 'uebungsleiter' => 3];
    // Vorstand wird wie eine eigene Abteilung geführt
    $abt_name = function ($r) use ($u) {
        if ($r->rolle === 'vorstand') {
            return '';
        }
        if (!tsvp_is_vorstand($u) && (int) $r->abteilung_id !== (int) $u->abteilung_id) {
            return tsvp_abteilung_name($u->abteilung_id);   // Übungsleiter aus einer anderen Abteilung: bei uns einsortieren
        }
        return (int) $r->abteilung_id ? tsvp_abteilung_name($r->abteilung_id) : 'Ohne Abteilung';
    };
    $probleme = function ($x) {
        $n = 0;
        foreach ($x['st'] as $s) {
            $n += $s[0] === 'rot' ? 10 : ($s[0] === 'gelb' ? 1 : 0);
        }
        return $n;
    };
    $nach_name = function ($a, $b) { return strcasecmp($a['p']->name, $b['p']->name); };
    usort($liste, function ($a, $b) use ($sort, $rang_rolle, $abt_name, $probleme, $nach_name) {
        $pa = $a['p']; $pb = $b['p'];
        // Offene Registrierungen ganz oben, Deaktivierte immer ans Ende
        $ra = tsvp_ist_registrierung_offen($pa) ? 0 : ((int) $pa->aktiv ? 1 : 2);
        $rb = tsvp_ist_registrierung_offen($pb) ? 0 : ((int) $pb->aktiv ? 1 : 2);
        if ($ra !== $rb) {
            return $ra - $rb;
        }
        switch ($sort) {
            case 'name':
                return $nach_name($a, $b);
            case 'rolle':
                return ($rang_rolle[$pa->rolle] ?? 9) - ($rang_rolle[$pb->rolle] ?? 9) ?: $nach_name($a, $b);
            case 'handlung':
                return $probleme($b) - $probleme($a) ?: $nach_name($a, $b);
            case 'login':
                return strcmp((string) $pb->last_login, (string) $pa->last_login) ?: $nach_name($a, $b);
            default:
                // Gesamtverein (Vorstand) zuerst, dann Abteilungen A–Z; darin Leitung vor Übungsleitung
                $ka = $abt_name($pa); $kb = $abt_name($pb);
                if ($ka !== $kb) {
                    $rang = function ($k) { return $k === '' ? 0 : ($k === 'Ohne Abteilung' ? 2 : 1); };
                    return ($rang($ka) - $rang($kb)) ?: strcasecmp($ka, $kb);
                }
                return ($rang_rolle[$pa->rolle] ?? 9) - ($rang_rolle[$pb->rolle] ?? 9) ?: $nach_name($a, $b);
        }
    });

    $kacheln = [
        'angaben' => ['Angaben fehlen', 'Persönliche Angaben (Geburtsdatum oder Anschrift) fehlen'],
        'vertrag' => ['Vertrag fehlt / offen', 'Übungsleitervertrag fehlt, ist noch nicht unterschrieben oder läuft ab'],
        'fz'      => ['Führungszeugnis', 'fehlt, abgelaufen oder läuft in 60 Tagen ab'],
        'lizenz'  => ['Lizenz läuft ab', 'abgelaufen oder läuft in 60 Tagen ab'],
        'nutzung' => ['Nutzungsbed. offen', 'Nutzungsbedingungen noch nicht akzeptiert'],
        'zugang'  => ['Einladung offen', 'eingeladen, aber noch kein Passwort festgelegt'],
    ];
    $basis = function ($extra = []) use ($abt, $suche, $sort) {
        return tsvp_link(array_filter(['bereich' => 'verwaltung', 'tab' => 'personen', 'abt' => $abt, 'suche' => $suche, 'sort' => $sort === 'abteilung' ? '' : $sort] + $extra));
    };
    ?>
    <div class="tsvp-pkacheln">
        <a class="tsvp-pkachel<?php echo $filter === '' ? ' is-aktiv' : ''; ?>" href="<?php echo $basis(); ?>">
            <strong><?php echo count(array_filter($personen, function ($x) { return (int) $x['p']->aktiv; })); ?></strong><span>Aktive Personen</span></a>
        <?php if ($n_reg) : ?>
            <a class="tsvp-pkachel is-warn<?php echo $filter === 'registrierung' ? ' is-aktiv' : ''; ?>" href="<?php echo $basis(['filter' => $filter === 'registrierung' ? '' : 'registrierung']); ?>" title="Selbst registriert, wartet auf Freischaltung">
                <strong><?php echo (int) $n_reg; ?></strong><span>Registrierungen offen</span></a>
        <?php endif; ?>
        <?php foreach ($kacheln as $k => $t) :
            if (!$kz[$k] && $filter !== $k) {
                continue;   // nur Kacheln, bei denen etwas zu tun ist
            } ?>
            <a class="tsvp-pkachel<?php echo $kz[$k] ? ' is-warn' : ' is-ok'; ?><?php echo $filter === $k ? ' is-aktiv' : ''; ?>" href="<?php echo $basis(['filter' => $filter === $k ? '' : $k]); ?>" title="<?php echo esc_attr($t[1]); ?>">
                <strong><?php echo (int) $kz[$k]; ?></strong><span><?php echo esc_html($t[0]); ?></span></a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-pfilter">
        <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
        <input type="hidden" name="bereich" value="verwaltung"><input type="hidden" name="tab" value="personen">
        <?php if ($filter) : ?><input type="hidden" name="filter" value="<?php echo esc_attr($filter); ?>"><?php endif; ?>
        <label class="tsvp-pfilter__sort">Sortieren
            <select name="sort" onchange="this.form.submit()">
                <?php foreach ($sortierungen as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($sort, $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
            </select>
        </label>
        <input type="search" name="suche" value="<?php echo esc_attr($suche); ?>" placeholder="Name oder E-Mail suchen …" aria-label="Personen suchen">
        <?php if (tsvp_is_vorstand($u) && tsvp_abteilungen()) : ?>
            <select name="abt" onchange="this.form.submit()" aria-label="Abteilung">
                <option value="0">Alle Abteilungen</option>
                <option value="vorstand"<?php selected($abt, 'vorstand'); ?>>Vorstand</option>
                <?php foreach (tsvp_abteilungen() as $id => $name) : ?><option value="<?php echo (int) $id; ?>"<?php selected($abt, $id); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <a class="tsvp-pfilter__inaktiv<?php echo $filter === 'inaktiv' ? ' is-aktiv' : ''; ?>" href="<?php echo $basis(['filter' => $filter === 'inaktiv' ? '' : 'inaktiv']); ?>">Deaktivierte</a>
        <?php if ($filter || $abt || $suche) : ?><a class="tsvp-pfilter__reset" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'personen']); ?>">Filter zurücksetzen</a><?php endif; ?>
    </form>

    <?php if (!$liste) {
        tsvp_empty('Niemand gefunden', 'Für diesen Filter gibt es keine Personen.');
        return;
    } ?>
    <?php if ($sort === 'abteilung') :
        // Je Abteilung eine Kachel: Vorstand zuerst, dann die Abteilungen, Registrierungen oben, Deaktivierte am Ende
        $gruppen = [];
        foreach ($liste as $x) {
            $q = $x['p'];
            $g = tsvp_ist_registrierung_offen($q) ? 'Neue Registrierungen – bitte freischalten' : ((int) $q->aktiv ? ($abt_name($q) ?: 'Vorstand') : 'Deaktiviert');
            $gruppen[$g][] = $x;
        } ?>
        <div class="tsvp-pgrid">
            <?php foreach ($gruppen as $gname => $leute) :
                $n_fehlt = count(array_filter($leute, function ($x) { return (bool) tsvp_person_offen_liste($x['st']); }));
                $klasse = strpos($gname, 'Registrierungen') === 0 ? ' is-registrierung' : ($gname === 'Deaktiviert' ? ' is-inaktiv' : ($gname === 'Vorstand' ? ' is-vorstand' : '')); ?>
                <section class="tsvp-card tsvp-pkarte<?php echo $klasse; ?>">
                    <header class="tsvp-pkarte__kopf">
                        <h3><?php echo esc_html($gname); ?></h3>
                        <span class="tsvp-pkarte__zahl"><?php echo count($leute) === 1 ? '1 Person' : count($leute) . ' Personen'; ?></span>
                        <?php if ($n_fehlt) : ?><span class="tsvp-pkarte__fehlt" title="Bei <?php echo (int) $n_fehlt; ?> fehlt etwas"><span class="tsvp-fehlt-mark tsvp-fehlt-mark--rot">!</span><?php echo (int) $n_fehlt; ?></span><?php endif; ?>
                    </header>
                    <ul class="tsvp-pkarte__liste">
                        <?php foreach ($leute as $x) :
                            $r = $x['p'];
                            $st = $x['st'];
                            $edit = tsvp_kann_person_bearbeiten($u, $r);
                            $link = $edit ? tsvp_link(['bereich' => 'verwaltung', 'person' => $r->id]) : '';
                            $fehlt = tsvp_person_offen_liste($st);
                            $fremd = !tsvp_is_vorstand($u) && (int) $r->abteilung_id !== (int) $u->abteilung_id;
                            $rolle = $fremd ? 'Übungsleitung' : tsvp_rolle_label($r);
                            $weitere = ltrim(tsvp_person_weitere_text($r), ' ·');
                            $zuletzt = tsvp_ist_registrierung_offen($r) ? 'registriert ' . tsvp_datum_utc($r->registriert_am, 'd.m.y')
                                : (!empty($r->last_login) ? 'zuletzt ' . tsvp_datum_utc($r->last_login, 'd.m.y') : (!empty($r->eingeladen_am) ? 'eingeladen ' . tsvp_datum_utc($r->eingeladen_am, 'd.m.y') : 'noch nie online')); ?>
                            <li>
                                <<?php echo $edit ? 'a href="' . $link . '"' : 'div'; ?> class="tsvp-pkarte__person">
                                    <?php echo tsvp_avatar($r); ?>
                                    <span class="tsvp-pkarte__text"><strong><?php echo esc_html($r->name); ?><?php if ($fehlt) : ?> <span class="tsvp-fehlt-mark tsvp-fehlt-mark--<?php echo esc_attr(tsvp_person_offen_farbe($st)); ?>" title="<?php echo esc_attr('Fehlt: ' . implode(', ', $fehlt)); ?>" aria-label="<?php echo esc_attr('Hier fehlt etwas: ' . implode(', ', $fehlt)); ?>">!</span><?php endif; ?></strong>
                                        <small><?php echo esc_html($rolle . ($weitere !== '' ? ' · ' . $weitere : '')); ?></small></span>
                                    <small class="tsvp-pkarte__zuletzt"><?php echo esc_html($zuletzt); ?></small>
                                </<?php echo $edit ? 'a' : 'div'; ?>>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>
        <p class="tsvp-legende tsvp-small tsvp-muted"><span class="tsvp-fehlt-mark tsvp-fehlt-mark--rot">!</span> hier fehlt etwas · <span class="tsvp-fehlt-mark tsvp-fehlt-mark--gelb">!</span> bald fällig – was genau, siehst du in der Person.</p>
        <?php return;
    endif; ?>
    <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-ptabelle">
        <thead><tr><th>Person</th><th class="tsvp-ptabelle__loginkopf">Zuletzt online</th></tr></thead>
        <tbody>
        <?php $gruppe_vorher = null;
        foreach ($liste as $x) :
            $r    = $x['p'];
            $st   = $x['st'];
            if ($sort === 'abteilung') {
                $gname = function ($q) use ($abt_name) {
                    return tsvp_ist_registrierung_offen($q) ? 'Neue Registrierungen – bitte freischalten' : ((int) $q->aktiv ? ($abt_name($q) ?: 'Vorstand') : 'Deaktiviert');
                };
                $gruppe = $gname($r);
                if ($gruppe !== $gruppe_vorher) {
                    $anz = count(array_filter($liste, function ($y) use ($gruppe, $gname) {
                        return $gname($y['p']) === $gruppe;
                    }));
                    echo '<tr class="tsvp-pgruppe"><td colspan="2">' . esc_html($gruppe) . ' <span>' . (int) $anz . '</span></td></tr>';
                    $gruppe_vorher = $gruppe;
                }
            }
            $edit = tsvp_kann_person_bearbeiten($u, $r);
            $link = $edit ? tsvp_link(['bereich' => 'verwaltung', 'person' => $r->id]) : ''; ?>
            <tr class="<?php echo tsvp_ist_registrierung_offen($r) ? 'is-registrierung' : ((int) $r->aktiv ? '' : 'is-inaktiv'); ?><?php echo $edit ? ' is-klickbar' : ''; ?>"<?php echo $edit ? ' data-href="' . $link . '"' : ''; ?>>
                <?php $fremd = !tsvp_is_vorstand($u) && (int) $r->abteilung_id !== (int) $u->abteilung_id;
                $unter = $fremd ? 'Übungsleitung · ' . tsvp_abteilung_name($r->abteilung_id)
                    : tsvp_rolle_label($r) . ($sort !== 'abteilung' ? ' · ' . ($r->rolle === 'vorstand' ? 'Vorstand' : ($r->abteilung_id ? tsvp_abteilung_name($r->abteilung_id) : 'Ohne Abteilung')) : '') . tsvp_person_weitere_text($r);
                $fehlt = tsvp_person_offen_liste($st); ?>
                <td class="tsvp-ptabelle__person"><div>
                    <?php echo tsvp_avatar($r); ?>
                    <span><span class="tsvp-ptabelle__name"><?php if ($edit) : ?><a href="<?php echo $link; ?>"><strong><?php echo esc_html($r->name); ?></strong></a><?php else : ?><strong><?php echo esc_html($r->name); ?></strong><?php endif; ?>
                        <?php if ($fehlt) : ?><span class="tsvp-fehlt-mark tsvp-fehlt-mark--<?php echo esc_attr(tsvp_person_offen_farbe($st)); ?>" title="<?php echo esc_attr('Fehlt: ' . implode(', ', $fehlt)); ?>" aria-label="<?php echo esc_attr('Hier fehlt etwas: ' . implode(', ', $fehlt)); ?>">!</span><?php endif; ?></span>
                        <small><?php echo esc_html($unter); ?></small></span>
                </div></td>
                <td class="tsvp-ptabelle__zuletzt">
                    <small class="tsvp-muted tsvp-ptabelle__login"><?php
                        if (tsvp_ist_registrierung_offen($r)) {
                            echo 'registriert am ' . esc_html(tsvp_datum_utc($r->registriert_am, 'd.m.y'));
                        } elseif (!empty($r->last_login)) {
                            echo 'zuletzt ' . esc_html(tsvp_datum_utc($r->last_login, 'd.m.y H:i'));
                        } elseif (!empty($r->eingeladen_am)) {
                            echo 'Einladung am ' . esc_html(tsvp_datum_utc($r->eingeladen_am, 'd.m.y'));
                        } else {
                            echo 'noch nie angemeldet';
                        } ?></small>

                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="tsvp-legende tsvp-small tsvp-muted"><span class="tsvp-fehlt-mark tsvp-fehlt-mark--rot">!</span> hier fehlt etwas · <span class="tsvp-fehlt-mark tsvp-fehlt-mark--gelb">!</span> bald fällig – was genau, siehst du in der Person.</p>
    <?php
}

/** Was bei einer Person fehlt oder bald fällig ist, als kurze Wörter (für das Ausrufezeichen). */
function tsvp_person_offen_liste($st)
{
    $namen = ['angaben' => 'Persönliche Angaben', 'vertrag' => 'Vertrag', 'fz' => 'Führungszeugnis', 'lizenz' => 'Lizenz', 'nutzung' => 'Nutzungsbedingungen', 'zugang' => 'Zugang'];
    $out = [];
    foreach ($namen as $k => $l) {
        if (isset($st[$k]) && in_array($st[$k][0], ['rot', 'gelb'], true)) {
            $out[$k] = $l;
        }
    }
    return $out;
}

/** rot, sobald etwas fehlt; gelb, wenn nur etwas bald fällig ist. */
function tsvp_person_offen_farbe($st)
{
    foreach ($st as $x) {
        if (($x[0] ?? '') === 'rot') {
            return 'rot';
        }
    }
    return 'gelb';
}

/** Kasten oben in der Person: was fehlt, mit Erklärung. */
function tsvp_person_fehlt_box($p)
{
    if (!$p) {
        return '';
    }
    $st = tsvp_person_status($p);
    $fehlt = tsvp_person_offen_liste($st);
    if (!$fehlt) {
        return '';
    }
    $farbe = tsvp_person_offen_farbe($st);
    echo '<div class="tsvp-fehlt-box tsvp-fehlt-box--' . esc_attr($farbe) . '"><span class="tsvp-fehlt-mark tsvp-fehlt-mark--' . esc_attr($farbe) . '">!</span><div><strong>' . ($farbe === 'rot' ? 'Hier fehlt noch etwas' : 'Hier wird bald etwas fällig') . '</strong><ul>';
    foreach ($fehlt as $k => $l) {
        echo '<li><strong>' . esc_html($l) . ':</strong> ' . esc_html($st[$k][2] ?? $st[$k][1]) . '</li>';
    }
    echo '</ul></div></div>';
    return implode(' ', array_keys($fehlt));
}

/** Nur was zu tun ist (gelb/rot) als kleine Marken – sonst „alles in Ordnung“. */
function tsvp_person_offen_html($st)
{
    $offen = [];
    foreach (['angaben' => 'Angaben', 'vertrag' => 'Vertrag', 'fz' => 'Führungszeugnis', 'lizenz' => 'Lizenz', 'nutzung' => 'Nutzungsbed.'] as $k => $l) {
        if (isset($st[$k]) && in_array($st[$k][0], ['rot', 'gelb'], true)) {
            $offen[] = '<span class="tsvp-st tsvp-st--' . esc_attr($st[$k][0]) . '" title="' . esc_attr($st[$k][2] ?? '') . '">' . esc_html($k === 'angaben' ? 'Angaben fehlen' : $l . ': ' . $st[$k][1]) . '</span>';
        }
    }
    return $offen ? implode(' ', $offen) : '<span class="tsvp-ptabelle__ok">✓ alles in Ordnung</span>';
}

/**
 * Ampel je Person: [farbe, kurztext, langtext] für vertrag, fz, lizenz, nutzung, zugang.
 * farbe: gruen | gelb | rot | na
 */
function tsvp_person_status($r)
{
    $heute = current_time('Y-m-d');
    $bald  = date('Y-m-d', strtotime($heute . ' +60 days'));
    $kurz  = function ($ymd) {
        return date_i18n('d.m.y', strtotime($ymd));
    };
    $uebt = in_array($r->rolle, ['uebungsleiter', 'al_ul'], true);
    $st   = [];

    // Vertrag
    if (!tsvp_braucht_vertrag($r->rolle)) {
        $st['vertrag'] = ['na', '–', 'Für diese Rolle nicht nötig'];
    } else {
        $v = tsvp_vertrag_aktuell($r->id);
        if (!$v) {
            $st['vertrag'] = ['rot', 'fehlt', 'Kein Übungsleitervertrag hinterlegt'];
        } elseif ($v->status !== 'gueltig') {
            $st['vertrag'] = ['gelb', 'in Arbeit', tsvp_vertrag_status_labels()[$v->status] ?? ''];
        } elseif ($v->gueltig_bis && $v->gueltig_bis < $heute) {
            $st['vertrag'] = ['rot', 'abgelaufen', 'Abgelaufen am ' . tsvp_datum($v->gueltig_bis)];
        } elseif ($v->gueltig_bis && $v->gueltig_bis <= $bald) {
            $st['vertrag'] = ['gelb', 'bis ' . $kurz($v->gueltig_bis), 'Läuft am ' . tsvp_datum($v->gueltig_bis) . ' ab'];
        } else {
            $st['vertrag'] = ['gruen', '✓ gültig', $v->gueltig_bis ? 'Gültig bis ' . tsvp_datum($v->gueltig_bis) : 'Gültig'];
        }
    }

    // Führungszeugnis
    if (!empty($r->fz_gesehen) && !empty($r->fz_bis)) {
        if ($r->fz_bis < $heute) {
            $st['fz'] = ['rot', 'abgelaufen', 'Abgelaufen am ' . tsvp_datum($r->fz_bis)];
        } elseif ($r->fz_bis <= $bald) {
            $st['fz'] = ['gelb', 'bis ' . $kurz($r->fz_bis), 'Läuft am ' . tsvp_datum($r->fz_bis) . ' ab'];
        } else {
            $st['fz'] = ['gruen', 'bis ' . $kurz($r->fz_bis), 'Eingesehen am ' . tsvp_datum($r->fz_am) . ', gültig bis ' . tsvp_datum($r->fz_bis)];
        }
    } else {
        $st['fz'] = $uebt ? ['rot', 'fehlt', 'Erweitertes Führungszeugnis nicht eingesehen'] : ['na', '–', 'Für diese Rolle nicht nötig'];
    }

    // Lizenz
    // Alle Lizenzen der Person; maßgeblich ist das früheste Ablaufdatum
    $alle_l = tsvp_person_lizenzen($r);
    $mit_bis = array_values(array_filter($alle_l, function ($q) { return $q[3] !== ''; }));
    usort($mit_bis, function ($a, $b) { return strcmp($a[3], $b[3]); });
    $kopien = tsvp_lizenz_nachweise($r);
    $info = implode("\n", array_map(function ($q) use ($kopien) {
        return $q[1] . ($q[3] !== '' ? ' – bis ' . tsvp_datum($q[3]) : '')
            . ($q[0] !== '' && !tsvp_lizenz_ohne_nachweis($q[0]) ? (isset($kopien[$q[0]]) ? ' (Kopie vorhanden)' : ' (Kopie fehlt)') : '');
    }, $alle_l));
    $mehr = count($alle_l) > 1 ? ' (+' . (count($alle_l) - 1) . ')' : '';
    if ($mit_bis) {
        $bis = $mit_bis[0][3];
        if ($bis < $heute) {
            $st['lizenz'] = ['rot', 'abgelaufen' . $mehr, $info];
        } elseif ($bis <= $bald) {
            $st['lizenz'] = ['gelb', 'bis ' . $kurz($bis) . $mehr, $info];
        } else {
            $st['lizenz'] = ['gruen', 'bis ' . $kurz($bis) . $mehr, $info];
        }
    } else {
        $nur_keine = $alle_l && !array_filter($alle_l, function ($q) { return !tsvp_lizenz_ohne_nachweis($q[0]); });
        $st['lizenz'] = ['na', $nur_keine ? 'keine Lizenz' . $mehr : ($alle_l ? 'ohne Datum' . $mehr : '–'), $info ?: 'Keine Lizenz hinterlegt'];
    }
    if (($r->rolle ?? '') === 'vorstand') {
        $st['lizenz'] = ['na', '–', 'Beim Vorstand nicht nötig – rechnet keine Stunden ab'];
    }

    // Persönliche Angaben (Geburtsdatum, Anschrift)
    $fehlt = function_exists('tsvp_fz_fehlende') && empty($r->funktionskonto) ? tsvp_fz_fehlende($r) : [];
    $st['angaben'] = $fehlt ? ['rot', 'fehlt', 'Fehlt: ' . implode(', ', $fehlt)] : ['gruen', '✓', 'Vollständig'];

    // Nutzungsbedingungen
    $zv = (int) ($r->zustimmung_version ?? 0);
    if ($zv >= tsvp_nutzung_version()) {
        $st['nutzung'] = ['gruen', '✓', 'Akzeptiert am ' . tsvp_datum_utc($r->zustimmung_am)];
    } else {
        $st['nutzung'] = ['gelb', $zv ? 'neu offen' : 'offen', $zv ? 'Neue Fassung noch nicht akzeptiert' : 'Noch nicht akzeptiert'];
    }

    // Zugang
    if (tsvp_ist_registrierung_offen($r)) {
        $st['zugang'] = ['gelb', 'Registrierung offen'];
    } elseif (!(int) $r->aktiv) {
        $st['zugang'] = ['na', 'deaktiviert'];
    } elseif ($r->pass_hash === '' && !$r->wp_user_id) {
        // Eingeladen = Einladung verschickt (oder ein noch offener Link); sonst noch kein Zugang
        $st['zugang'] = !empty($r->eingeladen_am) || (string) ($r->token_hash ?? '') !== ''
            ? ['gelb', 'eingeladen']
            : ['na', 'nicht eingeladen'];
    } else {
        $st['zugang'] = ['gruen', $r->wp_user_id && $r->pass_hash === '' ? 'über WordPress' : 'aktiv'];
    }
    return $st;
}

function tsvp_view_person_form($u, $id)
{
    $p   = $id ? tsvp_get_benutzer($id) : null;
    $von = (isset($_GET['von']) && $_GET['von'] === 'abteilungen' && tsvp_is_vorstand($u)) ? 'abteilungen' : '';
    if ($von) {
        $zur_abt = $p ? ((int) $p->abteilung_id ?: 'ohne') : (absint($_GET['abteilung'] ?? 0) ?: '');
        tsvp_back($zur_abt && $zur_abt !== 'ohne' ? tsvp_abteilung_name($zur_abt) : 'Abteilungen', array_filter(['bereich' => 'abteilungen', 'abt' => $zur_abt]));
    } else {
        tsvp_back(tsvp_is_vorstand($u) ? 'Personen' : 'Übungsleiter', ['bereich' => 'verwaltung', 'tab' => 'personen']);
    }
    // Vorbelegung, z. B. „+ Übungsleiter“ aus einer Abteilung heraus
    $vor_abteilung = isset($_GET['abteilung']) ? absint($_GET['abteilung']) : 0;
    $vor_rolle     = isset($_GET['rolle']) && isset(tsvp_rollen()[sanitize_key($_GET['rolle'])]) ? sanitize_key($_GET['rolle']) : 'uebungsleiter';
    if ($id && (!$p || !tsvp_kann_person_bearbeiten($u, $p))) {
        tsvp_empty('Nicht gefunden', 'Diese Person gibt es nicht oder du darfst sie nicht bearbeiten.');
        return;
    }
    $selbst = $p && (int) $p->id === (int) $u->id;
    // Vorbelegung aus einer alten Abrechnung („Als Übungsleiter anlegen“)
    $vl = (!$id && tsvp_is_vorstand($u) && !empty($_GET['aus_alt']) && function_exists('tsvp_alt_person_vorlage'))
        ? tsvp_alt_person_vorlage(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $_GET['aus_alt'])) : null;
    $w  = $p ?: ($vl ?: null);   // Werte für die Felder
    if ($vl && !empty($vl->abteilung_id)) {
        $vor_abteilung = (int) $vl->abteilung_id;
    }
    ?>
    <div class="tsvp-pagehead"><div><h2><?php echo $p ? esc_html($p->name) : 'Person anlegen'; ?></h2>
        <p class="tsvp-muted"><?php echo $p ? 'Daten und Zugang bearbeiten.' : 'Die Person bekommt per E-Mail einen Link, um ihr Passwort festzulegen.'; ?>
            <?php if ($p) : ?><br>Letzter Login: <strong><?php echo !empty($p->last_login) ? esc_html(tsvp_datum_utc($p->last_login, 'd.m.Y \u\m H:i') . ' Uhr') : 'noch nie angemeldet'; ?></strong><?php endif; ?></p></div>
        <?php if ($p && !$selbst && empty($p->geloescht) && tsvp_ist_echter_vorstand($u) && !tsvp_in_ansicht($u) && empty($u->ansicht_person)) : ?>
            <div class="tsvp-pagehead__actions">
                <form method="post"><?php tsvp_form_fields('ansicht'); ?><input type="hidden" name="person_id" value="<?php echo (int) $p->id; ?>">
                    <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" title="Im Portal als diese Person arbeiten – alles wird protokolliert">Als <?php echo esc_html(strtok($p->name, ' ')); ?> anmelden</button></form>
            </div>
        <?php endif; ?></div>
    <?php if ($vl) : ?><div class="tsvp-notice tsvp-notice--ok">Angaben aus der alten Abrechnung übernommen – bitte prüfen, Lizenz ergänzen und anlegen.</div><?php endif; ?>
    <?php $fehlt_bereiche = $p && !tsvp_ist_registrierung_offen($p) ? tsvp_person_fehlt_box($p) : '';
    echo '<div class="tsvp-personseite" data-fehlt="' . esc_attr((string) $fehlt_bereiche) . '">'; ?>
    <?php tsvp_registrierung_box($p);
    if ($p && !tsvp_ist_registrierung_offen($p)) {
        tsvp_view_foto($u, $p);
    } ?>
    <form method="post" class="tsvp-card tsvp-form tsvp-form--person">
        <?php tsvp_form_fields('benutzer_speichern'); ?>
        <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
        <?php if ($von) : ?><input type="hidden" name="von" value="abteilungen"><?php endif; ?>
        <div class="tsvp-person-zugang">
        <div class="tsvp-lizenzen__titel"><strong>Zugang &amp; Rolle</strong></div>
        <div class="tsvp-zeilen">
            <label><span>Name</span><input type="text" name="name" maxlength="120" required value="<?php echo esc_attr($w->name ?? ''); ?>"></label>
            <label><span>E-Mail <small>= Anmeldename</small></span><input type="email" name="email" required value="<?php echo esc_attr($w->email ?? ''); ?>"></label>
            <input type="hidden" name="telefon_feld" value="1">
            <label><span>Telefon / Handy <small>freiwillig, für Vorstand und AL im Organigramm</small></span><input type="tel" name="telefon" maxlength="40" autocomplete="off" value="<?php echo esc_attr($w->telefon ?? ''); ?>"></label>
            <?php if (tsvp_is_vorstand($u)) : ?>
                <label><span>Rolle</span><select name="rolle" data-rolle<?php disabled($selbst); ?>>
                    <?php foreach (tsvp_rollen() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($p->rolle ?? $vor_rolle, $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
                </select></label>
                <?php if ($selbst) : ?><input type="hidden" name="rolle" value="<?php echo esc_attr($p->rolle); ?>"><?php endif; ?>
                <label data-nur-vorstand<?php echo ($p->rolle ?? $vor_rolle) === 'vorstand' ? '' : ' hidden'; ?>><span>Funktion im Vorstand</span><select name="funktion">
                    <option value="">– bitte wählen –</option>
                    <?php foreach (tsvp_vorstand_funktionen() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($p->funktion ?? '', $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
                </select></label>
                <label><span>Abteilung</span><select name="abteilung_id"><?php echo tsvp_abteilung_options($p->abteilung_id ?? $vor_abteilung, ($p->rolle ?? $vor_rolle) === 'vorstand' ? 'Vorstand' : '– keine –'); ?></select></label>
                <?php $weitere_abt = array_map('intval', (array) json_decode((string) ($p->abteilungen_weitere ?? ''), true)); ?>
                <input type="hidden" name="abteilungen_feld" value="1">
                <div class="tsvp-person-weitere">
                    <span><span data-weitere-titel><?php echo ($p->rolle ?? $vor_rolle) === 'vorstand' ? 'Übungsleiter in' : 'Übungsleiter auch in'; ?></span> <small>rechnet dort als Übungsleiter ab</small></span>
                    <div class="tsvp-person-weitere__liste">
                        <?php foreach (tsvp_abteilungen() as $aid => $aname) : ?>
                            <label class="tsvp-check"><input type="checkbox" name="abteilungen_weitere[]" value="<?php echo (int) $aid; ?>"<?php checked(in_array((int) $aid, $weitere_abt, true)); ?>> <?php echo esc_html($aname); ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else : ?>
                <div class="tsvp-field"><span>Rolle</span><strong>Übungsleitung</strong></div>
                <div class="tsvp-field"><span>Abteilung</span><strong><?php echo esc_html(tsvp_abteilung_name($u->abteilung_id)); ?></strong><input type="hidden" data-abt-fest value="<?php echo (int) $u->abteilung_id; ?>"></div>
            <?php endif; ?>
        </div>
        <input type="hidden" name="minijob_feld" value="1">
        <label class="tsvp-check tsvp-person-minijob"><input type="checkbox" name="minijob" value="1"<?php checked((int) ($p->minijob ?? 0), 1); ?> data-minijob-haken> Minijobber <small class="tsvp-muted">– rechnet monatlich ab (eine Abrechnung je Monat)</small></label>
        <div class="tsvp-zeilen" data-minijob-satz<?php echo empty($p->minijob) ? ' hidden' : ''; ?>>
            <label><span>Stundensatz Minijob</span><span class="tsvp-eurofeld"><input type="text" name="minijob_satz" inputmode="decimal" placeholder="z. B. 13,90" value="<?php echo (float) ($p->minijob_satz ?? 0) > 0 ? esc_attr(number_format((float) $p->minijob_satz, 2, ',', '')) : ''; ?>"><small>€ / Std.</small></span></label>
            <?php list($ml26, $gz26) = tsvp_minijob_werte(2026); list($ml27, $gz27) = tsvp_minijob_werte(2027); ?>
            <p class="tsvp-muted tsvp-small tsvp-person-minijob">Mindestlohn 2026: <?php echo esc_html(tsvp_money($ml26)); ?>, ab 2027: <?php echo esc_html(tsvp_money($ml27)); ?> · Minijob-Grenze <?php echo (int) $gz26; ?> € bzw. <?php echo (int) $gz27; ?> € im Monat</p>
        </div>
        </div>
        <?php tsvp_person_angaben_felder($p ?: $vl); ?>
        <?php if (!empty($vl->iban)) : ?>
            <input type="hidden" name="iban_feld" value="1">
            <div class="tsvp-zeilen tsvp-person-iban">
                <label><span>IBAN <small>aus der alten Abrechnung</small></span><input type="text" name="iban" maxlength="42" autocomplete="off" value="<?php echo esc_attr(tsvp_iban_format($vl->iban)); ?>"></label>
            </div>
        <?php endif; ?>
        <div class="tsvp-person-fz">
            <div class="tsvp-lizenzen__titel"><strong>Erweitertes Führungszeugnis</strong></div>
        <?php $fz = (int) ($p->fz_gesehen ?? 0); ?>
        <div class="tsvp-grid tsvp-zeilen" data-fz>
            <label><span>Gesehen</span>
                <select name="fz_gesehen" data-fz-wahl>
                    <option value="0"<?php selected($fz, 0); ?>>Nein</option>
                    <option value="1"<?php selected($fz, 1); ?>>Ja</option>
                </select>
            </label>
            <label data-fz-feld<?php echo $fz ? '' : ' hidden'; ?>><span>Eingesehen am</span><input type="date" name="fz_am" max="<?php echo esc_attr(current_time('Y-m-d')); ?>" value="<?php echo esc_attr($p->fz_am ?? ''); ?>" data-fz-am<?php echo $fz ? ' required' : ''; ?>></label>
            <div class="tsvp-fzbis" data-fz-feld<?php echo $fz ? '' : ' hidden'; ?>><span>Führungszeugnis gültig bis</span><strong data-fz-bis><?php echo !empty($p->fz_bis) ? esc_html(tsvp_datum($p->fz_bis)) : '–'; ?></strong><small>eingesehen am + 3 Jahre</small></div>
        </div>
            <?php if ($p) { tsvp_fz_status_knopf($p); } ?>
        </div>
        <?php $weitere = (array) json_decode((string) ($p->lizenzen_weitere ?? ''), true);
        $abt_opt = function ($sel) {
            $o = '<option value="0">alle Abteilungen</option>';
            foreach (tsvp_abteilungen() as $aid => $an) {
                $o .= '<option value="' . (int) $aid . '"' . selected((int) $sel, (int) $aid, false) . '>' . esc_html($an) . '</option>';
            }
            return $o;
        };
        $mehr_abt = $p && function_exists('tsvp_person_abteilungen') && count(tsvp_person_abteilungen($p)) > 1; ?>
        <div class="tsvp-lizenzen<?php echo $mehr_abt ? ' is-mehrabt' : ''; ?>" data-weitere-lizenzen data-person-id="<?php echo (int) ($p->id ?? 0); ?>"<?php echo tsvp_is_vorstand($u) ? ' data-nicht-vorstand' : ''; ?><?php echo tsvp_is_vorstand($u) && ($p->rolle ?? $vor_rolle) === 'vorstand' && !json_decode((string) ($p->abteilungen_weitere ?? ''), true) ? ' hidden' : ''; ?>>
            <div class="tsvp-lizenzen__titel"><strong>Lizenzen / Qualifikationen</strong>
                <small class="tsvp-muted">Die erste Zeile bestimmt den normalen Stundensatz. Hat jemand weitere Lizenzen, wird bei der Abrechnung pro Trainingstag gewählt.</small>
                <small class="tsvp-muted tsvp-lizenzen__abthinweis">Rechnet die Person in mehreren Abteilungen ab: bei „Für Abteilung“ festlegen, wo die Lizenz gilt. In der Abrechnung werden dann nur die Lizenzen der gewählten Abteilung angeboten.</small></div>
            <div class="tsvp-lizenzen__kopf" aria-hidden="true"><span>Lizenz / Qualifikation</span><span>Satz / Std.</span><span>Gültig bis</span><span class="tsvp-lizenzen__abtkopf">Für Abteilung</span><span></span></div>
            <div class="tsvp-lizenzen__zeile is-haupt" data-lizenz-wahl data-person-id="<?php echo (int) ($p->id ?? 0); ?>">
                <select name="lizenz" data-lizenz aria-label="Haupt-Lizenz"><?php echo tsvp_lizenz_options($p->lizenz ?? ''); ?></select>
                <input type="number" name="stundensatz" step="0.01" min="0" inputmode="decimal" value="<?php echo esc_attr($p ? number_format((float) $p->stundensatz, 2, '.', '') : (!empty($vl->stundensatz) ? number_format((float) $vl->stundensatz, 2, '.', '') : '')); ?>" placeholder="0,00" data-lizenz-satz aria-label="Stundensatz in Euro" class="tsvp-lizenzen__satz">
                <input type="date" name="lizenz_bis" value="<?php echo esc_attr($p->lizenz_bis ?? ''); ?>" aria-label="gültig bis">
                <span class="tsvp-lizenzen__haupt" title="Haupt-Lizenz">Haupt</span>
                <select name="lizenz_abt" class="tsvp-lizenzen__abt" aria-label="Für Abteilung"><?php echo $abt_opt($p->lizenz_abt ?? 0); ?></select>
            </div>
            <div data-weitere-zeilen>
                <?php foreach (array_merge($weitere, [['lizenz' => '', 'bis' => '']]) as $w) : $leer = ($w['lizenz'] ?? '') === ''; ?>
                    <div class="tsvp-lizenzen__zeile" data-weitere-zeile<?php echo $leer ? ' data-vorlage hidden' : ''; ?>>
                        <select name="lw_lizenz[]" data-lizenz-filter data-weitere-wahl aria-label="Weitere Lizenz"<?php echo $leer ? ' disabled' : ''; ?>><?php echo tsvp_lizenz_options($w['lizenz'] ?? '', '– bitte wählen –'); ?></select>
                        <input type="text" class="tsvp-lizenzen__satz" value="<?php echo $leer ? '' : esc_attr(number_format(tsvp_lizenz_satz($w['lizenz']), 2, ',', '')); ?>" readonly tabindex="-1" aria-label="Stundensatz" data-weitere-satz>
                        <input type="date" name="lw_bis[]" value="<?php echo esc_attr($w['bis'] ?? ''); ?>" aria-label="gültig bis"<?php echo $leer ? ' disabled' : ''; ?>>
                        <button type="button" class="tsvp-iconbtn" data-weitere-weg aria-label="Lizenz entfernen"><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg></button>
                        <select name="lw_abt[]" class="tsvp-lizenzen__abt" aria-label="Für Abteilung"<?php echo $leer ? ' disabled' : ''; ?>><?php echo $abt_opt($w['abt'] ?? 0); ?></select>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-weitere-neu>+ weitere Lizenz</button>
            <input type="hidden" name="rechnet_ab_feld" value="1">
            <label class="tsvp-check tsvp-rechnet-ab"><input type="checkbox" name="rechnet_ab" value="1"<?php checked((int) ($p->rechnet_ab ?? 1), 1); ?>> Rechnet Stunden ab <small class="tsvp-muted">– ohne Haken erscheint die Person nicht bei „Wer fehlt noch?“ und bekommt keine Erinnerung</small></label>
            <?php tsvp_view_lizenz_nachweise($u, $p, false, true); ?>
        </div>
        <?php if (function_exists('tsvp_view_person_gruppen')) {
            tsvp_view_person_gruppen($p);
        } ?>
        <?php if ($p && tsvp_ist_registrierung_offen($p)) : ?>
            <p class="tsvp-muted tsvp-small">Passwort hat die Person bei der Registrierung selbst festgelegt – eine Einladung ist nicht nötig.</p>
        <?php elseif ($p) : ?>
            <label class="tsvp-check"><input type="checkbox" name="aktiv" value="1"<?php checked((int) $p->aktiv, 1); ?><?php disabled($selbst); ?>> Zugang aktiv</label>
            <?php if (tsvp_is_vorstand($u)) : ?>
                <label class="tsvp-check"><input type="checkbox" name="funktionskonto" value="1"<?php checked((int) ($p->funktionskonto ?? 0), 1); ?> data-funktionskonto> Funktionskonto – keine echte Person (z. B. Vereins-Zugang). Zählt nicht bei Protokollen und ToDos, persönliche Angaben sind nicht nötig.</label>
            <?php endif; ?>
            <?php if ($selbst) : ?><input type="hidden" name="aktiv" value="1"><?php endif; ?>
            <?php if ($p->pass_hash === '' && !$selbst) : ?>
                <label class="tsvp-check"><input type="checkbox" name="einladen" value="1"> Einladung (erneut) per E-Mail senden</label>
            <?php endif; ?>
        <?php else : ?>
            <label class="tsvp-check"><input type="checkbox" name="einladen" value="1" checked> Einladung jetzt per E-Mail senden</label>
        <?php endif; ?>
        <?php if ($p && tsvp_ist_registrierung_offen($p)) : ?>
            <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary" name="freischalten" value="1">Speichern &amp; freischalten</button><button class="tsvp-btn">Nur speichern</button></div>
        <?php else : ?>
            <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary"><?php echo $p ? 'Speichern' : 'Anlegen'; ?></button></div>
        <?php endif; ?>
    </form>
    <?php
    if ($p && tsvp_ist_registrierung_offen($p)) {
        tsvp_registrierung_ablehnen_form($p);
        echo '</div>';
        return;
    }
    echo $GLOBALS['tsvp_lnw_forms'] ?? ''; // Upload-Formulare der Lizenz-Kopien (Felder stehen oben im Formular)
    tsvp_view_person_vertrag($u, $p);
    if ($p && tsvp_is_vorstand($u) && function_exists('tsvp_alt_person_box_liste')) {
        tsvp_alt_person_box_liste($u, $p);
    }
    if (tsvp_is_vorstand($u) && function_exists('tsvp_ansicht_protokoll_box')) {
        tsvp_ansicht_protokoll_box($p);
    }
    if (function_exists('tsvp_person_loeschen_box')) {
        tsvp_person_loeschen_box($u, $p);
    }
    echo '</div>';
}

function tsvp_view_abteilungen()
{
    global $wpdb;
    $counts = [];
    foreach ($wpdb->get_results('SELECT abteilung_id, COUNT(*) n FROM ' . tsvp_t('benutzer') . ' WHERE geloescht = 0 GROUP BY abteilung_id') as $r) {
        $counts[(int) $r->abteilung_id] = (int) $r->n;
    }
    $edit = isset($_GET['abteilung']) ? absint($_GET['abteilung']) : 0;
    ?>
    <div class="tsvp-card">
        <form method="post" class="tsvp-form tsvp-form--row">
            <?php tsvp_form_fields('abteilung_speichern'); ?>
            <label>Neue Abteilung<input type="text" name="name" maxlength="120" required placeholder="z. B. Turnen"></label>
            <button class="tsvp-btn tsvp-btn--primary">Hinzufügen</button>
        </form>
    </div>
    <?php if (!tsvp_abteilungen()) {
        tsvp_empty('Noch keine Abteilungen');
        return;
    } ?>
    <ul class="tsvp-list">
        <?php foreach (tsvp_abteilungen() as $id => $name) : ?>
            <li class="tsvp-list__row">
                <?php if ($edit === $id) : ?>
                    <form method="post" class="tsvp-form tsvp-form--row">
                        <?php tsvp_form_fields('abteilung_speichern'); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
                        <input type="text" name="name" value="<?php echo esc_attr($name); ?>" required aria-label="Name der Abteilung">
                        <button class="tsvp-btn tsvp-btn--primary tsvp-btn--sm">Speichern</button>
                        <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'abteilungen']); ?>">Abbrechen</a>
                    </form>
                <?php else : ?>
                    <span class="tsvp-list__main"><strong><?php echo esc_html($name); ?></strong><small><?php echo (int) ($counts[$id] ?? 0); ?> Personen</small></span>
                    <span class="tsvp-rowactions">
                        <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'abteilungen', 'abteilung' => $id]); ?>">Umbenennen</a>
                        <?php if (empty($counts[$id])) : ?>
                            <form method="post" class="tsvp-form--inline">
                                <?php tsvp_form_fields('abteilung_loeschen'); ?>
                                <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
                                <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" data-confirm="Abteilung „<?php echo esc_attr($name); ?>“ löschen?">Löschen</button>
                            </form>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

/* ------------------------------------------------------------------ */
/* Abteilungen (Übersicht für den Vorstand)                            */
/* ------------------------------------------------------------------ */

/** Passendes Sport-Symbol anhand des Abteilungsnamens. */
function tsvp_abteilung_icon($name)
{
    $n = mb_strtolower((string) $name);
    $icons = [
        'tischtennis'  => '<circle cx="9.5" cy="10.5" r="6.5" fill="currentColor" fill-opacity=".25"/><path d="m14.2 15.2 4.3 4.3" stroke-width="3.4"/><circle cx="19" cy="4.5" r="1.8" fill="currentColor"/>',
        'badminton'    => '<path d="M8.5 17h7a3.5 3.5 0 0 1-7 0z"/><path d="M8.5 17 6 3.5M15.5 17 18 3.5M11 17l-.8-13.5M13 17l.8-13.5M6 3.5h12M7.2 10h9.6"/>',
        'bogen'        => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5.5"/><circle cx="12" cy="12" r="2"/><path d="M12 12 21 3M18 3h3v3"/>',
        'volley'       => '<circle cx="12" cy="12" r="9"/><path d="M12 3c-1.5 4-1 8 1.5 11M21 12c-4-1.5-8-.5-10.5 2.5M5 18.5c2.5-3.5 6.5-5 10-4.5M3.5 9.5c3 .5 6 2.5 7.5 5"/>',
        'basketball'   => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3v18M5.6 5.6c3 3 3 9.8 0 12.8M18.4 5.6c-3 3-3 9.8 0 12.8"/>',
        'handball'     => '<circle cx="12" cy="12" r="9"/><path d="M12 3v18M3.5 9h17M3.5 15h17"/>',
        'tennis'       => '<circle cx="12" cy="12" r="9"/><path d="M5.5 5.8c3.5 3.2 3.5 9.2 0 12.4M18.5 5.8c-3.5 3.2-3.5 9.2 0 12.4"/>',
        'fußball'      => '<circle cx="12" cy="12" r="9"/><path d="m12 8 3.3 2.4-1.3 3.9h-4l-1.3-3.9z"/><path d="M12 8V4.2M15.3 10.4l3.6-1.2M14 14.3l2.2 3.1M10 14.3l-2.2 3.1M8.7 10.4 5.1 9.2"/>',
        'fussball'     => '<circle cx="12" cy="12" r="9"/><path d="m12 8 3.3 2.4-1.3 3.9h-4l-1.3-3.9z"/><path d="M12 8V4.2M15.3 10.4l3.6-1.2M14 14.3l2.2 3.1M10 14.3l-2.2 3.1M8.7 10.4 5.1 9.2"/>',
        'leichtathlet' => '<circle cx="14.5" cy="4.5" r="2"/><path d="m8 21 3-6 3 2.5V21M6 12l3.5-4 4 1 2.5 3.5 3 .5M9.5 8 12 14.5"/>',
        'lauf'         => '<circle cx="14.5" cy="4.5" r="2"/><path d="m8 21 3-6 3 2.5V21M6 12l3.5-4 4 1 2.5 3.5 3 .5M9.5 8 12 14.5"/>',
        'reha'         => '<path d="M12 20s-7.5-4.6-7.5-10A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.5 10c0 5.4-7.5 10-7.5 10z"/><path d="M5 12h3.5l1.5-2.5 2.5 5 1.5-2.5H19"/>',
        'gesundheit'   => '<path d="M12 20s-7.5-4.6-7.5-10A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.5 10c0 5.4-7.5 10-7.5 10z"/><path d="M5 12h3.5l1.5-2.5 2.5 5 1.5-2.5H19"/>',
        'schwimm'      => '<circle cx="16" cy="6.5" r="2"/><path d="M4 11.5l4.5-3 3.5 2.5 3 2M2 17c1.7 0 1.7-1.2 3.3-1.2s1.7 1.2 3.4 1.2 1.6-1.2 3.3-1.2 1.7 1.2 3.3 1.2 1.7-1.2 3.4-1.2S20.4 17 22 17M2 21c1.7 0 1.7-1.2 3.3-1.2s1.7 1.2 3.4 1.2 1.6-1.2 3.3-1.2 1.7 1.2 3.3 1.2 1.7-1.2 3.4-1.2S20.4 21 22 21"/>',
        'turn'         => '<path d="M7 2v8M17 2v8"/><circle cx="7" cy="13.5" r="3.5"/><circle cx="17" cy="13.5" r="3.5"/><path d="M3 22h18"/>',
        'gymnast'      => '<path d="M7 2v8M17 2v8"/><circle cx="7" cy="13.5" r="3.5"/><circle cx="17" cy="13.5" r="3.5"/><path d="M3 22h18"/>',
        'fitness'      => '<path d="M6.5 6.5v11M17.5 6.5v11M3.5 9v6M20.5 9v6M6.5 12h11"/>',
        'yoga'         => '<circle cx="12" cy="5" r="2"/><path d="M12 8v6M5 11l7 2 7-2M6 20l6-6 6 6M4 20h16"/>',
        'tanz'         => '<path d="M9 18V5l11-2v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/>',
        'rad'          => '<circle cx="5.5" cy="16.5" r="3.5"/><circle cx="18.5" cy="16.5" r="3.5"/><path d="m5.5 16.5 4-7h6l3 7M9.5 9.5 12 16.5h-6.5M14 6h2.5l-1 3.5"/>',
        'wander'       => '<path d="m2 20 7-12 4 6 3-4 6 10z"/><path d="m7.5 10.5 1.5 1 1.5-1"/>',
        'judo'         => '<path d="M4 9h16M8 9l-3 12M16 9l3 12M9.5 9v4.5l2.5 2 2.5-2V9"/><path d="M8 4c1 1.5 2.5 2 4 2s3-.5 4-2"/>',
        'karate'       => '<path d="M4 9h16M8 9l-3 12M16 9l3 12M9.5 9v4.5l2.5 2 2.5-2V9"/><path d="M8 4c1 1.5 2.5 2 4 2s3-.5 4-2"/>',
        'kinder'       => '<path d="m12 3 2.6 5.5 6 .8-4.4 4.1 1.1 5.9L12 16.4l-5.3 2.9 1.1-5.9-4.4-4.1 6-.8z"/>',
    ];
    $pfad = '<path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 6H4.5a2.5 2.5 0 0 0 2.5 4M17 6h2.5a2.5 2.5 0 0 1-2.5 4"/>';
    foreach ($icons as $wort => $svg) {
        if (strpos($n, $wort) !== false) {
            $pfad = $svg;
            break;
        }
    }
    return '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $pfad . '</svg>';
}

function tsvp_view_abteilungen_uebersicht($u)
{
    global $wpdb;
    if (!tsvp_is_vorstand($u)) {
        tsvp_empty('Kein Zugriff');
        return;
    }
    $abteilungen = tsvp_abteilungen();
    $personen    = $wpdb->get_results(
        'SELECT * FROM ' . tsvp_t('benutzer') . " WHERE geloescht = 0 AND rolle IN ('abteilungsleiter','al_ul','uebungsleiter') ORDER BY aktiv DESC, name"
    );
    $nach = [];
    foreach ($personen as $p) {
        $a = isset($abteilungen[(int) $p->abteilung_id]) ? (int) $p->abteilung_id : 0;
        $nach[$a][] = $p;
    }

    // Eine Abteilung geöffnet?
    if (isset($_GET['abt'])) {
        $abt = $_GET['abt'] === 'ohne' ? 0 : absint($_GET['abt']);
        if ($abt === 0 || isset($abteilungen[$abt])) {
            tsvp_view_abteilung_seite($u, $abt, $abt ? $abteilungen[$abt] : 'Ohne Abteilung', $nach[$abt] ?? []);
            return;
        }
    }
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Abteilungen</h2><p class="tsvp-muted">Tippe auf eine Abteilung, um ihre Übungsleitungen zu sehen.</p></div>
    </div>
    <div class="tsvp-abtraster">
        <?php foreach ($abteilungen as $id => $name) :
            tsvp_abteilung_kachel($id, $name, $nach[$id] ?? []);
        endforeach;
        if (!empty($nach[0])) {
            tsvp_abteilung_kachel(0, 'Ohne Abteilung', $nach[0]);
        } ?>
        <details class="tsvp-abtkachel tsvp-abtkachel--neu">
            <summary><span class="tsvp-abtkachel__plus">+</span><strong>Abteilung anlegen</strong></summary>
            <form method="post" class="tsvp-form">
                <?php tsvp_form_fields('abteilung_speichern'); ?>
                <input type="hidden" name="von" value="abteilungen">
                <label>Name der Abteilung<input type="text" name="name" maxlength="120" required placeholder="z. B. Turnen"></label>
                <button class="tsvp-btn tsvp-btn--primary tsvp-btn--block">Anlegen</button>
            </form>
        </details>
    </div>
    <?php
}

/** Personen einer Abteilung mit Status; Leitung zuerst. Liefert [$leitung[], $zeilen[[p, st]], $offen]. */
function tsvp_abteilung_leute($leute)
{
    usort($leute, function ($a, $b) {
        $r = ['abteilungsleiter' => 0, 'al_ul' => 1, 'uebungsleiter' => 2];
        return ((int) $b->aktiv - (int) $a->aktiv) ?: (($r[$a->rolle] ?? 9) - ($r[$b->rolle] ?? 9)) ?: strcasecmp($a->name, $b->name);
    });
    $leitung = [];
    $zeilen  = [];
    $offen   = 0;
    foreach ($leute as $p) {
        if (in_array($p->rolle, ['abteilungsleiter', 'al_ul'], true) && (int) $p->aktiv) {
            $leitung[] = $p;
        }
        $st = tsvp_person_status($p);
        if ((int) $p->aktiv || tsvp_ist_registrierung_offen($p)) {
            foreach (['vertrag', 'fz', 'lizenz', 'zugang'] as $k) {
                if (in_array($st[$k][0], ['rot', 'gelb'], true)) {
                    $offen++;
                    break;
                }
            }
        }
        $zeilen[] = [$p, $st];
    }
    return [$leitung, $zeilen, $offen];
}

function tsvp_abteilung_kachel($id, $name, $leute)
{
    list($leitung, $zeilen, $offen) = tsvp_abteilung_leute($leute);
    $n_ul = count(array_filter($leute, function ($p) { return (int) $p->aktiv && in_array($p->rolle, ['uebungsleiter', 'al_ul'], true); }));
    $link = tsvp_link(['bereich' => 'abteilungen', 'abt' => $id ?: 'ohne']);
    ?>
    <a class="tsvp-abtkachel<?php echo $id ? '' : ' tsvp-abtkachel--ohne'; ?>" href="<?php echo $link; ?>">
        <span class="tsvp-abtkachel__kopf">
            <span class="tsvp-abtzeile__icon"><?php echo tsvp_abteilung_icon($id ? $name : ''); ?></span>
            <strong><?php echo esc_html($name); ?></strong>
        </span>
        <span class="tsvp-abtkachel__leitung"><?php
            if ($leitung) {
                echo 'Leitung: ' . esc_html(implode(', ', array_map(function ($p) { return $p->name; }, $leitung)));
            } elseif ($id) {
                echo '<span class="tsvp-abtzeile__warn">Keine Leitung festgelegt</span>';
            } else {
                echo 'Personen ohne Abteilung';
            } ?></span>
        <span class="tsvp-abtkachel__fuss">
            <span><strong><?php echo (int) $n_ul; ?></strong> <?php echo $n_ul === 1 ? 'Übungsleitung' : 'Übungsleitungen'; ?></span>
            <?php if ($offen) : ?>
                <span class="tsvp-st tsvp-st--gelb" title="Personen mit fehlendem/ablaufendem Vertrag, Führungszeugnis, Lizenz oder offenem Zugang"><?php echo (int) $offen; ?> offen</span>
            <?php else : ?>
                <span class="tsvp-st tsvp-st--gruen">alles ok</span>
            <?php endif; ?>
        </span>
    </a>
    <?php
}

/** Seite einer Abteilung: Leitung, Aktionen und alle Übungsleitungen als Liste. */
function tsvp_view_abteilung_seite($u, $id, $name, $leute)
{
    list($leitung, $zeilen, $offen) = tsvp_abteilung_leute($leute);
    $neu = function ($rolle) use ($id) {
        return tsvp_link(['bereich' => 'verwaltung', 'person' => 'neu', 'abteilung' => $id, 'rolle' => $rolle, 'von' => 'abteilungen']);
    };
    $umbenennen = $id && isset($_GET['umbenennen']);
    tsvp_back('Abteilungen', ['bereich' => 'abteilungen']);
    ?>
    <div class="tsvp-pagehead tsvp-abtseite__kopf">
        <div class="tsvp-abtseite__titel">
            <span class="tsvp-abtzeile__icon"><?php echo tsvp_abteilung_icon($id ? $name : ''); ?></span>
            <div>
                <?php if ($umbenennen) : ?>
                    <form method="post" class="tsvp-form tsvp-form--row tsvp-abtseite__umbenennen">
                        <?php tsvp_form_fields('abteilung_speichern'); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
                        <input type="hidden" name="von" value="abteilungen">
                        <input type="text" name="name" value="<?php echo esc_attr($name); ?>" required maxlength="120" aria-label="Name der Abteilung">
                        <button class="tsvp-btn tsvp-btn--primary tsvp-btn--sm">Speichern</button>
                        <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'abteilungen', 'abt' => $id]); ?>">Abbrechen</a>
                    </form>
                <?php else : ?>
                    <h2><?php echo esc_html($name); ?></h2>
                <?php endif; ?>
                <p class="tsvp-muted"><?php
                    if ($leitung) {
                        echo 'Leitung: ' . implode(', ', array_map(function ($p) {
                            return '<strong>' . esc_html($p->name) . '</strong> · <a href="mailto:' . esc_attr($p->email) . '">' . esc_html($p->email) . '</a>';
                        }, $leitung));
                    } elseif ($id) {
                        echo '<span class="tsvp-abtzeile__warn">Keine Leitung festgelegt</span>';
                    } else {
                        echo 'Personen, die keiner Abteilung zugeordnet sind.';
                    } ?></p>
            </div>
        </div>
        <?php if ($id) : ?>
            <div class="tsvp-pagehead__actions tsvp-abtseite__aktionen">
                <a class="tsvp-btn tsvp-btn--primary" href="<?php echo $neu('uebungsleiter'); ?>">+ Übungsleitung</a>
                <?php if (!$leitung) : ?><a class="tsvp-btn" href="<?php echo $neu('abteilungsleiter'); ?>">+ Leitung festlegen</a><?php endif; ?>
                <?php if (!$umbenennen) : ?><a class="tsvp-btn tsvp-btn--ghost" href="<?php echo tsvp_link(['bereich' => 'abteilungen', 'abt' => $id, 'umbenennen' => 1]); ?>">Umbenennen</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$zeilen) : ?>
        <div class="tsvp-empty"><strong>Noch niemand eingetragen</strong><p>Lege die erste Übungsleitung dieser Abteilung an.</p>
            <?php if ($id) : ?><a class="tsvp-btn tsvp-btn--primary" href="<?php echo $neu('uebungsleiter'); ?>">+ Übungsleitung anlegen</a><?php endif; ?></div>
        <?php if ($id) : ?>
            <form method="post" class="tsvp-form--inline tsvp-abtseite__loeschen">
                <?php tsvp_form_fields('abteilung_loeschen'); ?>
                <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
                <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" data-confirm="Abteilung „<?php echo esc_attr($name); ?>“ löschen?">Abteilung löschen</button>
            </form>
        <?php endif; ?>
        <?php return;
    endif; ?>

    <?php if ($offen) : ?>
        <p class="tsvp-abtseite__hinweis"><span class="tsvp-st tsvp-st--gelb"><?php echo (int) $offen; ?> offen</span> Bei <?php echo (int) $offen; ?> <?php echo $offen === 1 ? 'Person fehlt' : 'Personen fehlt'; ?> etwas oder läuft bald ab – gelb und rot markiert.</p>
    <?php endif; ?>

    <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-ptabelle tsvp-abtseite__tabelle">
        <thead><tr><th>Person</th><th class="tsvp-ptabelle__loginkopf">Zuletzt online</th></tr></thead>
        <tbody>
        <?php foreach ($zeilen as $z) :
            list($r, $st) = $z;
            $link = tsvp_link(['bereich' => 'verwaltung', 'person' => $r->id, 'von' => 'abteilungen']); ?>
            <tr class="is-klickbar <?php echo tsvp_ist_registrierung_offen($r) ? 'is-registrierung' : ((int) $r->aktiv ? '' : 'is-inaktiv'); ?>" data-href="<?php echo $link; ?>">
                <?php $fehlt = tsvp_person_offen_liste($st); ?>
                <td class="tsvp-ptabelle__person"><div>
                    <?php echo tsvp_avatar($r); ?>
                    <span><span class="tsvp-ptabelle__name"><a href="<?php echo $link; ?>"><strong><?php echo esc_html($r->name); ?></strong></a>
                        <?php if ($fehlt) : ?><span class="tsvp-fehlt-mark tsvp-fehlt-mark--<?php echo esc_attr(tsvp_person_offen_farbe($st)); ?>" title="<?php echo esc_attr('Fehlt: ' . implode(', ', $fehlt)); ?>" aria-label="<?php echo esc_attr('Hier fehlt etwas: ' . implode(', ', $fehlt)); ?>">!</span><?php endif; ?></span>
                        <small><?php echo esc_html(tsvp_rolle_label($r)); ?></small></span>
                </div></td>
                <td class="tsvp-ptabelle__zuletzt"><small class="tsvp-muted tsvp-ptabelle__login"><?php echo !empty($r->last_login) ? 'zuletzt ' . esc_html(tsvp_datum_utc($r->last_login, 'd.m.y H:i')) : (!empty($r->eingeladen_am) ? 'Einladung am ' . esc_html(tsvp_datum_utc($r->eingeladen_am, 'd.m.y')) : 'noch nie angemeldet'); ?></small></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

/** Eine Abteilung als aufklappbare Zeile: oben die Übersicht, aufgeklappt eine saubere Tabelle. */
function tsvp_abteilung_zeile($id, $name, $leute)
{
    $al  = $leute['abteilungsleiter'] ?? [];
    $uel = $leute['uebungsleiter'] ?? [];
    // Personen der Abteilung einmal (AL & ÜL nicht doppelt), Leitung zuerst
    $alle = [];
    foreach (array_merge($al, $uel) as $p) {
        $alle[$p->id] = $p;
    }
    $offen = 0;
    $zeilen = [];
    foreach ($alle as $p) {
        $st = tsvp_person_status($p);
        if ((int) $p->aktiv) {
            foreach (['vertrag', 'fz', 'lizenz'] as $k) {
                if (in_array($st[$k][0], ['rot', 'gelb'], true)) {
                    $offen++;
                    break;
                }
            }
        }
        $zeilen[] = [$p, $st];
    }
    $neu = function ($rolle) use ($id) {
        return tsvp_link(['bereich' => 'verwaltung', 'person' => 'neu', 'abteilung' => $id, 'rolle' => $rolle, 'von' => 'abteilungen']);
    };
    $leitung = $al ? implode(', ', array_map(function ($p) { return $p->name; }, $al)) : '';
    ?>
    <details class="tsvp-abtzeile<?php echo $id ? '' : ' tsvp-abtzeile--ohne'; ?>">
        <summary class="tsvp-abtzeile__kopf">
            <span class="tsvp-abtzeile__icon"><?php echo tsvp_abteilung_icon($id ? $name : ''); ?></span>
            <span class="tsvp-abtzeile__titel"><strong><?php echo esc_html($name); ?></strong>
                <small><?php echo $leitung !== '' ? 'Leitung: ' . esc_html($leitung) : ($id ? '<span class="tsvp-abtzeile__warn">Keine Leitung festgelegt</span>' : 'Personen ohne Abteilung'); ?></small></span>
            <span class="tsvp-abtzeile__zahlen">
                <span class="tsvp-abtzeile__zahl"><strong><?php echo count($uel); ?></strong> Übungsleiter</span>
                <?php if ($offen) : ?><span class="tsvp-st tsvp-st--gelb" title="Personen mit fehlendem/ablaufendem Vertrag, Führungszeugnis oder Lizenz"><?php echo (int) $offen; ?> mit offenen Punkten</span><?php endif; ?>
            </span>
            <span class="tsvp-abtzeile__pfeil" aria-hidden="true"></span>
        </summary>
        <div class="tsvp-abtzeile__inhalt">
            <?php if ($zeilen) : ?>
                <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-abttabelle">
                    <thead><tr><th>Name</th><th>Rolle</th><th class="num">Satz</th><th>Vertrag</th><th>Führungszeugnis</th><th>Zugang</th></tr></thead>
                    <tbody>
                    <?php foreach ($zeilen as $z) : list($p, $st) = $z; $link = tsvp_link(['bereich' => 'verwaltung', 'person' => $p->id, 'von' => 'abteilungen']); ?>
                        <tr class="is-klickbar<?php echo (int) $p->aktiv ? '' : ' is-inaktiv'; ?>" data-href="<?php echo $link; ?>">
                            <td><a href="<?php echo $link; ?>"><strong><?php echo esc_html($p->name); ?></strong></a></td>
                            <td data-label="Rolle" class="tsvp-abttabelle__rolle"><?php echo $p->rolle === 'uebungsleiter' ? 'Übungsleitung' : ($p->rolle === 'al_ul' ? 'Leitung &amp; Übungsleitung' : 'Leitung'); ?></td>
                            <td class="num tsvp-abttabelle__satz" data-label="Satz"><?php echo tsvp_person_satz($p) > 0 ? esc_html(tsvp_money(tsvp_person_satz($p))) . (!empty($p->minijob) ? '<small class="tsvp-muted tsvp-satz-minijob">Minijob</small>' : '') : '–'; ?></td>
                            <td data-label="Vertrag" class="tsvp-abttabelle__st"><span data-kurz="Vertrag" class="tsvp-st tsvp-st--<?php echo esc_attr($st['vertrag'][0]); ?>" title="<?php echo esc_attr($st['vertrag'][2] ?? ''); ?>"><?php echo esc_html($st['vertrag'][1]); ?></span></td>
                            <td data-label="Führungszeugnis" class="tsvp-abttabelle__st"><span data-kurz="FZ" class="tsvp-st tsvp-st--<?php echo esc_attr($st['fz'][0]); ?>" title="<?php echo esc_attr($st['fz'][2] ?? ''); ?>"><?php echo esc_html($st['fz'][1]); ?></span></td>
                            <td data-label="Zugang" class="tsvp-abttabelle__st"><span data-kurz="Zugang" class="tsvp-st tsvp-st--<?php echo esc_attr($st['zugang'][0]); ?>"><?php echo esc_html($st['zugang'][1]); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php else : ?>
                <p class="tsvp-muted tsvp-abtzeile__leer">Noch niemand eingetragen.</p>
            <?php endif; ?>
            <?php if ($id) : ?>
                <div class="tsvp-abtzeile__aktionen">
                    <a class="tsvp-btn tsvp-btn--sm tsvp-btn--primary" href="<?php echo $neu('uebungsleiter'); ?>">+ Übungsleiter anlegen</a>
                    <?php if (!$al) : ?><a class="tsvp-btn tsvp-btn--sm" href="<?php echo $neu('abteilungsleiter'); ?>">+ Leitung festlegen</a><?php endif; ?>
                    <a class="tsvp-btn tsvp-btn--sm tsvp-btn--ghost" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'abt' => $id]); ?>">In der Personenliste öffnen</a>
                </div>
            <?php endif; ?>
        </div>
    </details>
    <?php
}

function tsvp_abteilung_karte($id, $name, $leute)
{
    $al   = $leute['abteilungsleiter'] ?? [];
    $uel  = $leute['uebungsleiter'] ?? [];
    $link = function ($rolle) use ($id) {
        return tsvp_link(['bereich' => 'verwaltung', 'person' => 'neu', 'abteilung' => $id, 'rolle' => $rolle, 'von' => 'abteilungen']);
    };
    $anzahl = count($uel) === 1 ? '1 Übungsleiter' : count($uel) . ' Übungsleiter';
    ?>
    <section class="tsvp-abt<?php echo $id ? '' : ' tsvp-abt--ohne'; ?>">
        <header class="tsvp-abt__head">
            <span class="tsvp-abt__icon"><?php echo tsvp_abteilung_icon($id ? $name : ''); ?></span>
            <span class="tsvp-abt__titel"><h3><?php echo esc_html($name); ?></h3><small><?php echo esc_html($anzahl); ?></small></span>
        </header>

        <div class="tsvp-abt__block">
            <span class="tsvp-abt__label">Leitung</span>
            <?php if ($al) :
                foreach ($al as $p) {
                    tsvp_abteilung_person($p);
                }
            elseif ($id) : ?>
                <a class="tsvp-abt__fehlt" href="<?php echo $link('abteilungsleiter'); ?>"><span>+</span> Leitung festlegen</a>
            <?php else : ?>
                <p class="tsvp-abt__leer">–</p>
            <?php endif; ?>
        </div>

        <div class="tsvp-abt__block">
            <span class="tsvp-abt__label">Übungsleiter</span>
            <?php if ($uel) :
                $sichtbar = 4;   // lange Listen einklappen, damit die Seite übersichtlich bleibt
                foreach (array_slice($uel, 0, count($uel) > $sichtbar + 1 ? $sichtbar : count($uel)) as $p) {
                    tsvp_abteilung_person($p, true);
                }
                if (count($uel) > $sichtbar + 1) : $rest = array_slice($uel, $sichtbar); ?>
                    <details class="tsvp-abt__mehr">
                        <summary><span class="tsvp-abt__mehr-auf">+ <?php echo count($rest); ?> weitere anzeigen</span><span class="tsvp-abt__mehr-zu">Weniger anzeigen</span></summary>
                        <?php foreach ($rest as $p) {
                            tsvp_abteilung_person($p, true);
                        } ?>
                    </details>
                    <?php if ($id) : ?><a class="tsvp-abt__liste" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'abt' => $id]); ?>">Alle <?php echo count($uel); ?> in der Personenliste öffnen →</a><?php endif; ?>
                <?php endif;
            else : ?>
                <p class="tsvp-abt__leer">Noch keine Übungsleiter</p>
            <?php endif; ?>
        </div>

        <?php if ($id) : ?>
            <a class="tsvp-abt__add" href="<?php echo $link('uebungsleiter'); ?>"><span>+</span> Übungsleiter anlegen</a>
        <?php endif; ?>
    </section>
    <?php
}

function tsvp_abteilung_person($p, $mit_satz = false)
{
    $url = tsvp_link(['bereich' => 'verwaltung', 'person' => $p->id, 'von' => 'abteilungen']);
    ?>
    <a class="tsvp-abt__person<?php echo (int) $p->aktiv ? '' : ' is-inaktiv'; ?>" href="<?php echo $url; ?>">
        <?php echo tsvp_avatar($p); ?>
        <span class="tsvp-abt__name"><strong><?php echo esc_html($p->name); ?></strong><?php if ($p->rolle === 'al_ul') : ?><small>Leitung &amp; Übungsleitung</small><?php endif; ?><?php if ($mit_satz && tsvp_person_satz($p) > 0) : ?><small><?php echo esc_html(tsvp_money(tsvp_person_satz($p))); ?> pro Stunde<?php echo !empty($p->minijob) ? ' (Minijob)' : ''; ?></small><?php endif; ?></span>
        <?php if (!(int) $p->aktiv) : ?>
            <span class="tsvp-badge tsvp-badge--inaktiv">Deaktiviert</span>
        <?php elseif ($p->pass_hash === '' && !$p->wp_user_id && (!empty($p->eingeladen_am) || (string) ($p->token_hash ?? '') !== '')) : ?>
            <span class="tsvp-badge tsvp-badge--eingereicht" title="Einladung verschickt, aber noch kein Passwort festgelegt">Eingeladen</span>
        <?php elseif ($p->pass_hash === '' && !$p->wp_user_id) : ?>
            <span class="tsvp-badge tsvp-badge--inaktiv" title="Es wurde noch keine Einladung verschickt">Nicht eingeladen</span>
        <?php endif; ?>
    </a>
    <?php
}

/* ------------------------------------------------------------------ */
/* Mein Konto                                                          */
/* ------------------------------------------------------------------ */

/**
 * „Als App installieren“: Button, wenn der Browser es anbietet (Chrome/Edge), sonst kurze Anleitung
 * passend zum Gerät. $start = kleine, wegklickbare Leiste auf der Startseite (nur wenn installierbar).
 */
function tsvp_app_installieren_karte($start = false)
{
    if ($start) { ?>
        <div class="tsvp-appleiste" data-app-leiste hidden>
            <img src="<?php echo esc_url(TSVP_URL . 'assets/icons/icon-192.png'); ?>" alt="" width="40" height="40">
            <div><strong>Vereinsportal als App installieren</strong><span>Eigenes Symbol auf dem Desktop bzw. Startbildschirm, öffnet in einem eigenen Fenster.</span></div>
            <button type="button" class="tsvp-btn tsvp-btn--primary tsvp-btn--sm" data-app-installieren>Installieren</button>
            <a class="tsvp-btn tsvp-btn--primary tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'konto']); ?>#tsvp-app" data-app-sogehts hidden>So geht’s</a>
            <button type="button" class="tsvp-appleiste__zu" data-app-leiste-zu aria-label="Ausblenden">✕</button>
        </div>
        <?php
        return;
    } ?>
    <section class="tsvp-card tsvp-appkarte" id="tsvp-app" data-app-karte>
        <img src="<?php echo esc_url(TSVP_URL . 'assets/icons/icon-192.png'); ?>" alt="" width="56" height="56">
        <div class="tsvp-appkarte__text">
            <h3>Als App installieren</h3>
            <p class="tsvp-muted" data-app-zustand="installiert" hidden>Du nutzt das Vereinsportal gerade schon als App. 👍</p>
            <div data-app-zustand="knopf" hidden>
                <p class="tsvp-muted">Das Portal bekommt ein eigenes Symbol auf dem Desktop bzw. Startbildschirm und öffnet sich in einem eigenen Fenster – wie ein normales Programm. Es bleibt immer online und aktuell.</p>
                <button type="button" class="tsvp-btn tsvp-btn--primary" data-app-installieren>Jetzt installieren</button>
            </div>
            <div data-app-zustand="anleitung">
                <p class="tsvp-muted">Das Portal bekommt ein eigenes Symbol und öffnet sich in einem eigenen Fenster. Es bleibt immer online und aktuell.</p>
                <ul class="tsvp-appkarte__wege">
                    <li data-app-geraet="ios"><strong>iPhone / iPad (Safari):</strong> unten auf <em>Teilen</em> <span aria-hidden="true">⬆︎</span> → „Zum Home-Bildschirm“.</li>
                    <li data-app-geraet="ios-chrome"><strong>iPhone / iPad (Chrome):</strong> oben rechts in der Adressleiste auf <em>Teilen</em> <span aria-hidden="true">⬆︎</span> → „Zum Home-Bildschirm“ (ggf. in der Liste etwas nach unten wischen).</li>
                    <li data-app-geraet="android"><strong>Android (Chrome):</strong> Menü ⋮ → „App installieren“ bzw. „Zum Startbildschirm hinzufügen“.</li>
                    <li data-app-geraet="pc"><strong>PC (Chrome oder Edge):</strong> in der Adressleiste rechts auf das Installieren-Symbol klicken – oder Menü ⋮ → „Streamen, speichern und teilen“ → „Seite als App installieren“ (Edge: … → „Apps“ → „Diese Website als App installieren“).</li>
                    <li data-app-geraet="mac"><strong>Mac (Safari):</strong> Menü <em>Ablage</em> → „Zum Dock hinzufügen“.</li>
                    <li data-app-geraet="firefox"><strong>Firefox:</strong> kann keine Apps installieren – bitte Chrome oder Edge verwenden.</li>
                </ul>
            </div>
        </div>
    </section>
    <?php
}

function tsvp_view_konto($u)
{
    ?>
    <div class="tsvp-pagehead"><div><h2>Mein Konto</h2><p class="tsvp-muted">Deine Daten für Abrechnungen und Auszahlungen.</p></div></div>
    <?php tsvp_view_foto($u, $u, true); ?>
    <form method="post" class="tsvp-card tsvp-form">
        <?php tsvp_form_fields('konto_speichern'); ?>
        <div class="tsvp-grid">
            <label>Name<input type="text" name="name" maxlength="120" required value="<?php echo esc_attr($u->name); ?>"></label>
            <div class="tsvp-field"><span>E-Mail (Anmeldung)</span><strong><?php echo esc_html($u->email); ?></strong></div>
            <input type="hidden" name="telefon_feld" value="1">
            <label>Telefon / Handy <small class="tsvp-muted">freiwillig – bei Vorstand und Abteilungsleitung im Organigramm sichtbar</small><input type="tel" name="telefon" maxlength="40" autocomplete="tel" value="<?php echo esc_attr($u->telefon ?? ''); ?>" placeholder="z. B. 0171 1234567"></label>
        </div>
        <div class="tsvp-grid">
            <label>IBAN für Auszahlungen<input type="text" name="iban" maxlength="42" autocomplete="off" value="<?php echo esc_attr(tsvp_iban_format($u->iban)); ?>" placeholder="DE00 0000 0000 0000 0000 00"></label>
            <div class="tsvp-field"><span>Stundensatz</span><strong><?php echo (float) $u->stundensatz > 0 ? esc_html(tsvp_money($u->stundensatz)) : 'noch nicht hinterlegt'; ?></strong></div>
        </div>
        <?php tsvp_person_angaben_felder($u, true); ?>
        <div class="tsvp-person-fz">
            <div class="tsvp-lizenzen__titel"><strong>Erweitertes Führungszeugnis</strong>
                <small class="tsvp-muted"><?php echo !empty($u->fz_bis)
                    ? 'Eingesehen – gültig bis ' . esc_html(tsvp_datum($u->fz_bis)) . '.'
                    : 'Noch nicht eingesehen. Zeige dein erweitertes Führungszeugnis deiner Abteilungsleitung.'; ?></small></div>
            <?php tsvp_fz_status_knopf($u, true); ?>
        </div>
        <fieldset class="tsvp-fieldset">
            <legend><?php echo $u->pass_hash === '' ? 'Eigenes Portal-Passwort festlegen' : 'Passwort ändern'; ?> <small>optional</small></legend>
            <?php if ($u->pass_hash === '') : ?>
                <p class="tsvp-muted tsvp-small">Du bist gerade über deinen WordPress-Admin-Zugang angemeldet. Mit einem eigenen Passwort kannst du dich auch direkt im Portal anmelden.</p>
            <?php endif; ?>
            <div class="tsvp-grid">
                <?php if ($u->pass_hash !== '') : ?>
                    <label>Aktuelles Passwort<input type="password" name="passwort_alt" autocomplete="current-password"></label>
                <?php endif; ?>
                <label>Neues Passwort<input type="password" name="passwort_neu" minlength="8" maxlength="128" autocomplete="new-password" data-pw-neu data-pw-optional></label>
                <label>Wiederholen<input type="password" name="passwort_neu2" minlength="8" maxlength="128" autocomplete="new-password" data-pw-wdh></label>
            </div>
            <?php tsvp_passwort_check(); ?>
        </fieldset>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Speichern</button></div>
    </form>
    <?php
    tsvp_view_lizenz_nachweise($u, $u, true);
    tsvp_view_konto_vertrag($u);
    tsvp_app_installieren_karte();
}

function tsvp_view_mail_einstellungen($u)
{
    $e = tsvp_mail_einstellungen();
    ?>
    <form method="post" class="tsvp-card tsvp-form">
        <?php tsvp_form_fields('mail_einstellungen'); ?>
        <h3 class="tsvp-sec">Absender der Portal-Mails</h3>
        <p class="tsvp-muted">So erscheinen alle E-Mails des Vereinsportals im Postfach (Einladungen, Abrechnungen, Verträge, Hallen-Erinnerungen …). Die Absenderadresse sollte zur Domain tsv-much.de gehören, sonst landen Mails eher im Spam.</p>
        <div class="tsvp-grid">
            <label>Absendername<input type="text" name="name" maxlength="80" value="<?php echo esc_attr($e['name']); ?>" required></label>
            <label>Absenderadresse<input type="email" name="adresse" value="<?php echo esc_attr($e['adresse']); ?>" required></label>
            <label>Antworten an <small>(optional)</small><input type="email" name="antwort" value="<?php echo esc_attr($e['antwort']); ?>" placeholder="leer = „Bitte nicht antworten“"></label>
            <label>Kontakt bei Fragen <small>(steht im „Bitte nicht antworten“-Hinweis)</small><input type="email" name="kontakt" value="<?php echo esc_attr($e['kontakt']); ?>"></label>
        </div>
        <label class="tsvp-check"><input type="checkbox" name="test" value="1"> Nach dem Speichern eine Test-Mail an mich (<?php echo esc_html($u->email); ?>) senden</label>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Speichern</button></div>
    </form>
    <?php
}

/** Vorstand: Lizenzen – Standardliste (aus dem Vertrag) und individuelle Lizenzen. */
function tsvp_view_lizenzen_verwaltung($u)
{
    global $wpdb;
    $eigene = tsvp_lizenzen_eigene();
    $leute  = (array) $wpdb->get_results('SELECT id, name, abteilung_id FROM ' . tsvp_t('benutzer') . ' WHERE aktiv = 1 ORDER BY name');
    $edit   = isset($_GET['key'], $eigene[$_GET['key']]) ? sanitize_key($_GET['key']) : '';
    $e      = $edit ? $eigene[$edit] : ['', '', 0, 0];
    ?>
    <div class="tsvp-card">
        <h3 class="tsvp-sec">Individuelle Lizenzen</h3>
        <p class="tsvp-muted">Eigene Qualifikationen mit eigenem Stundensatz – z. B. nur für eine Abteilung und eine bestimmte Person. Sie erscheinen nur dort in der Auswahl.</p>
        <?php if ($eigene) : ?>
        <div class="tsvp-tablewrap"><table class="tsvp-table">
            <thead><tr><th>Bezeichnung</th><th class="num">Satz</th><th>Abteilung</th><th>Person</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($eigene as $k => $l) : $p = $l[3] ? tsvp_get_benutzer($l[3]) : null; ?>
                <tr>
                    <td><strong><?php echo esc_html($l[0]); ?></strong></td>
                    <td class="num"><?php echo esc_html(tsvp_money($l[1])); ?></td>
                    <td><?php echo $l[2] ? esc_html(tsvp_abteilung_name($l[2])) : 'alle'; ?></td>
                    <td><?php echo $p ? esc_html($p->name) : 'alle'; ?></td>
                    <td class="tsvp-nowrap">
                        <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'lizenzen', 'key' => $k]); ?>">Ändern</a>
                        <form method="post" class="tsvp-form--inline" onsubmit="return confirm('Diese Lizenz löschen? Personen, die sie haben, verlieren sie.');">
                            <?php tsvp_form_fields('lizenz_eigene_loeschen'); ?><input type="hidden" name="key" value="<?php echo esc_attr($k); ?>">
                            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm">Löschen</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>

    <form method="post" class="tsvp-card tsvp-form">
        <?php tsvp_form_fields('lizenz_eigene_speichern'); ?>
        <input type="hidden" name="key" value="<?php echo esc_attr($edit); ?>">
        <h3 class="tsvp-sec"><?php echo $edit ? 'Lizenz ändern' : 'Neue individuelle Lizenz'; ?></h3>
        <div class="tsvp-grid">
            <label>Bezeichnung<input type="text" name="label" maxlength="80" required value="<?php echo esc_attr($e[0]); ?>" placeholder="z. B. Orthopädie (Alex)"></label>
            <label>Stundensatz (€)<input type="number" name="satz" step="0.01" min="0.01" required inputmode="decimal" value="<?php echo $e[1] !== '' ? esc_attr($e[1]) : ''; ?>"></label>
            <label>Nur in Abteilung<select name="abteilung_id"><option value="0">alle Abteilungen</option><?php foreach (tsvp_abteilungen() as $id => $n) : ?><option value="<?php echo (int) $id; ?>"<?php selected((int) $e[2], (int) $id); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select></label>
            <label>Nur für Person<select name="benutzer_id"><option value="0">alle Personen</option><?php foreach ($leute as $p) : ?><option value="<?php echo (int) $p->id; ?>"<?php selected((int) $e[3], (int) $p->id); ?>><?php echo esc_html($p->name . ($p->abteilung_id ? ' (' . tsvp_abteilung_name($p->abteilung_id) . ')' : '')); ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="tsvp-actions">
            <?php if ($edit) : ?><a class="tsvp-btn tsvp-btn--ghost" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'tab' => 'lizenzen']); ?>">Abbrechen</a><?php endif; ?>
            <button class="tsvp-btn tsvp-btn--primary">Speichern</button>
        </div>
    </form>

    <details class="tsvp-card">
        <summary><strong>Standard-Lizenzen</strong> <span class="tsvp-muted">(aus dem Übungsleitervertrag)</span></summary>
        <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-table--plain">
            <?php foreach (tsvp_lizenzen() as $l) : ?><tr><td><?php echo esc_html($l[0]); ?></td><td class="num"><?php echo esc_html(tsvp_money($l[1])); ?></td></tr><?php endforeach; ?>
        </table></div>
    </details>
    <?php
}

/** Persönliche Angaben (Pflicht) – Personen-Formular und „Mein Konto“. Leere Felder aus dem Vertrag vorbelegen. */
function tsvp_person_angaben_felder($p, $selbst = false)
{
    $vd = !empty($p->id) ? tsvp_fz_vertragsdaten($p->id) : [];
    $pa = function ($k) use ($p, $vd) { $v = (string) ($p->$k ?? ''); return $v !== '' ? $v : (string) ($vd[$k] ?? ''); };
    ?>
        <div class="tsvp-person-angaben">
            <div class="tsvp-lizenzen__titel"><strong><?php echo $selbst ? 'Meine persönlichen Angaben' : 'Persönliche Angaben'; ?></strong>
                <small class="tsvp-muted">Pflichtangaben – u. a. für die Bestätigung über die ehrenamtliche Tätigkeit (erweitertes Führungszeugnis).<?php echo $vd ? ' Leere Felder sind aus dem Vertrag übernommen – bitte prüfen und speichern.' : ''; ?></small></div>
            <div class="tsvp-person-angaben__grid tsvp-zeilen">
                <label><span>Anrede</span><select name="anrede"><option value="">ohne</option><?php foreach (['Frau' => 'Frau', 'Herrn' => 'Herr'] as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($p->anrede ?? '', $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
                <label><span>Geburtsdatum</span><input type="date" name="geburtsdatum" max="<?php echo esc_attr(current_time('Y-m-d')); ?>" value="<?php echo esc_attr($pa('geburtsdatum')); ?>" required></label>
                <label class="tsvp-person-angaben__weit"><span>Straße und Hausnummer</span><input type="text" name="strasse" maxlength="190" autocomplete="street-address" value="<?php echo esc_attr($pa('strasse')); ?>" required></label>
                <label class="tsvp-person-angaben__plz"><span>PLZ</span><input type="text" name="plz" maxlength="10" inputmode="numeric" autocomplete="postal-code" value="<?php echo esc_attr($pa('plz')); ?>" required></label>
                <label class="tsvp-person-angaben__ort"><span>Ort</span><input type="text" name="ort" maxlength="120" autocomplete="address-level2" value="<?php echo esc_attr($pa('ort')); ?>" required></label>
            </div>
        </div>
    <?php
}

/** Status der Bestätigung über die ehrenamtliche Tätigkeit + Knopf „anfordern“ (Teil eines Formulars, das die Angaben speichert). */
function tsvp_fz_status_knopf($p, $selbst = false)
{
    $anf = tsvp_fz_anforderung($p->id);
    $letzte = !$anf ? tsvp_fz_letzte($p->id) : null;
    ?>
            <div class="tsvp-person-angaben__fz">
                <?php if ($letzte) : $da = tsvp_fz_pdf_vorhanden($letzte->id); ?>
                    <div class="tsvp-person-angaben__status">
                        <span class="tsvp-st tsvp-st--gruen">✓ Bestätigung <?php echo $letzte->versand !== '' ? 'am ' . esc_html(tsvp_datum_utc($letzte->created_at, 'd.m.Y')) . ' per E-Mail verschickt' : 'am ' . esc_html(tsvp_datum_utc($letzte->created_at, 'd.m.Y')) . ' als PDF erstellt'; ?></span>
                        <?php if ($da) : ?><a href="<?php echo esc_url(add_query_arg(['tsvp_datei' => 'fzpdf', 'id' => (int) $letzte->id], tsvp_page_url())); ?>" target="_blank" rel="noopener">PDF ansehen</a>
                            <small class="tsvp-muted">noch bis <?php echo esc_html(wp_date('d.m.Y', filemtime($da) + TSVP_FZ_PDF_TAGE * DAY_IN_SECONDS)); ?> hinterlegt</small><?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($anf) : ?>
                    <span class="tsvp-st tsvp-st--gelb">Bestätigung angefordert am <?php echo esc_html(tsvp_datum_utc($anf->created_at, 'd.m.Y')); ?> – liegt beim Vorstand</span>
                <?php else : ?>
                    <button class="tsvp-btn tsvp-btn--ghost" name="fz_anfordern" value="1">Bestätigung über ehrenamtliche Tätigkeit anfordern</button>
                    <small class="tsvp-muted"><?php echo $selbst
                        ? 'Damit kannst du dein erweitertes Führungszeugnis kostenlos beantragen. Speichert deine Angaben; der Vorstand schickt dir die Bestätigung per E-Mail.'
                        : 'Damit kann das erweiterte Führungszeugnis kostenlos beantragt werden. Speichert die Angaben und gibt dem Vorstand ein ToDo, die Bestätigung zu erstellen.'; ?></small>
                <?php endif; ?>
            </div>
    <?php
}
