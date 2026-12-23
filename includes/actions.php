<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('template_redirect', 'tsvp_handle_requests');

function tsvp_handle_requests()
{
    if (isset($_GET['tsvp_datei'])) {
        tsvp_handle_download();
    }

    if (isset($_GET['tsvp_logout'])) {
        tsvp_current_user();
        if (tsvp_verify_nonce('logout', isset($_GET['n']) ? sanitize_text_field(wp_unslash($_GET['n'])) : '')) {
            tsvp_logout();
            tsvp_redirect(['tsvp_msg' => 'abgemeldet']);
        }
        tsvp_redirect();
    }

    // „Als Admin mit WordPress anmelden“: Portal-Abmeldung aufheben; ist WordPress schon angemeldet, direkt ins Portal
    if (isset($_GET['tsvp_wp_login'])) {
        tsvp_wp_aus_cookie(false);
        if (is_user_logged_in() && current_user_can('manage_options')) {
            tsvp_redirect();
        }
        wp_safe_redirect(wp_login_url(tsvp_page_url()));
        exit;
    }

    if (tsvp_is_portal_page()) {
        nocache_headers();
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['tsvp_action'])) {
        return;
    }

    $action = sanitize_key(wp_unslash($_POST['tsvp_action']));
    $nonce  = isset($_POST['_tsvp']) ? sanitize_text_field(wp_unslash($_POST['_tsvp'])) : '';
    if (!tsvp_verify_nonce($action, $nonce)) {
        tsvp_redirect(['tsvp_msg' => 'sitzung']);
    }

    $oeffentlich = ['login', 'passwort_setzen', 'passwort_vergessen', 'vertrag_link', 'registrieren', 'aufnahme_link', 'vertrag_verein_link'];
    if (in_array($action, $oeffentlich, true)) {
        call_user_func('tsvp_action_' . $action);
        exit;
    }

    $u = tsvp_current_user();
    if (!$u) {
        tsvp_redirect(['tsvp_msg' => 'login']);
    }

    $erlaubt = [
        'konto_speichern',
        'abrechnung_speichern', 'abrechnung_status', 'abrechnung_loeschen', 'abrechnung_sammel',
        'antrag_speichern', 'antrag_status', 'antrag_loeschen',
        'dokument_hochladen', 'dokument_loeschen',
        'benutzer_speichern', 'benutzer_einladen',
        'abteilung_speichern', 'abteilung_loeschen',
        'aufnahme_freigabe', 'aufnahme_status', 'aufnahme_geladen', 'aufnahme_loeschen', 'aufnahme_bearbeiten', 'abrechnung_korrigieren', 'antrag_korrigieren', 'alt_korrigieren',
        'ansicht',
        'kurs_speichern', 'kurs_status', 'kurs_loeschen',
        'vertrag_start', 'vertrag_ul', 'vertrag_verein', 'vertrag_hochladen', 'vertrag_loeschen', 'vertrag_erneut',
        'zustimmung', 'nutzung_speichern', 'hallen_alle', 'mail_einstellungen', 'lizenz_eigene_speichern', 'lizenz_eigene_loeschen',
        'registrierung_ablehnen', 'lizenz_nachweis',
        'anliegen_speichern', 'anliegen_antwort', 'anliegen_loeschen',
        'todo_speichern', 'todo_beitrag', 'todo_loeschen', 'foto', 'alt_status', 'alt_freigeben', 'alt_loeschen', 'backup_herunterladen', 'backup_auto_speichern', 'orga_stab_speichern', 'aufnahme_sammel', 'aufnahme_erinnern', 'mitglieder_import', 'besch_vorlage', 'besch_erstellen', 'besch_erneut', 'besch_loeschen', 'fz_todo_erstellen', 'sitzung_speichern', 'sitzung_loeschen', 'sitzung_word', 'blanko_vorlage', 'sitzung_versenden', 'sitzung_pdf_neu', 'willkommen_ok', 'abtl_listen', 'person_loeschen', 'vertrag_erinnern',
    ];
    if (!in_array($action, $erlaubt, true)) {
        tsvp_redirect();
    }
    // Ohne Zustimmung zu den Nutzungsbedingungen geht nichts außer der Zustimmung selbst.
    if (tsvp_braucht_zustimmung($u) && $action !== 'zustimmung') {
        tsvp_redirect();
    }
    // In der Vorschau (Vorstand sieht das Portal als Abteilungsleitung) nur lesen.
    if (tsvp_in_ansicht($u) && $action !== 'ansicht') {
        $ziel = wp_get_referer() ?: tsvp_page_url();
        wp_safe_redirect(add_query_arg('tsvp_msg', 'ansicht_gesperrt', remove_query_arg('tsvp_msg', $ziel)));
        exit;
    }
    // Vorstand ist als Person angemeldet: erlaubt, aber protokolliert
    if (!empty($u->ansicht_person) && function_exists('tsvp_ansicht_protokollieren')) {
        tsvp_ansicht_protokollieren($u, $action);
    }
    call_user_func('tsvp_action_' . $action, $u);
    exit;
}

function tsvp_post($key, $default = '')
{
    return isset($_POST[$key]) ? wp_unslash($_POST[$key]) : $default;
}

/* ------------------------------------------------------------------ */
/* Anmeldung                                                           */
/* ------------------------------------------------------------------ */

function tsvp_action_login()
{
    $r = tsvp_login(sanitize_email(tsvp_post('email')), (string) tsvp_post('passwort'));
    $ziel = [];
    foreach (['bereich', 'id', 'aid'] as $k) {
        if (isset($_POST['ziel_' . $k])) {
            $ziel[$k] = wp_unslash($_POST['ziel_' . $k]);
        }
    }
    $ziel = tsvp_login_ziel($ziel);
    if ($r === true) {
        tsvp_redirect($ziel);
    }
    tsvp_redirect($ziel + ['tsvp_msg' => $r === 'gesperrt' ? 'gesperrt' : ($r === 'wartet' ? 'reg_wartet' : 'login_falsch')]);
}

/** Wohin nach der Anmeldung? Nur bekannte Bereiche und einfache IDs (z. B. Link aus einer E-Mail). */
function tsvp_login_ziel($q)
{
    $ziel = [];
    $bereich = isset($q['bereich']) ? sanitize_key($q['bereich']) : '';
    if (in_array($bereich, ['abrechnungen', 'auszahlungen', 'kurse', 'aufnahmen', 'vertrag', 'dokumente', 'konto', 'verwaltung', 'abteilungen', 'hilfe', 'hallen', 'anliegen', 'todos'], true)) {
        $ziel['bereich'] = $bereich;
        if (!empty($q['id'])) {
            $ziel['id'] = absint($q['id']);
        }
        if (!empty($q['aid'])) {
            $ziel['aid'] = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $q['aid']);   // Aufnahme-IDs enthalten einen Punkt
        }
    }
    return array_filter($ziel);
}

function tsvp_action_passwort_setzen()
{
    global $wpdb;
    $token = sanitize_text_field(tsvp_post('token'));
    $u     = tsvp_user_by_token($token);
    if (!$u) {
        tsvp_redirect(['ansicht' => 'vergessen', 'tsvp_msg' => 'token']);
    }
    $p1 = (string) tsvp_post('passwort');
    $p2 = (string) tsvp_post('passwort2');
    $zurueck = ['ansicht' => 'passwort', 'token' => $token];
    if (!tsvp_passwort_ok($p1)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pw_kurz']);
    }
    if ($p1 !== $p2) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pw_ungleich']);
    }
    $wpdb->update(tsvp_t('benutzer'), [
        'pass_hash'     => password_hash($p1, PASSWORD_DEFAULT),
        'token_hash'    => '',
        'token_expires' => null,
    ], ['id' => $u->id]);
    tsvp_end_sessions($u->id);
    tsvp_start_session($u->id);
    tsvp_redirect(['tsvp_msg' => 'pw_gesetzt']);
}

