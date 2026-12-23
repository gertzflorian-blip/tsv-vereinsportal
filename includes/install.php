<?php
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_install()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate();

    dbDelta("CREATE TABLE " . tsvp_t('abteilungen') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        name varchar(120) NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('benutzer') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        wp_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
        name varchar(120) NOT NULL,
        email varchar(190) NOT NULL,
        telefon varchar(40) NOT NULL DEFAULT '',
        pass_hash varchar(255) NOT NULL DEFAULT '',
        rolle varchar(20) NOT NULL DEFAULT 'uebungsleiter',
        funktion varchar(30) NOT NULL DEFAULT '',
        zustimmung_version int(11) NOT NULL DEFAULT 0,
        zustimmung_am datetime NULL,
        abteilung_id bigint(20) unsigned NOT NULL DEFAULT 0,
        stundensatz decimal(8,2) NOT NULL DEFAULT 0,
        lizenz varchar(40) NOT NULL DEFAULT '',
        lizenz_bis date NULL,
        lizenz_abt bigint(20) unsigned NOT NULL DEFAULT 0,
        lizenzen_weitere longtext NULL,
        lizenz_nachweise longtext NULL,
        foto varchar(64) NOT NULL DEFAULT '',
        fz_gesehen tinyint(1) NOT NULL DEFAULT 0,
        fz_am date NULL,
        fz_bis date NULL,
        funktionskonto tinyint(1) NOT NULL DEFAULT 0,
        rechnet_ab tinyint(1) NOT NULL DEFAULT 1,
        minijob tinyint(1) NOT NULL DEFAULT 0,
        minijob_satz decimal(6,2) NOT NULL DEFAULT 0,
        gruppen longtext NULL,
        abteilungen_weitere longtext NULL,
        geloescht tinyint(1) NOT NULL DEFAULT 0,
        willkommen datetime NULL,
        geburtsdatum date NULL,
        anrede varchar(10) NOT NULL DEFAULT '',
        strasse varchar(190) NOT NULL DEFAULT '',
        plz varchar(10) NOT NULL DEFAULT '',
        ort varchar(120) NOT NULL DEFAULT '',
        iban varchar(40) NOT NULL DEFAULT '',
        aktiv tinyint(1) NOT NULL DEFAULT 1,
        token_hash varchar(64) NOT NULL DEFAULT '',
        token_expires datetime NULL,
        last_login datetime NULL,
        eingeladen_am datetime NULL,
        registrierung varchar(10) NOT NULL DEFAULT '',
        registriert_am datetime NULL,
        reg_notiz varchar(255) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY email (email),
        KEY wp_user_id (wp_user_id),
        KEY abteilung_id (abteilung_id)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('sessions') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        benutzer_id bigint(20) unsigned NOT NULL,
        token_hash varchar(64) NOT NULL,
        expires datetime NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY token_hash (token_hash)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('abrechnungen') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        benutzer_id bigint(20) unsigned NOT NULL,
        abteilung_id bigint(20) unsigned NOT NULL DEFAULT 0,
        monat varchar(20) NOT NULL,
        positionen longtext NOT NULL,
        stunden decimal(8,2) NOT NULL DEFAULT 0,
        stundensatz decimal(8,2) NOT NULL DEFAULT 0,
        betrag decimal(10,2) NOT NULL DEFAULT 0,
        lizenz varchar(80) NOT NULL DEFAULT '',
        fahrt_tage int(11) NOT NULL DEFAULT 0,
        fahrt_km decimal(8,2) NOT NULL DEFAULT 0,
        fahrt_betrag decimal(10,2) NOT NULL DEFAULT 0,
        unterschrift longtext NULL,
        unterschrift_freigabe longtext NULL,
        freigabe_von bigint(20) unsigned NOT NULL DEFAULT 0,
        freigabe_am datetime NULL,
        bemerkung text NOT NULL,
        korrekturen longtext NULL,
        status varchar(20) NOT NULL DEFAULT 'eingereicht',
        kommentar text NOT NULL,
        bearbeitet_von bigint(20) unsigned NOT NULL DEFAULT 0,
        bearbeitet_am datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY benutzer_id (benutzer_id),
        KEY abteilung_id (abteilung_id),
        KEY status (status)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('antraege') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        benutzer_id bigint(20) unsigned NOT NULL,
        abteilung_id bigint(20) unsigned NOT NULL DEFAULT 0,
        zweck varchar(255) NOT NULL,
        beschreibung text NOT NULL,
        betrag decimal(10,2) NOT NULL DEFAULT 0,
        empfaenger varchar(190) NOT NULL DEFAULT '',
        iban varchar(40) NOT NULL DEFAULT '',
        beleg_datei varchar(255) NOT NULL DEFAULT '',
        beleg_name varchar(255) NOT NULL DEFAULT '',
        positionen longtext NULL,
        belege longtext NULL,
        unterschrift longtext NULL,
        unterschrift_al longtext NULL,
        al_von bigint(20) unsigned NOT NULL DEFAULT 0,
        al_am datetime NULL,
        unterschrift_freigabe longtext NULL,
        freigabe_von bigint(20) unsigned NOT NULL DEFAULT 0,
        freigabe_am datetime NULL,
        korrekturen longtext NULL,
        status varchar(20) NOT NULL DEFAULT 'eingereicht',
        kommentar text NOT NULL,
        bearbeitet_von bigint(20) unsigned NOT NULL DEFAULT 0,
        bearbeitet_am datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY benutzer_id (benutzer_id),
        KEY abteilung_id (abteilung_id),
        KEY status (status)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('kurse') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        benutzer_id bigint(20) unsigned NOT NULL,
        abteilung_id bigint(20) unsigned NOT NULL DEFAULT 0,
        bezeichnung varchar(190) NOT NULL,
        kursleiter varchar(120) NOT NULL DEFAULT '',
        wochentag varchar(12) NOT NULL DEFAULT '',
        uhrzeit_von varchar(5) NOT NULL DEFAULT '',
        uhrzeit_bis varchar(5) NOT NULL DEFAULT '',
        kursbeginn date DEFAULT NULL,
        kursende date DEFAULT NULL,
        abrechnungsdatum date DEFAULT NULL,
        termine int(11) NOT NULL DEFAULT 0,
        mitglieder_anz int(11) NOT NULL DEFAULT 0,
        mitglieder_betrag decimal(10,2) NOT NULL DEFAULT 0,
        nicht_anz int(11) NOT NULL DEFAULT 0,
        nicht_betrag decimal(10,2) NOT NULL DEFAULT 0,
        gesamt decimal(10,2) NOT NULL DEFAULT 0,
        bemerkung text NOT NULL,
        unterschrift longtext NULL,
        unterschrift_freigabe longtext NULL,
        freigabe_von bigint(20) unsigned NOT NULL DEFAULT 0,
        freigabe_am datetime NULL,
        status varchar(20) NOT NULL DEFAULT 'eingereicht',
        kommentar text NOT NULL,
        bearbeitet_von bigint(20) unsigned NOT NULL DEFAULT 0,
        bearbeitet_am datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY benutzer_id (benutzer_id),
        KEY abteilung_id (abteilung_id),
        KEY status (status)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('vertraege') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        benutzer_id bigint(20) unsigned NOT NULL,
        abteilung_id bigint(20) unsigned NOT NULL DEFAULT 0,
        art varchar(10) NOT NULL DEFAULT 'ul',
        quelle varchar(10) NOT NULL DEFAULT 'online',
        status varchar(20) NOT NULL DEFAULT 'ul_offen',
        daten longtext NULL,
        datei varchar(255) NOT NULL DEFAULT '',
        dateiname varchar(255) NOT NULL DEFAULT '',
        gueltig_bis date NULL,
        unterschrift_ul longtext NULL,
        ul_am datetime NULL,
        unterschrift_verein longtext NULL,
        verein_von bigint(20) unsigned NOT NULL DEFAULT 0,
        verein_am datetime NULL,
        erstellt_von bigint(20) unsigned NOT NULL DEFAULT 0,
        token_hash varchar(64) NOT NULL DEFAULT '',
        token_bis datetime NULL,
        verein_links longtext NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY benutzer_id (benutzer_id),
        KEY token_hash (token_hash),
        KEY status (status)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('mail_log') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        empfaenger varchar(255) NOT NULL DEFAULT '',
        betreff varchar(255) NOT NULL DEFAULT '',
        anhaenge int(10) unsigned NOT NULL DEFAULT 0,
        ok tinyint(1) NOT NULL DEFAULT 1,
        fehler varchar(255) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY created_at (created_at)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('sitzungen') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        art varchar(20) NOT NULL DEFAULT 'vorstand',
        datum date NULL,
        beginn varchar(5) NOT NULL DEFAULT '',
        ende varchar(5) NOT NULL DEFAULT '',
        ort varchar(190) NOT NULL DEFAULT '',
        leitung varchar(190) NOT NULL DEFAULT '',
        protokoll varchar(190) NOT NULL DEFAULT '',
        gaeste text NULL,
        mitglieder_anzahl int(10) unsigned NOT NULL DEFAULT 0,
        beschlussfaehig tinyint(1) NOT NULL DEFAULT 1,
        teilnehmer longtext NULL,
        tops longtext NULL,
        status varchar(20) NOT NULL DEFAULT 'entwurf',
        dokument_id bigint(20) unsigned NOT NULL DEFAULT 0,
        erstellt_von bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        geaendert_am datetime NULL,
        abgeschlossen_am datetime NULL,
        protokoll_gesendet datetime NULL,
        sig_leitung longtext NULL,
        sig_protokoll longtext NULL,
        PRIMARY KEY  (id),
        KEY status (status)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('dokumente') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        titel varchar(190) NOT NULL,
        beschreibung text NOT NULL,
        kategorie varchar(30) NOT NULL DEFAULT 'sonstiges',
        sichtbarkeit varchar(20) NOT NULL DEFAULT 'alle',
        abteilung_id bigint(20) unsigned NOT NULL DEFAULT 0,
        sitzung_datum date DEFAULT NULL,
        datei varchar(255) NOT NULL,
        dateiname varchar(255) NOT NULL,
        mime varchar(100) NOT NULL DEFAULT '',
        groesse bigint(20) unsigned NOT NULL DEFAULT 0,
        benutzer_id bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY kategorie (kategorie)
    ) $c;");

    // Rubrik „Vorstandsentscheidungen“ entfällt – vorhandene Einträge zur Vorstandssitzung (Sichtbarkeit bleibt)
    $wpdb->query("UPDATE " . tsvp_t('dokumente') . " SET kategorie = 'vorstandssitzung' WHERE kategorie = 'vorstandsentscheidung'");

    tsvp_private_dir();

    // Portal-Seite anlegen (bestehende Seiten werden nicht überschrieben).
    $page_id = (int) get_option('tsvp_page_id');
    if (!$page_id || !get_post($page_id) || get_post_status($page_id) === 'trash') {
        $page_id = 0;
        $existing = get_page_by_path('vereinsportal');
        if ($existing && has_shortcode($existing->post_content, 'tsv_vereinsportal')) {
            $page_id = $existing->ID;
        } else {
            $page_id = wp_insert_post([
                'post_title'     => 'Vereinsportal',
                'post_name'      => 'vereinsportal',
                'post_content'   => '[tsv_vereinsportal]',
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'comment_status' => 'closed',
            ]);
        }
        update_option('tsvp_page_id', (int) $page_id);
    }

    dbDelta("CREATE TABLE " . tsvp_t('anliegen') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        benutzer_id bigint(20) unsigned NOT NULL,
        abteilung_id bigint(20) unsigned NOT NULL DEFAULT 0,
        art varchar(20) NOT NULL DEFAULT 'frage',
        betreff varchar(190) NOT NULL,
        text longtext NOT NULL,
        betrag decimal(10,2) NULL,
        frist date NULL,
        status varchar(20) NOT NULL DEFAULT 'neu',
        oeffentlich tinyint(1) NOT NULL DEFAULT 0,
        dateien longtext NULL,
        letzte_von bigint(20) unsigned NOT NULL DEFAULT 0,
        aktiv_am datetime NULL,
        letzte_oeff_von bigint(20) unsigned NOT NULL DEFAULT 0,
        aktiv_oeff_am datetime NULL,
        erledigt_am datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY benutzer_id (benutzer_id),
        KEY abteilung_id (abteilung_id),
        KEY status (status)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('anliegen_beitraege') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        anliegen_id bigint(20) unsigned NOT NULL,
        benutzer_id bigint(20) unsigned NOT NULL,
        text longtext NOT NULL,
        intern tinyint(1) NOT NULL DEFAULT 0,
        status_alt varchar(20) NOT NULL DEFAULT '',
        status_neu varchar(20) NOT NULL DEFAULT '',
        dateien longtext NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY anliegen_id (anliegen_id)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('anliegen_gelesen') . " (
        benutzer_id bigint(20) unsigned NOT NULL,
        anliegen_id bigint(20) unsigned NOT NULL,
        am datetime NOT NULL,
        PRIMARY KEY  (benutzer_id,anliegen_id)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('todos') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        titel varchar(190) NOT NULL,
        text longtext NULL,
        zustaendig_id bigint(20) unsigned NOT NULL DEFAULT 0,
        prio varchar(10) NOT NULL DEFAULT 'normal',
        faellig date NULL,
        status varchar(10) NOT NULL DEFAULT 'offen',
        erinnert varchar(10) NOT NULL DEFAULT '',
        erstellt_von bigint(20) unsigned NOT NULL DEFAULT 0,
        fz_person bigint(20) unsigned NOT NULL DEFAULT 0,
        erledigt_am datetime NULL,
        geaendert_am datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY zustaendig_id (zustaendig_id),
        KEY status (status)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('todo_beitraege') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        todo_id bigint(20) unsigned NOT NULL,
        benutzer_id bigint(20) unsigned NOT NULL,
        text longtext NOT NULL,
        info varchar(255) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY todo_id (todo_id)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('mitglieder') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        nr int(10) unsigned NOT NULL DEFAULT 0,
        nachname varchar(120) NOT NULL DEFAULT '',
        vorname varchar(120) NOT NULL DEFAULT '',
        geburtstag date NULL,
        strasse varchar(190) NOT NULL DEFAULT '',
        plz varchar(10) NOT NULL DEFAULT '',
        ort varchar(120) NOT NULL DEFAULT '',
        abteilung varchar(255) NOT NULL DEFAULT '',
        email varchar(190) NOT NULL DEFAULT '',
        eintritt date NULL,
        mitglied_bis date NULL,
        PRIMARY KEY  (id),
        KEY nachname (nachname)
    ) $c;");

    dbDelta("CREATE TABLE " . tsvp_t('bescheinigungen') . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        art varchar(20) NOT NULL DEFAULT '',
        mitglied_nr int(10) unsigned NOT NULL DEFAULT 0,
        benutzer_id bigint(20) unsigned NOT NULL DEFAULT 0,
        name varchar(190) NOT NULL DEFAULT '',
        erstellt_von bigint(20) unsigned NOT NULL DEFAULT 0,
        versand varchar(190) NOT NULL DEFAULT '',
        optionen text NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id)
    ) $c;");

    tsvp_seed_reha_lizenzen();
    tsvp_migration_al_abrechnungen();
    tsvp_migration_al_antraege();

    // Bis 0.64.5 wurde „Erstellt am“ (Anlagedatum in MeinVerein) als Eintritt gespeichert – verwerfen
    $alt = (string) get_option('tsvp_db_version', '0');
    if ($alt !== '0' && version_compare($alt, '0.64.7', '<')) {
        $wpdb->query('UPDATE ' . tsvp_t('mitglieder') . ' SET eintritt = NULL');
        delete_option('tsvp_mitglieder_statistik');
    }
    // Bis 0.70.8 wurde „Letzter Login“ bei gespeicherter Anmeldung nicht aktualisiert –
    // einmalig aus dem nachholen, was die Person selbst im Portal getan hat
    if ($alt !== '0' && version_compare($alt, '0.70.10', '<')) {
        tsvp_migration_letzter_login();
    }
    update_option('tsvp_db_version', TSVP_VERSION);
}