function tsvp_action_passwort_vergessen()
{
    global $wpdb;
    $email = sanitize_email(tsvp_post('email'));
    $sperre = 'tsvp_reset_' . md5(strtolower($email));
    if ($email && !get_transient($sperre)) {
        $u = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('benutzer') . ' WHERE email = %s AND aktiv = 1', $email));
        if ($u) {
            tsvp_send_link($u, 'reset');
            set_transient($sperre, 1, 2 * MINUTE_IN_SECONDS);
        }
    }
    tsvp_redirect(['tsvp_msg' => 'link_gesendet']);
}

/* ------------------------------------------------------------------ */
/* Mein Konto                                                          */
/* ------------------------------------------------------------------ */

function tsvp_action_konto_speichern($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'konto'];
    $name = sanitize_text_field(tsvp_post('name'));
    $iban = tsvp_normalize_iban(tsvp_post('iban'));
    if ($name === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if ($iban !== '' && !tsvp_iban_valid($iban)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'iban']);
    }
    $daten = ['name' => $name, 'iban' => $iban];
    if (tsvp_post('telefon_feld')) {
        $daten['telefon'] = tsvp_telefon_sauber(tsvp_post('telefon'));
    }
    // Persönliche Angaben (Pflicht)
    $geb = sanitize_text_field(tsvp_post('geburtsdatum'));
    if (!tsvp_ist_datum($geb) || $geb > current_time('Y-m-d')
        || trim((string) tsvp_post('strasse')) === '' || trim((string) tsvp_post('plz')) === '' || trim((string) tsvp_post('ort')) === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'person_angaben']);
    }
    $daten += [
        'geburtsdatum' => $geb,
        'anrede'       => in_array(tsvp_post('anrede'), ['Frau', 'Herrn'], true) ? tsvp_post('anrede') : '',
        'strasse'      => mb_substr(sanitize_text_field(tsvp_post('strasse')), 0, 190),
        'plz'          => mb_substr(preg_replace('/[^0-9A-Za-z -]/', '', (string) tsvp_post('plz')), 0, 10),
        'ort'          => mb_substr(sanitize_text_field(tsvp_post('ort')), 0, 120),
    ];

    $neu = (string) tsvp_post('passwort_neu');
    if ($neu !== '') {
        if ($u->pass_hash !== '' && !password_verify((string) tsvp_post('passwort_alt'), $u->pass_hash)) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'pw_falsch']);
        }
        if (!tsvp_passwort_ok($neu)) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'pw_kurz']);
        }
        if ($neu !== (string) tsvp_post('passwort_neu2')) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'pw_ungleich']);
        }
        $daten['pass_hash'] = password_hash($neu, PASSWORD_DEFAULT);
    }

    $wpdb->update(tsvp_t('benutzer'), $daten, ['id' => $u->id]);
    if (isset($daten['pass_hash'])) {
        tsvp_end_sessions($u->id);
        tsvp_start_session($u->id);
    }
    if (tsvp_post('fz_anfordern')) {
        tsvp_fz_anfordern($u, tsvp_get_benutzer($u->id), $zurueck);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => 'gespeichert']);
}

/* ------------------------------------------------------------------ */
/* Abrechnungen                                                        */
/* ------------------------------------------------------------------ */

function tsvp_action_abrechnung_speichern($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'abrechnungen', 'neu' => 1];
    if (tsvp_post('entwurf') || tsvp_post('entwurf_verwerfen')) {
        tsvp_abr_entwurf_speichern($u);   // „Zwischenspeichern“ – leitet selbst weiter
    }

    // Zeitraum ergibt sich aus den Tagen mit Stunden: ein Monat (JJJJ-MM)
    // oder mehrere Monate eines Quartals (JJJJ-Qn). Erlaubt: Vorjahr bis Ende des laufenden Quartals.
    $quartal = '';
    $von_q   = ((int) current_time('Y') - 1) . '-01-01';
    $bis_q   = tsvp_quartal_grenzen(tsvp_quartal_aktuell())[1];

    // Minijobber: eigener (individueller) Stundensatz. Vorstand rechnet nur als Minijobber ab.
    $mini = !empty($u->minijob);
    $vorstand_ul = !$mini && tsvp_is_vorstand($u) && function_exists('tsvp_vorstand_als_ul') && tsvp_vorstand_als_ul($u);
    if (!$mini && tsvp_is_vorstand($u) && !$vorstand_ul) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'nur_minijob']);
    }
    $abteilung = (int) $u->abteilung_id;
    if (!$abteilung && $vorstand_ul) {
        // Vorstand als Übungsleiter: nur in den eingetragenen Abteilungen
        $abts_v = tsvp_person_abteilungen($u);
        $wahl = absint(tsvp_post('abteilung_id', 0));
        $abteilung = in_array($wahl, $abts_v, true) ? $wahl : (int) $abts_v[0];
        if (count($abts_v) > 1) {
            $zurueck['abt'] = $abteilung;
        }
    } elseif (!$abteilung) {
        $abteilung = absint(tsvp_post('abteilung_id', 0));
        if ($abteilung && !isset(tsvp_abteilungen()[$abteilung])) {
            $abteilung = 0;
        }
    } elseif (function_exists('tsvp_person_abteilungen')) {
        // Übungsleiter in mehreren Abteilungen: gewählte Abteilung (nur aus den eigenen)
        $wahl = absint(tsvp_post('abteilung_id', 0));
        if ($wahl && in_array($wahl, tsvp_person_abteilungen($u), true)) {
            $abteilung = $wahl;
        }
        if ($abteilung !== (int) $u->abteilung_id) {
            $zurueck['abt'] = $abteilung;
        }
    }

    $satz = $mini ? (float) ($u->minijob_satz ?? 0) : tsvp_person_satz_in($u, $abteilung);
    if ($satz <= 0) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'kein_satz']);
    }

    $daten = (array) tsvp_post('datum', []);
    $vons  = (array) tsvp_post('von', []);
    $biss  = (array) tsvp_post('bis', []);
    $texte = (array) tsvp_post('taetigkeit', []);
    $stds  = (array) tsvp_post('stunden', []);
    $alle  = sanitize_text_field(tsvp_post('taetigkeit_alle'));
    $quals = (array) tsvp_post('qual', []);
    $erfasst_alt = [];
    if ($mini && ($ew = tsvp_abr_entwurf($u->id))) {
        foreach ($ew['tage'] as $tag => $t) {
            if (!empty($t['erfasst'])) {
                $erfasst_alt[$tag] = $t['erfasst'];
            }
        }
    }
    $liste = $mini ? [] : tsvp_person_lizenzen($u, $abteilung);     // mehrere Lizenzen → Satz je Termin (nicht beim Minijob)
    $mehrere = count($liste) > 1;
    // Gruppen aus dem Hallenplan: je Zeile die Gruppe – Name und Satz kommen von dort
    $grs = (array) tsvp_post('gruppe', []);
    $vss = (array) tsvp_post('vorschlag', []);   // Vorschlag aus dem Hallenplan je Zeile (Stunden)
    $gruppen_u = ($grs && function_exists('tsvp_abr_spalten')) ? tsvp_abr_spalten($u, $abteilung) : [];   // Spalten wie im Formular
    if ($gruppen_u && !$mini) {
        $mehrere = true;   // Satz und Lizenz je Eintrag speichern
    }
    $pos   = [];
    $summe = 0.0;
    $verguetung = 0.0;
    foreach ($daten as $i => $d) {
        $d   = sanitize_text_field($d);
        $v   = sanitize_text_field($vons[$i] ?? '');
        $b   = sanitize_text_field($biss[$i] ?? '');
        $txt = sanitize_text_field($texte[$i] ?? '') ?: $alle;
        $st  = trim(sanitize_text_field($stds[$i] ?? ''));
        if ($mini && ($st !== '' || isset($stds[$i]))) {
            // Minijob (§ 17 MiLoG): Beginn, Ende und Dauer je Arbeitstag – Dauer aus den Zeiten
            if ($v === '' && $b === '') {
                continue;
            }
            $h = tsvp_stunden_aus_zeit($v, $b);
            if ($h <= 0) {
                tsvp_redirect($zurueck + ['tsvp_msg' => 'minijob_zeiten']);
            }
        } elseif ($st !== '' || isset($stds[$i])) {
            // Tagesliste: nur Tage mit Stunden zählen
            if ($st === '' || tsvp_parse_amount($st) == 0) {
                continue;
            }
            $h = round(tsvp_parse_amount($st), 2);
            $v = $b = '';
        } else {
            if ($d === '' && $v === '' && $b === '' && $txt === '') {
                continue;
            }
            $h = tsvp_stunden_aus_zeit($v, $b);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $h <= 0 || $h > 12) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen']);
        }
        if ($d < $von_q || $d > $bis_q) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'monat_passt']);
        }
        $grp = null;
        if ($gruppen_u && isset($grs[$i]) && $grs[$i] !== '') {
            $grp = $gruppen_u[(int) $grs[$i]] ?? null;
            if (!$grp) {
                tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen']);
            }
            $txt = $grp['name'];
        }
        $eintrag = ['datum' => $d, 'von' => $v, 'bis' => $b, 'stunden' => $h, 'taetigkeit' => mb_substr($txt, 0, 120)];
        if ($grp) {
            $eintrag['gruppe'] = $grp['name'];
            $vs = tsvp_parse_amount($vss[$i] ?? '');
            if ($vs > 0 && $vs <= 12) {
                $eintrag['vorschlag'] = $vs;   // zum Vergleich in der Abrechnung (abweichend = tatsächlicher Wert)
            }
        }
        if ($mini) {
            // Wann der Tag erfasst wurde (erstes Zwischenspeichern oder Einreichen) – Nachweis der 7-Tage-Frist
            $eintrag['erfasst'] = $erfasst_alt[$d . ($grp ? '|' . (int) $grs[$i] : '')] ?? ($erfasst_alt[$d] ?? current_time('Y-m-d'));
        }
        $satz_i  = $satz;
        if ($grp && !$mini) {
            list($satz_i, $lz_label) = tsvp_gruppe_satz($u, $grp['lz'], $abteilung);
            $eintrag['lizenz'] = $lz_label;
            $eintrag['satz']   = $satz_i;
        } elseif ($mehrere && !$grp) {
            $q = $liste[(int) ($quals[$i] ?? 0)] ?? $liste[0];
            $satz_i = (float) $q[2];
            $eintrag['lizenz'] = $q[1];
            $eintrag['satz']   = $satz_i;
        }
        $pos[]       = $eintrag;
        $summe      += $h;
        $verguetung += $h * $satz_i;
    }
    if (!$pos) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen']);
    }
    $monate   = array_values(array_unique(array_map(function ($p) { return substr($p['datum'], 0, 7); }, $pos)));
    if (!empty($u->minijob) && count($monate) > 1) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'minijob_monat']);   // Minijob: je Monat eine Abrechnung
    }
    // Beliebig viele Monate: ein Monat, ein Quartal oder ein Bereich „JJJJ-MM:JJJJ-MM“
    $quartal = tsvp_zeitraum_aus_monaten($monate);
    usort($pos, function ($a, $b) {
        return strcmp($a['datum'] . $a['von'], $b['datum'] . $b['von']);
    });

    // Fahrtkosten: Tage × einfache Strecke × 0,30 €
    $fahrt_tage = 0;
    $fahrt_km   = 0.0;
    if (tsvp_post('fahrt')) {
        $fahrt_tage = absint(tsvp_post('fahrt_tage'));
        $fahrt_km   = tsvp_parse_amount(tsvp_post('fahrt_km'));
        if ($fahrt_tage < 1 || $fahrt_tage > count($pos) || $fahrt_km <= 0 || $fahrt_km > 300) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'fahrt']);
        }
    }
    $fahrt_betrag = round($fahrt_tage * $fahrt_km * TSVP_KM_SATZ, 2);

    $sig = tsvp_sig_aus_post();
    if ($sig === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'unterschrift']);
    }

    // Doppelt: ein Monat dieser Abrechnung steckt schon in einer anderen (nach den abgerechneten Tagen)
    $bisher = $wpdb->get_results($wpdb->prepare(
        'SELECT monat, positionen FROM ' . tsvp_t('abrechnungen') . " WHERE benutzer_id = %d AND abteilung_id = %d AND status <> 'abgelehnt'",
        $u->id,
        $abteilung
    ));
    foreach ((array) $bisher as $alt_abr) {
        $alt_pos = (array) json_decode((string) $alt_abr->positionen, true);
        $alt_m   = $alt_pos ? array_map(function ($p) { return substr((string) ($p['datum'] ?? ''), 0, 7); }, $alt_pos) : tsvp_zeitraum_monate($alt_abr->monat);
        if (array_intersect($monate, $alt_m)) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'doppelt']);
        }
    }

    $verguetung = round($verguetung, 2);
    if ($mehrere) {
        $saetze = array_unique(array_map(function ($p) { return $p['satz']; }, $pos));
        $labels = array_unique(array_map(function ($p) { return $p['lizenz']; }, $pos));
        $satz   = count($saetze) === 1 ? reset($saetze) : 0;   // 0 = unterschiedliche Sätze je Termin
        $lizenz_text = implode(', ', $labels);
    }
    $direkt = tsvp_is_al($u) && !tsvp_in_ansicht($u) && $abteilung && (int) $u->abteilung_id === (int) $abteilung;
    $wpdb->insert(tsvp_t('abrechnungen'), [
        'benutzer_id'  => $u->id,
        'abteilung_id' => $abteilung,
        'monat'        => $quartal,
        'positionen'   => wp_json_encode($pos),
        'stunden'      => $summe,
        'stundensatz'  => $satz,
        'lizenz'       => $mini ? 'Minijob' : ($mehrere ? mb_substr($lizenz_text, 0, 250) : tsvp_lizenz_label($u->lizenz ?? '')),
        'fahrt_tage'   => $fahrt_tage,
        'fahrt_km'     => $fahrt_km,
        'fahrt_betrag' => $fahrt_betrag,
        'betrag'       => $verguetung + $fahrt_betrag,
        'unterschrift' => $sig,
        'bemerkung'    => sanitize_textarea_field(tsvp_post('bemerkung')),
        'status'       => $direkt ? 'freigegeben' : 'eingereicht',
        'kommentar'    => '',
        'created_at'   => tsvp_now(),
    ] + ($direkt ? [
        // Abteilungsleitung rechnet für die eigene Abteilung ab: keine zweite Prüfung, direkt zur Auszahlung
        'unterschrift_freigabe' => $sig,
        'freigabe_von'          => $u->id,
        'freigabe_am'           => tsvp_now(),
    ] : []));
    $id = (int) $wpdb->insert_id;
    tsvp_abr_entwurf_loeschen($u->id);

    $link   = tsvp_page_url(['bereich' => 'abrechnungen', 'id' => $id]);
    $fakten = [
        'Zeitraum'   => tsvp_monat($quartal),
        'Abteilung'  => tsvp_abteilung_name($abteilung),
        'Stunden'    => tsvp_num($summe) . ' Std.',
        'Fahrtkosten'=> $fahrt_betrag > 0 ? tsvp_money($fahrt_betrag) : '',
        'Betrag'     => tsvp_money($verguetung + $fahrt_betrag),
    ];
    if ($direkt) {
        tsvp_mail_eingang($u, 'Deine Abrechnung ist angekommen', [
            'vielen Dank! Deine Übungsleiterabrechnung für ' . (tsvp_ist_quartal($quartal) ? 'das ' : '') . tsvp_monat($quartal) . ' ist bei uns eingegangen.',
            'Als Abteilungsleitung ist sie direkt zur Auszahlung freigegeben. Der Vorstand kümmert sich jetzt um die Überweisung.',
        ], $fakten, $link, 'Abrechnung ansehen');
        tsvp_mail_rolle('vorstand', null, $u->id, 'Abrechnung zur Auszahlung: ' . $u->name, [
            'titel'  => 'Abrechnung zur Auszahlung freigegeben',
            'text'   => [$u->name . ' hat als Abteilungsleitung eine eigene Übungsleiterabrechnung eingereicht. Sie ist damit direkt zur Auszahlung freigegeben.'],
            'fakten' => ['Von' => $u->name] + $fakten,
            'button' => ['Abrechnung öffnen', $link],
            'ton'    => 'ok',
        ]);
    } else {
        tsvp_mail_eingang($u, 'Deine Abrechnung ist angekommen', [
            'vielen Dank! Deine Übungsleiterabrechnung für ' . (tsvp_ist_quartal($quartal) ? 'das ' : '') . tsvp_monat($quartal) . ' ist bei uns eingegangen.',
            'Sie wird jetzt geprüft. Sobald sie freigegeben ist, bekommst du Bescheid.',
        ], $fakten, $link, 'Abrechnung ansehen');
        tsvp_mail_pruefer($abteilung, $u->id, 'Neue Abrechnung von ' . $u->name, [
            'titel'  => 'Neue Abrechnung zur Prüfung',
            'text'   => [$u->name . ' hat eine Übungsleiterabrechnung eingereicht. Bitte prüfe sie und gib sie mit deiner Unterschrift frei.'],
            'fakten' => ['Von' => $u->name] + $fakten,
            'button' => ['Jetzt prüfen', $link],
        ]);
    }

    $fb = function_exists('tsvp_fb_nach_einreichen') ? tsvp_fb_nach_einreichen($u, $id, $quartal, $abteilung, $verguetung) : '';
    tsvp_redirect(['bereich' => 'abrechnungen', 'id' => $id, 'tsvp_msg' => $fb ? 'eingereicht_' . $fb : 'eingereicht']);
}