/** „Letzter Login“ rückwirkend: jüngste eigene Aktivität (eingereicht, geschrieben, gelesen, hochgeladen). */
function tsvp_migration_letzter_login()
{
    global $wpdb;
    $quellen = [
        [tsvp_t('abrechnungen'), 'benutzer_id', 'created_at'],
        [tsvp_t('antraege'), 'benutzer_id', 'created_at'],
        [tsvp_t('kurse'), 'benutzer_id', 'created_at'],
        [tsvp_t('anliegen'), 'benutzer_id', 'created_at'],
        [tsvp_t('anliegen_beitraege'), 'benutzer_id', 'created_at'],
        [tsvp_t('anliegen_gelesen'), 'benutzer_id', 'am'],
        [tsvp_t('todo_beitraege'), 'benutzer_id', 'created_at'],
        [tsvp_t('dokumente'), 'benutzer_id', 'created_at'],
        [tsvp_t('sessions'), 'benutzer_id', 'created_at'],
    ];
    $teile = [];
    foreach ($quellen as $q) {
        $teile[] = "SELECT {$q[1]} AS bid, MAX({$q[2]}) AS zuletzt FROM {$q[0]} WHERE {$q[1]} > 0 GROUP BY {$q[1]}";
    }
    $b = tsvp_t('benutzer');
    $wpdb->query(
        "UPDATE $b u JOIN (SELECT bid, MAX(zuletzt) AS zuletzt FROM (" . implode(' UNION ALL ', $teile) . ") x GROUP BY bid) a ON a.bid = u.id
         SET u.last_login = a.zuletzt
         WHERE a.zuletzt IS NOT NULL AND a.zuletzt <= UTC_TIMESTAMP() AND (u.last_login IS NULL OR u.last_login < a.zuletzt)"
    );
}