function tsvp_action_abrechnung_status($u)
{
    global $wpdb;
    $id  = absint(tsvp_post('id'));
    $row = tsvp_get_abrechnung($id);
    $neu = sanitize_key(tsvp_post('status'));
    $zurueck = ['bereich' => 'abrechnungen', 'id' => $id];

    if (!tsvp_kann_abrechnung_status($u, $row, $neu)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $kommentar = sanitize_textarea_field(tsvp_post('kommentar'));
    if ($neu === 'abgelehnt' && $kommentar === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'kommentar']);
    }

    $daten = [
        'status'         => $neu,
        'kommentar'      => $kommentar !== '' ? $kommentar : $row->kommentar,
        'bearbeitet_von' => $u->id,
        'bearbeitet_am'  => tsvp_now(),
    ];
    if ($neu === 'freigegeben') {
        $sig = tsvp_sig_oder_vorstand($u);
        if ($sig === '') {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'unterschrift']);
        }
        $daten['unterschrift_freigabe'] = $sig;
        $daten['freigabe_von']          = $u->id;
        $daten['freigabe_am']           = tsvp_now();
    }
    $wpdb->update(tsvp_t('abrechnungen'), $daten, ['id' => $id]);

    $link   = tsvp_page_url($zurueck);
    $fakten = ['Zeitraum' => tsvp_monat($row->monat), 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Betrag' => tsvp_money($row->betrag)];
    tsvp_mail_status('abrechnung', $row, $neu, $u, $kommentar, $link, $fakten);

    if ($neu === 'freigegeben' && !tsvp_is_vorstand($u)) {
        tsvp_mail_rolle('vorstand', null, $u->id, 'Abrechnung zur Auszahlung freigegeben', [
            'titel'  => 'Abrechnung zur Auszahlung freigegeben',
            'text'   => [$u->name . ' hat die Abrechnung von ' . $row->person . ' geprüft und freigegeben. Sie kann jetzt ausgezahlt werden.'],
            'fakten' => ['Von' => $row->person] + $fakten + ['Freigegeben von' => $u->name],
            'button' => ['Abrechnung öffnen', $link],
            'ton'    => 'ok',
        ]);
    }

    tsvp_redirect($zurueck + ['tsvp_msg' => 'status']);
}

function tsvp_action_abrechnung_loeschen($u)
{
    global $wpdb;
    $row = tsvp_get_abrechnung(absint(tsvp_post('id')));
    if (!tsvp_kann_loeschen($u, $row)) {
        tsvp_redirect(['bereich' => 'abrechnungen', 'tsvp_msg' => 'keine_rechte']);
    }
    $wpdb->delete(tsvp_t('abrechnungen'), ['id' => $row->id]);
    tsvp_redirect(['bereich' => 'abrechnungen', 'tsvp_msg' => 'geloescht']);
}

/* ------------------------------------------------------------------ */
/* Auszahlungsanträge                                                  */
/* ------------------------------------------------------------------ */

function tsvp_action_antrag_speichern($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'auszahlungen', 'neu' => 1];

    $zweck      = sanitize_text_field(tsvp_post('zweck'));
    $empfaenger = sanitize_text_field(tsvp_post('empfaenger'));
    $iban       = tsvp_normalize_iban(tsvp_post('iban'));
    if ($zweck === '' || $empfaenger === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if ($iban === '' || !tsvp_iban_valid($iban)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'iban']);
    }

    // Positionen (Belegdatum, Verwendungszweck, Betrag)
    $daten  = (array) tsvp_post('pos_datum', []);
    $texte  = (array) tsvp_post('pos_text', []);
    $betr   = (array) tsvp_post('pos_betrag', []);
    $pos    = [];
    $betrag = 0.0;
    foreach ($texte as $i => $t) {
        $t = sanitize_text_field($t);
        $d = sanitize_text_field($daten[$i] ?? '');
        $b = tsvp_parse_amount($betr[$i] ?? '');
        if ($t === '' && $d === '' && $b <= 0) {
            continue;
        }
        if ($t === '' || $b <= 0 || ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen_antrag']);
        }
        $pos[]   = ['datum' => $d, 'text' => mb_substr($t, 0, 190), 'betrag' => $b];
        $betrag += $b;
    }
    if (!$pos) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen_antrag']);
    }

    $sig = tsvp_sig_aus_post();
    if ($sig === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'unterschrift']);
    }

    if (tsvp_is_vorstand($u) || !$u->abteilung_id) {
        $abteilung = absint(tsvp_post('abteilung_id', 0));
        if ($abteilung && !isset(tsvp_abteilungen()[$abteilung])) {
            $abteilung = 0;
        }
    } else {
        $abteilung = (int) $u->abteilung_id;
    }

    $belege = tsvp_store_uploads('belege', 10);
    if ($belege === null) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'upload']);
    }

    // Übungsleiter: zuerst befürwortet die Abteilungsleitung (falls es eine gibt).
    $status = 'eingereicht';
    if (!tsvp_darf_verwalten($u) && $abteilung) {
        $al = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . tsvp_t('benutzer') . " WHERE aktiv = 1 AND rolle IN ('abteilungsleiter','al_ul') AND abteilung_id = %d",
            $abteilung
        ));
        if ($al) {
            $status = 'pruefung_al';
        }
    }
    // Abteilungsleitung für die eigene Abteilung: keine Prüfung, direkt genehmigt (zur Auszahlung)
    $direkt = tsvp_is_al($u) && !tsvp_in_ansicht($u) && $abteilung && (int) $u->abteilung_id === (int) $abteilung;
    if ($direkt) {
        $status = 'genehmigt';
    }

    $wpdb->insert(tsvp_t('antraege'), [
        'benutzer_id'  => $u->id,
        'abteilung_id' => $abteilung,
        'zweck'        => mb_substr($zweck, 0, 255),
        'beschreibung' => sanitize_textarea_field(tsvp_post('beschreibung')),
        'betrag'       => round($betrag, 2),
        'empfaenger'   => mb_substr($empfaenger, 0, 190),
        'iban'         => $iban,
        'positionen'   => wp_json_encode($pos),
        'belege'       => wp_json_encode($belege),
        'unterschrift' => $sig,
        'status'       => $status,
        'kommentar'    => '',
        'created_at'   => tsvp_now(),
    ] + ($direkt ? [
        'unterschrift_freigabe' => $sig,
        'freigabe_von'          => $u->id,
        'freigabe_am'           => tsvp_now(),
    ] : []));
    $id   = (int) $wpdb->insert_id;
    $link = tsvp_page_url(['bereich' => 'auszahlungen', 'id' => $id]);

    $fakten = ['Zweck' => $zweck, 'Abteilung' => tsvp_abteilung_name($abteilung), 'Betrag' => tsvp_money($betrag), 'Belege' => count($belege) ? count($belege) . ' Datei(en)' : ''];
    tsvp_mail_eingang($u, 'Dein Antrag ist bei uns eingegangen', [
        'vielen Dank! Dein Auszahlungsantrag „' . $zweck . '“ ist bei uns eingegangen.',
        $status === 'pruefung_al'
            ? 'Zuerst schaut sich deine Abteilungsleitung den Antrag an, danach entscheidet der Vorstand.'
            : ($direkt ? 'Als Abteilungsleitung ist er direkt zur Auszahlung freigegeben. Der Vorstand kümmert sich jetzt um die Überweisung.'
                       : 'Der Vorstand prüft ihn jetzt und entscheidet über die Auszahlung.'),
    ], $fakten, $link, 'Antrag ansehen');
    if ($direkt) {
        tsvp_mail_rolle('vorstand', null, $u->id, 'Auszahlungsantrag zur Auszahlung: ' . $u->name, [
            'titel'  => 'Auszahlungsantrag zur Auszahlung freigegeben',
            'text'   => [$u->name . ' hat als Abteilungsleitung einen Auszahlungsantrag gestellt. Er ist damit direkt zur Auszahlung freigegeben.'],
            'fakten' => ['Von' => $u->name] + $fakten,
            'button' => ['Antrag öffnen', $link],
            'ton'    => 'ok',
        ]);
    } elseif ($status === 'pruefung_al') {
        tsvp_mail_rolle('abteilungsleiter', $abteilung, $u->id, 'Auszahlungsantrag zur Prüfung', [
            'titel'  => 'Auszahlungsantrag zur Prüfung',
            'text'   => [$u->name . ' hat eine Auszahlung beantragt. Bitte prüfe den Antrag und befürworte ihn mit deiner Unterschrift – danach geht er an den Vorstand.'],
            'fakten' => ['Von' => $u->name] + $fakten,
            'button' => ['Jetzt prüfen', $link],
        ]);
    } else {
        tsvp_mail_rolle('vorstand', null, $u->id, 'Neuer Auszahlungsantrag', [
            'titel'  => 'Neuer Auszahlungsantrag',
            'text'   => [$u->name . ' hat eine Auszahlung beantragt. Bitte prüfe den Antrag und entscheide darüber.'],
            'fakten' => ['Von' => $u->name] + $fakten,
            'button' => ['Jetzt prüfen', $link],
        ]);
    }
    tsvp_redirect(['bereich' => 'auszahlungen', 'id' => $id, 'tsvp_msg' => 'eingereicht']);
}

function tsvp_action_antrag_status($u)
{
    global $wpdb;
    $id  = absint(tsvp_post('id'));
    $row = tsvp_get_antrag($id);
    $neu = sanitize_key(tsvp_post('status'));
    $zurueck = ['bereich' => 'auszahlungen', 'id' => $id];

    if (!tsvp_kann_antrag_status($u, $row, $neu)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $kommentar = sanitize_textarea_field(tsvp_post('kommentar'));
    if ($neu === 'abgelehnt' && $kommentar === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'kommentar']);
    }

    $daten = [
        'status'         => $neu,
        'kommentar'      => $kommentar !== '' ? $kommentar : $row->kommentar,
        'bearbeitet_von' => $u->id,
        'bearbeitet_am'  => tsvp_now(),
    ];
    if (in_array($neu, ['eingereicht', 'genehmigt'], true)) {
        $sig = tsvp_sig_oder_vorstand($u);
        if ($sig === '') {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'unterschrift']);
        }
        if ($neu === 'eingereicht') {
            $daten['unterschrift_al'] = $sig;
            $daten['al_von']          = $u->id;
            $daten['al_am']           = tsvp_now();
        } else {
            $daten['unterschrift_freigabe'] = $sig;
            $daten['freigabe_von']          = $u->id;
            $daten['freigabe_am']           = tsvp_now();
        }
    }
    $wpdb->update(tsvp_t('antraege'), $daten, ['id' => $id]);
    $link   = tsvp_page_url($zurueck);
    $fakten = ['Zweck' => $row->zweck, 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Betrag' => tsvp_money($row->betrag)];
    if ($neu === 'eingereicht') {
        tsvp_mail_rolle('vorstand', null, $u->id, 'Auszahlungsantrag befürwortet', [
            'titel'  => 'Auszahlungsantrag zur Genehmigung',
            'text'   => [$u->name . ' hat den Auszahlungsantrag von ' . $row->person . ' geprüft und befürwortet. Bitte entscheide jetzt über die Auszahlung.'],
            'fakten' => ['Von' => $row->person] + $fakten + ['Befürwortet von' => $u->name],
            'button' => ['Jetzt prüfen', $link],
        ]);
    }
    tsvp_mail_status('antrag', $row, $neu, $u, $kommentar, $link, $fakten);

    tsvp_redirect($zurueck + ['tsvp_msg' => 'status']);
}

function tsvp_action_antrag_loeschen($u)
{
    global $wpdb;
    $row = tsvp_get_antrag(absint(tsvp_post('id')));
    if (!tsvp_kann_loeschen($u, $row)) {
        tsvp_redirect(['bereich' => 'auszahlungen', 'tsvp_msg' => 'keine_rechte']);
    }
    foreach (tsvp_antrag_belege($row) as $b) {
        tsvp_delete_file($b['datei']);
    }
    $wpdb->delete(tsvp_t('antraege'), ['id' => $row->id]);
    tsvp_redirect(['bereich' => 'auszahlungen', 'tsvp_msg' => 'geloescht']);
}

/* ------------------------------------------------------------------ */
/* Dokumente                                                           */
/* ------------------------------------------------------------------ */