/**
 * Einmalig: individuelle Rehasport-Lizenzen für Alexandra Schlimbach anlegen
 * (Orthopädie 30 €, Herzsport 35 €) und ihr als weitere Lizenzen zuordnen.
 */
function tsvp_seed_reha_lizenzen()
{
    global $wpdb;
    if (get_option('tsvp_seed_reha_lizenzen')) {
        return;
    }
    $abt = (int) $wpdb->get_var("SELECT id FROM " . tsvp_t('abteilungen') . " WHERE name LIKE '%reha%' ORDER BY id LIMIT 1");
    if (!$abt) {
        return;   // Abteilung noch nicht angelegt – beim nächsten Update erneut versuchen
    }
    $person = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . tsvp_t('benutzer') . " WHERE name LIKE %s ORDER BY id LIMIT 1", '%Schlimbach%'));
    $pid    = $person ? (int) $person->id : 0;
    $eigene = (array) get_option('tsvp_lizenzen_eigene', []);
    $eigene['e_ortho_alex'] = ['label' => 'Orthopädie (Alex)', 'satz' => 30.0, 'abteilung_id' => $abt, 'benutzer_id' => $pid];
    $eigene['e_herz_alex']  = ['label' => 'Herzsport (Alex)', 'satz' => 35.0, 'abteilung_id' => $abt, 'benutzer_id' => $pid];
    update_option('tsvp_lizenzen_eigene', $eigene, false);
    if ($person) {
        $w = (array) json_decode((string) ($person->lizenzen_weitere ?? ''), true);
        $keys = array_column($w, 'lizenz');
        foreach (['e_ortho_alex', 'e_herz_alex'] as $k) {
            if (!in_array($k, $keys, true) && $person->lizenz !== $k) {
                $w[] = ['lizenz' => $k, 'bis' => ''];
            }
        }
        $wpdb->update(tsvp_t('benutzer'), ['lizenzen_weitere' => wp_json_encode(array_values($w))], ['id' => $pid]);
    }
    update_option('tsvp_seed_reha_lizenzen', 1, false);
}