function tsvp_action_dokument_hochladen($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'dokumente'];
    if (!tsvp_darf_dokumente($u)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }

    $titel     = sanitize_text_field(tsvp_post('titel'));
    $kategorie = sanitize_key(tsvp_post('kategorie'));
    if ($titel === '' || !isset(tsvp_kategorien()[$kategorie])) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    $sitzung = sanitize_text_field(tsvp_post('sitzung_datum'));
    $d       = DateTime::createFromFormat('!Y-m-d', $sitzung);
    if (!$d || $d->format('Y-m-d') !== $sitzung) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'sitzung_datum']);
    }
    // Protokolle sehen Vorstand und Abteilungsleitungen – Protokolle der Vorstandssitzung nur der Vorstand.
    if ($kategorie === 'vorstandssitzung' && !tsvp_is_vorstand($u)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $sicht     = $kategorie === 'vorstandssitzung' ? 'vorstand' : 'leitung';
    $abteilung = 0;

    $datei = tsvp_store_upload($_FILES['datei'] ?? null);
    if (!$datei) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'upload']);
    }

    $wpdb->insert(tsvp_t('dokumente'), [
        'titel'        => mb_substr($titel, 0, 190),
        'beschreibung' => sanitize_textarea_field(tsvp_post('beschreibung')),
        'kategorie'    => $kategorie,
        'sichtbarkeit' => $sicht,
        'abteilung_id' => $abteilung,
        'sitzung_datum' => $sitzung,
        'datei'        => $datei['datei'],
        'dateiname'    => $datei['name'],
        'mime'         => $datei['mime'],
        'groesse'      => $datei['groesse'],
        'benutzer_id'  => $u->id,
        'created_at'   => tsvp_now(),
    ]);
    $msg = 'hochgeladen';
    $info = sanitize_key(tsvp_post('informieren'));
    if ($info !== '') {
        // Alle Abteilungsleitungen – nur Hinweis mit Link, die Datei bleibt geschützt im Portal
        $n = tsvp_mail_rolle('abteilungsleiter', null, $u->id, 'Neues Protokoll: ' . $titel, [
            'titel'  => 'Neues Protokoll im Vereinsportal',
            'text'   => [$u->name . ' hat ein neues Protokoll hochgeladen. Du findest es im Vereinsportal unter „Protokolle“.'],
            'fakten' => [
                'Protokoll'  => $titel,
                'Art'        => tsvp_kategorien()[$kategorie],
                'Sitzung am' => tsvp_datum($sitzung),
                'Hinweis'    => sanitize_text_field(tsvp_post('beschreibung')),
            ],
            'button' => ['Protokoll ansehen', tsvp_page_url(['bereich' => 'dokumente', 'kategorie' => $kategorie])],
        ]);
        $msg = $n ? 'hochgeladen_info' : 'hochgeladen_niemand';
    }
    tsvp_redirect($zurueck + ['kategorie' => $kategorie, 'tsvp_msg' => $msg]);
}

function tsvp_action_dokument_loeschen($u)
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('dokumente') . ' WHERE id = %d', absint(tsvp_post('id'))));
    if (!$row || !tsvp_darf_dokumente($u) || !(tsvp_is_vorstand($u) || (int) $row->benutzer_id === (int) $u->id)) {
        tsvp_redirect(['bereich' => 'dokumente', 'tsvp_msg' => 'keine_rechte']);
    }
    tsvp_delete_file($row->datei);
    $wpdb->delete(tsvp_t('dokumente'), ['id' => $row->id]);
    tsvp_redirect(['bereich' => 'dokumente', 'tsvp_msg' => 'geloescht']);
}

/* ------------------------------------------------------------------ */
/* Verwaltung: Personen & Abteilungen                                  */
/* ------------------------------------------------------------------ */

/** Darf $u die Person $ziel bearbeiten? */
function tsvp_kann_person_bearbeiten($u, $ziel)
{
    if (tsvp_is_vorstand($u)) {
        return true;
    }
    return tsvp_is_al($u) && $ziel && $ziel->rolle === 'uebungsleiter'
        && $u->abteilung_id && (int) $ziel->abteilung_id === (int) $u->abteilung_id;
}