/**
 * Einmalig: eigene, noch eingereichte Abrechnungen von Abteilungsleitungen (für die eigene Abteilung)
 * direkt auf „freigegeben“ setzen – wie es für neue Abrechnungen inzwischen gilt. Keine Mails.
 */
function tsvp_migration_al_abrechnungen()
{
    global $wpdb;
    if (get_option('tsvp_migration_al_abrechnungen')) {
        return;
    }
    $abr = tsvp_t('abrechnungen');
    $ben = tsvp_t('benutzer');
    $wpdb->query(
        "UPDATE $abr x JOIN $ben b ON b.id = x.benutzer_id
            SET x.status = 'freigegeben', x.freigabe_von = x.benutzer_id, x.freigabe_am = x.created_at, x.unterschrift_freigabe = x.unterschrift
          WHERE x.status = 'eingereicht' AND b.rolle IN ('abteilungsleiter','al_ul') AND b.abteilung_id > 0 AND b.abteilung_id = x.abteilung_id"
    );
    update_option('tsvp_migration_al_abrechnungen', 1, false);
}

/** Einmalig: offene Auszahlungsanträge von Abteilungsleitungen (eigene Abteilung) auf „genehmigt“ setzen. Keine Mails. */
function tsvp_migration_al_antraege()
{
    global $wpdb;
    if (get_option('tsvp_migration_al_antraege')) {
        return;
    }
    $ant = tsvp_t('antraege');
    $ben = tsvp_t('benutzer');
    $wpdb->query(
        "UPDATE $ant x JOIN $ben b ON b.id = x.benutzer_id
            SET x.status = 'genehmigt', x.freigabe_von = x.benutzer_id, x.freigabe_am = x.created_at, x.unterschrift_freigabe = x.unterschrift
          WHERE x.status IN ('eingereicht','pruefung_al') AND b.rolle IN ('abteilungsleiter','al_ul') AND b.abteilung_id > 0 AND b.abteilung_id = x.abteilung_id"
    );
    update_option('tsvp_migration_al_antraege', 1, false);
}