function tsvp_action_benutzer_speichern($u)
{
    global $wpdb;
    if (!tsvp_darf_verwalten($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $tab = tsvp_t('benutzer');
    $id  = absint(tsvp_post('id'));
    $alt = $id ? tsvp_get_benutzer($id) : null;
    $von     = tsvp_post('von') === 'abteilungen' && tsvp_is_vorstand($u) ? 'abteilungen' : '';
    $zurueck = array_filter(['bereich' => 'verwaltung', 'person' => $id ?: 'neu', 'von' => $von]);
    if (!$id) {
        $zurueck += array_filter(['abteilung' => absint(tsvp_post('abteilung_id', 0)), 'rolle' => sanitize_key(tsvp_post('rolle'))]);
    }

    if ($id && (!$alt || !tsvp_kann_person_bearbeiten($u, $alt))) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tsvp_msg' => 'keine_rechte']);
    }

    $name  = sanitize_text_field(tsvp_post('name'));
    $email = strtolower(sanitize_email(tsvp_post('email')));
    $satz   = max(0, tsvp_parse_amount(tsvp_post('stundensatz')));
    $lizenz = sanitize_key(tsvp_post('lizenz'));
    $aktiv = $id ? (tsvp_post('aktiv') ? 1 : 0) : 1;
    // Offene Registrierung: „Speichern & freischalten“ aktiviert den Zugang
    $freischalten = $alt && tsvp_ist_registrierung_offen($alt) && (tsvp_post('freischalten') || $aktiv);
    if ($freischalten) {
        $aktiv = 1;
    }

    $lizenz_bis = sanitize_text_field(tsvp_post('lizenz_bis'));
    if ($lizenz_bis !== '' && !tsvp_ist_datum($lizenz_bis)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'datum']);
    }
    $fz_gesehen = tsvp_post('fz_gesehen') === '1' ? 1 : 0;
    $fz_am      = $fz_gesehen ? sanitize_text_field(tsvp_post('fz_am')) : '';
    if ($fz_gesehen && (!tsvp_ist_datum($fz_am) || $fz_am > current_time('Y-m-d'))) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'fz_datum']);
    }

    if ($name === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if (!is_email($email)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'email']);
    }
    $vergeben = $wpdb->get_var($wpdb->prepare("SELECT id FROM $tab WHERE email = %s AND id <> %d", $email, $id));
    if ($vergeben) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'email_vergeben']);
    }

    if (tsvp_is_vorstand($u)) {
        $rolle     = sanitize_key(tsvp_post('rolle'));
        $abteilung = absint(tsvp_post('abteilung_id', 0));
        if (!isset(tsvp_rollen()[$rolle])) {
            $rolle = 'uebungsleiter';
        }
        if ($abteilung && !isset(tsvp_abteilungen()[$abteilung])) {
            $abteilung = 0;
        }
        if (in_array($rolle, tsvp_al_rollen(), true) && !$abteilung) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'abteilung_fehlt']);
        }
    } else {
        $rolle     = 'uebungsleiter';
        $abteilung = (int) $u->abteilung_id;
    }

    // Abteilungen der Person (Haupt + weitere), für die Zuordnung der Lizenzen
    $abts_p = $abteilung ? [$abteilung] : [];
    $weit_q = (tsvp_post('abteilungen_feld') && tsvp_is_vorstand($u)) ? (array) tsvp_post('abteilungen_weitere', []) : (array) json_decode((string) ($alt->abteilungen_weitere ?? ''), true);
    foreach ($weit_q as $wa) {
        $wa = absint($wa);
        if ($wa && isset(tsvp_abteilungen()[$wa]) && !in_array($wa, $abts_p, true)) {
            $abts_p[] = $wa;
        }
    }
    $lz_erlaubt = function ($k) use ($abts_p, $id) {
        foreach ($abts_p ?: [0] as $a) {
            if (tsvp_lizenz_erlaubt($k, $a, $id)) {
                return true;
            }
        }
        return false;
    };
    $lz_abt = function ($v) use ($abts_p) {
        $v = absint($v);
        return count($abts_p) > 1 && in_array($v, $abts_p, true) ? $v : 0;   // 0 = alle Abteilungen
    };
    $lizenz_abt = $lz_abt(tsvp_post('lizenz_abt', 0));

    // Lizenzen: Haupt-Lizenz bestimmt den Stundensatz; individuelle nur in passender Abteilung/Person
    if ($lizenz !== '' && tsvp_lizenz_label($lizenz) !== '' && $lz_erlaubt($lizenz)) {
        $satz = tsvp_lizenz_satz($lizenz);
    } else {
        $lizenz = '';
    }
    if (tsvp_lizenz_ohne_nachweis($lizenz)) {
        $lizenz_bis = '';   // „Keine Lizenz“: kein Ablaufdatum
    }
    $weitere = [];
    $lw_l = (array) tsvp_post('lw_lizenz', []);
    $lw_b = (array) tsvp_post('lw_bis', []);
    $lw_a = (array) tsvp_post('lw_abt', []);
    foreach ($lw_l as $i => $k) {
        $k   = sanitize_key($k);
        $bis = sanitize_text_field($lw_b[$i] ?? '');
        if ($k === '' || $k === $lizenz || tsvp_lizenz_label($k) === '' || !$lz_erlaubt($k)) {
            continue;
        }
        if (tsvp_lizenz_ohne_nachweis($k)) {
            $bis = '';
        }
        if ($bis !== '' && !tsvp_ist_datum($bis)) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'datum']);
        }
        $weitere[$k] = array_filter(['lizenz' => $k, 'bis' => $bis, 'abt' => $lz_abt($lw_a[$i] ?? 0)], function ($v) { return $v !== 0; });
        $weitere[$k] += ['bis' => $bis];
    }

    $funktion = '';
    if ($rolle === 'vorstand') {
        $funktion = sanitize_key(tsvp_post('funktion'));
        if (!isset(tsvp_vorstand_funktionen()[$funktion])) {
            $funktion = '';
        }
    }

    if ($id && (int) $id === (int) $u->id && ($rolle !== $u->rolle || !$aktiv)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'selbst']);
    }

    $daten = [
        'name'         => $name,
        'email'        => $email,
        'rolle'        => $rolle,
        'funktion'     => $funktion,
        'abteilung_id' => $abteilung,
        'stundensatz'  => $satz,
        'lizenz'       => $lizenz,
        'lizenz_bis'   => $lizenz_bis !== '' ? $lizenz_bis : null,
        'lizenz_abt'   => $lizenz_abt,
        'lizenzen_weitere' => $weitere ? wp_json_encode(array_values($weitere)) : null,
        'fz_gesehen'   => $fz_gesehen,
        'fz_am'        => $fz_am !== '' ? $fz_am : null,
        'fz_bis'       => $fz_am !== '' ? tsvp_fz_bis($fz_am) : null,
        'aktiv'        => $aktiv,
    ];
    // Funktionskonto (z. B. Vereins-Zugang „TSV Much“): keine echte Person – nur der Vorstand kann das setzen
    $funktionskonto = tsvp_is_vorstand($u) ? (tsvp_post('funktionskonto') ? 1 : 0) : (int) ($alt->funktionskonto ?? 0);
    $daten['funktionskonto'] = $funktionskonto;
    if (tsvp_post('rechnet_ab_feld')) {
        $daten['rechnet_ab'] = tsvp_post('rechnet_ab') ? 1 : 0;
    }
    if (tsvp_post('abteilungen_feld') && tsvp_is_vorstand($u)) {
        // Weitere Abteilungen, in denen die Person (nur) als Übungsleiter abrechnet
        $haupt = (int) ($daten['abteilung_id'] ?? ($alt->abteilung_id ?? 0));
        $weitere = [];
        foreach ((array) tsvp_post('abteilungen_weitere', []) as $a) {
            $a = absint($a);
            if ($a && $a !== $haupt && isset(tsvp_abteilungen()[$a]) && !in_array($a, $weitere, true)) {
                $weitere[] = $a;
            }
        }
        $daten['abteilungen_weitere'] = $weitere ? wp_json_encode($weitere) : null;
    }
    if (tsvp_post('gruppen_feld') && function_exists('tsvp_hallen_tsv_gruppen')) {
        // Gruppen aus dem Hallenplan (Lizenz je Gruppe nur bei mehreren Lizenzen)
        $alle_gr = tsvp_hallen_tsv_gruppen();
        $alt_gr  = $alt ? array_column(tsvp_person_gruppen($alt), 'b') : [];
        $lzs     = (array) tsvp_post('gruppe_lz', []);
        $gruppen = [];
        foreach ((array) tsvp_post('gruppe_b', []) as $i => $gb) {
            $gb = sanitize_text_field($gb);
            if ($gb === '' || isset($gruppen[$gb]) || (!isset($alle_gr[$gb]) && !in_array($gb, $alt_gr, true))) {
                continue;
            }
            $gruppen[$gb] = ['b' => $gb, 'lz' => sanitize_key($lzs[$i] ?? '')];
        }
        $daten['gruppen'] = $gruppen ? wp_json_encode(array_values($gruppen)) : null;
    }
    if (tsvp_post('telefon_feld')) {
        $daten['telefon'] = tsvp_telefon_sauber(tsvp_post('telefon'));
    }
    if (tsvp_post('minijob_feld')) {
        $daten['minijob'] = tsvp_post('minijob') ? 1 : 0;   // Minijob: rechnet monatlich ab (auch Vorstand)
        $ms = tsvp_parse_amount(tsvp_post('minijob_satz'));
        if ($ms >= 0 && $ms <= 200) {
            $daten['minijob_satz'] = $ms;                     // individueller Stundensatz für den Minijob
        }
    }
    // IBAN aus einer alten Abrechnung – nur beim Anlegen durch den Vorstand
    if (!$id && tsvp_post('iban_feld') && tsvp_is_vorstand($u)) {
        $ib = tsvp_normalize_iban(tsvp_post('iban'));
        if ($ib !== '' && tsvp_iban_valid($ib)) {
            $daten['iban'] = $ib;
        }
    }
    // Persönliche Angaben (für Bescheinigungen, z. B. Führungszeugnis) – Pflicht, außer bei Funktionskonten
    $geb = sanitize_text_field(tsvp_post('geburtsdatum'));
    if (($geb !== '' && (!tsvp_ist_datum($geb) || $geb > current_time('Y-m-d'))) || (!$funktionskonto && ($geb === ''
        || trim((string) tsvp_post('strasse')) === '' || trim((string) tsvp_post('plz')) === '' || trim((string) tsvp_post('ort')) === ''))) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'person_angaben']);
    }
    $daten += [
        'geburtsdatum' => $geb !== '' ? $geb : null,
        'anrede'       => in_array(tsvp_post('anrede'), ['Frau', 'Herrn'], true) ? tsvp_post('anrede') : '',
        'strasse'      => mb_substr(sanitize_text_field(tsvp_post('strasse')), 0, 190),
        'plz'          => mb_substr(preg_replace('/[^0-9A-Za-z -]/', '', (string) tsvp_post('plz')), 0, 10),
        'ort'          => mb_substr(sanitize_text_field(tsvp_post('ort')), 0, 120),
    ];

    if ($freischalten) {
        $daten['registrierung'] = '';
    }
    if ($id) {
        $wpdb->update($tab, $daten, ['id' => $id]);
        if (tsvp_post('fz_anfordern')) {
            tsvp_fz_anfordern($u, tsvp_get_benutzer($id), $zurueck);
        }
        if (!$aktiv) {
            tsvp_end_sessions($id);
        }
        if ($freischalten) {
            tsvp_mail_freigeschaltet(tsvp_get_benutzer($id));
            tsvp_redirect(array_filter(['bereich' => $von ?: 'verwaltung', 'abt' => $von ? ($abteilung ?: 'ohne') : null, 'tsvp_msg' => 'freigeschaltet']));
        }
    } else {
        $daten['created_at'] = tsvp_now();
        $daten['pass_hash']  = '';
        $wpdb->insert($tab, $daten);
        $id = (int) $wpdb->insert_id;
    }

    $msg = 'gespeichert';
    if (tsvp_post('einladen') && $aktiv) {
        $msg = tsvp_send_link(tsvp_get_benutzer($id), 'einladung') ? 'eingeladen' : 'mail_fehler';
    }
    tsvp_redirect(array_filter(['bereich' => $von ?: 'verwaltung', 'abt' => $von ? ($abteilung ?: 'ohne') : null, 'tsvp_msg' => $msg]));
}

function tsvp_action_benutzer_einladen($u)
{
    $ziel = tsvp_get_benutzer(absint(tsvp_post('id')));
    if (!$ziel || !tsvp_darf_verwalten($u) || !tsvp_kann_person_bearbeiten($u, $ziel) || !(int) $ziel->aktiv) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tsvp_msg' => 'keine_rechte']);
    }
    $ok = tsvp_send_link($ziel, $ziel->pass_hash === '' ? 'einladung' : 'reset');
    tsvp_redirect(['bereich' => 'verwaltung', 'tsvp_msg' => $ok ? 'eingeladen' : 'mail_fehler']);
}

function tsvp_action_abteilung_speichern($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'abteilungen'];
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $id   = absint(tsvp_post('id'));
    $name = sanitize_text_field(tsvp_post('name'));
    if ($name === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if ($id) {
        $wpdb->update(tsvp_t('abteilungen'), ['name' => $name], ['id' => $id]);
    } else {
        $wpdb->insert(tsvp_t('abteilungen'), ['name' => $name, 'created_at' => tsvp_now()]);
        $id = (int) $wpdb->insert_id;
    }
    tsvp_redirect($zurueck + ['abt' => $id, 'tsvp_msg' => 'gespeichert']);
}

function tsvp_action_abteilung_loeschen($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'abteilungen'];
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $id = absint(tsvp_post('id'));
    $belegt = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . tsvp_t('benutzer') . ' WHERE geloescht = 0 AND abteilung_id = %d', $id));
    if ($belegt) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'abteilung_belegt']);
    }
    $wpdb->delete(tsvp_t('abteilungen'), ['id' => $id]);
    tsvp_redirect($zurueck + ['tsvp_msg' => 'geloescht']);
}

/* ------------------------------------------------------------------ */
/* Geschützte Downloads                                                */
/* ------------------------------------------------------------------ */

function tsvp_handle_download()
{
    global $wpdb;
    $u = tsvp_current_user();
    if (!$u) {
        wp_die('Bitte melde dich im Vereinsportal an.', 'Vereinsportal', ['response' => 403, 'link_url' => tsvp_page_url(), 'link_text' => 'Zum Vereinsportal']);
    }
    $art = sanitize_key($_GET['tsvp_datei']);
    $id  = absint($_GET['id'] ?? 0);
    if ($art === 'altanhang') {
        tsvp_alt_anhang_ausliefern($u);
    }
    if ($art === 'foto') {
        tsvp_foto_ausliefern($u, $id);   // eigene Cache-Header, beendet die Anfrage
    }
    if ($art === 'aufnahme') {
        tsvp_aufnahme_download($u);
    }
    if ($art === 'aufnahmepdfs') {
        tsvp_aufnahme_pdfs($u);
    }
    if ($art === 'meinverein') {
        tsvp_mv_export($u);
    }
    if ($art === 'beschvorlage') {
        tsvp_besch_vorlage_download($u);
    }
    if ($art === 'fzpdf') {
        tsvp_fz_pdf_download($u);
    }

    if ($art === 'dok') {
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . tsvp_t('dokumente') . ' WHERE id = %d', $id));
        if (!$row || !tsvp_kann_dokument_sehen($u, $row)) {
            wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
        }
        $datei = $row->datei;
        $name  = $row->dateiname;
        $mime  = $row->mime;
    } elseif ($art === 'beleg') {
        $row    = tsvp_get_antrag($id);
        $belege = $row ? tsvp_antrag_belege($row) : [];
        $n      = absint($_GET['n'] ?? 0);
        if (!$row || !isset($belege[$n]) || !tsvp_kann_sehen($u, $row)) {
            wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
        }
        $datei = $belege[$n]['datei'];
        $name  = $belege[$n]['name'];
        $ft    = wp_check_filetype($name, tsvp_erlaubte_mimes());
        $mime  = $ft['type'] ?: 'application/octet-stream';
    } elseif ($art === 'vertrag') {
        list($datei, $name, $mime) = tsvp_vertrag_download($u, $id);
    } elseif ($art === 'anliegen') {
        list($datei, $name, $mime) = tsvp_anliegen_download($u, $id);
    } elseif ($art === 'lizenz') {
        list($datei, $name, $mime) = tsvp_lizenz_nachweis_download($u, $id);
    } else {
        wp_die('Ungültige Anfrage.', 'Vereinsportal', ['response' => 400]);
    }

    $path = tsvp_private_dir() . '/' . basename($datei);
    if (!is_file($path)) {
        wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
    }

    while (ob_get_level()) {
        ob_end_clean();
    }
    nocache_headers();
    $inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true);
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

/** Vorstand: Absender der Portal-Mails festlegen. */
function tsvp_action_mail_einstellungen($u)
{
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = ['bereich' => 'verwaltung', 'tab' => 'email'];
    $adresse = strtolower(sanitize_email(tsvp_post('adresse')));
    $antwort = strtolower(sanitize_email(tsvp_post('antwort')));
    $kontakt = strtolower(sanitize_email(tsvp_post('kontakt')));
    if (!is_email($adresse) || ($antwort !== '' && !is_email($antwort)) || ($kontakt !== '' && !is_email($kontakt))) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'email']);
    }
    update_option('tsvp_mail_einstellungen', [
        'name'    => mb_substr(sanitize_text_field(tsvp_post('name')), 0, 80),
        'adresse' => $adresse,
        'antwort' => $antwort,
        'kontakt' => $kontakt,
    ], false);
    if (tsvp_post('test') && $u->email) {
        $ok = tsvp_mail($u->email, 'Test des Absenders', [
            'titel' => 'Test des Absenders',
            'name'  => $u->name,
            'text'  => ['diese Mail kommt mit dem neuen Absender des Vereinsportals. Prüfe oben im Postfach, ob Name und Adresse stimmen.'],
            'ton'   => 'ok',
        ]);
        tsvp_redirect($zurueck + ['tsvp_msg' => $ok ? 'mail_test_ok' : 'mail_fehler']);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => 'gespeichert']);
}

/** Vorstand: individuelle Lizenz anlegen oder ändern. */
function tsvp_action_lizenz_eigene_speichern($u)
{
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = ['bereich' => 'verwaltung', 'tab' => 'lizenzen'];
    $label = mb_substr(sanitize_text_field(tsvp_post('label')), 0, 80);
    $satz  = max(0, tsvp_parse_amount(tsvp_post('satz')));
    $abt   = absint(tsvp_post('abteilung_id'));
    $pid   = absint(tsvp_post('benutzer_id'));
    if ($label === '' || $satz <= 0) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    $eigene = (array) get_option('tsvp_lizenzen_eigene', []);
    $key = sanitize_key(tsvp_post('key'));
    if ($key === '' || !isset($eigene[$key])) {
        $key = 'e_' . substr(md5($label . microtime()), 0, 8);
    }
    $eigene[$key] = ['label' => $label, 'satz' => $satz, 'abteilung_id' => $abt, 'benutzer_id' => $pid];
    update_option('tsvp_lizenzen_eigene', $eigene, false);
    tsvp_redirect($zurueck + ['tsvp_msg' => 'gespeichert']);
}

function tsvp_action_lizenz_eigene_loeschen($u)
{
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $eigene = (array) get_option('tsvp_lizenzen_eigene', []);
    unset($eigene[sanitize_key(tsvp_post('key'))]);
    update_option('tsvp_lizenzen_eigene', $eigene, false);
    tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'lizenzen', 'tsvp_msg' => 'geloescht']);
}
