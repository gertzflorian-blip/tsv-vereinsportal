<?php
/**
 * Übungsleiter- und Übungsleiterhelfer-Verträge.
 *
 * Zwei Wege:
 *  - Upload: ein bereits unterschriebener Vertrag (PDF/Foto) wird hinterlegt.
 *  - Online: Abteilungsleitung/Vorstand (oder der Übungsleiter selbst) startet den Vertrag,
 *    der Übungsleiter ergänzt seine Daten und unterschreibt, danach unterschreibt die
 *    Abteilungsleitung (oder der Vorstand) für den Verein → gültig.
 *
 * Status: ul_offen → verein_offen → gueltig (→ beendet, wenn ein neuer Vertrag gültig wird)
 */

if (!defined('ABSPATH')) {
    exit;
}

function tsvp_vertrag_arten()
{
    return ['ul' => 'Übungsleitervertrag', 'helfer' => 'Übungsleiterhelfervertrag'];
}

function tsvp_vertrag_status_labels()
{
    return [
        'ul_offen'     => 'Wartet auf Übungsleiter',
        'verein_offen' => 'Wartet auf Vereinsunterschrift',
        'gueltig'      => 'Gültig',
        'beendet'      => 'Beendet',
    ];
}

/** Vergütungsgruppen für Übungsleiterhelfer (aus dem Helfervertrag). */
function tsvp_helfer_gruppen()
{
    return [
        'A' => ['Gruppe A', 5.00, 'Gruppenhelfer/in ohne Lizenz ab Vollendung des 14. Lebensjahres'],
        'B' => ['Gruppe B', 6.50, 'Gruppenhelfer/in mit einer Lizenz'],
    ];
}

/** Bezeichnungen der Vergütungstabelle im Übungsleitervertrag (Reihenfolge wie im Vertrag). */
function tsvp_vertrag_lizenz_tabelle()
{
    return [
        'u18_ohne'      => 'Keine Lizenz (unter 18-Jährige)',
        'u18_helfer'    => 'Gruppenhelfer mit Lizenz (unter 18-Jährige)',
        'ohne'          => 'Keine Lizenz (ü. 18 Jahre)',
        'c_breiten'     => 'Lizenz C „Breitensport“',
        'c_leistung'    => 'Lizenz C „Leistungssport“',
        'b_breiten'     => 'Lizenz B „Breitensport“',
        'b_leistung'    => 'Lizenz B „Leistungssport“',
        'b_praevention' => 'Lizenz B „Präventionssport“',
        'b_reha'        => 'Lizenz B „Rehabilitationssport“',
        'ortho_herz'    => 'Orthopädie/Herzsport',
        'koronar'       => 'Koronarsport',
        'a'             => 'Lizenz A',
        'arzt'          => 'Ärzte',
    ];
}

function tsvp_selbstauskunft_optionen()
{
    return [
        'allein'      => 'Ich bin ausschließlich für den TSV Much 1913 e.V. tätig.',
        'weitere'     => 'Ich bin für weitere Vereine tätig und überwache selbstständig die in Punkt 5 erwähnte Obergrenze für Einnahmen aus Übungsleitertätigkeit.',
        'selbstaendig'=> 'Ich bin als selbstständige/r Übungsleiter/in tätig und versteuere meine Einnahmen beim Finanzamt.',
    ];
}

/* ------------------------------------------------------------------ */
/* Daten                                                               */
/* ------------------------------------------------------------------ */

function tsvp_get_vertrag($id)
{
    global $wpdb;
    $v = $wpdb->get_row($wpdb->prepare(
        'SELECT v.*, b.name AS person, b.email AS person_email, b.rolle AS person_rolle
         FROM ' . tsvp_t('vertraege') . ' v LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = v.benutzer_id
         WHERE v.id = %d',
        $id
    ));
    if ($v) {
        $v->d = json_decode((string) $v->daten, true) ?: [];
    }
    return $v;
}

/** Alle Verträge einer Person, neueste zuerst. */
function tsvp_vertraege_von($benutzer_id)
{
    global $wpdb;
    return (array) $wpdb->get_results($wpdb->prepare(
        'SELECT * FROM ' . tsvp_t('vertraege') . " WHERE benutzer_id = %d AND status <> 'beendet' ORDER BY created_at DESC",
        $benutzer_id
    ));
}

/** Maßgeblicher Vertrag je Person (gültig vor offen), für Listen – einmal pro Seitenaufruf geladen. */
function tsvp_vertrag_aktuell($benutzer_id)
{
    static $alle = null;
    global $wpdb;
    if ($alle === null) {
        $alle = [];
        $rang = ['gueltig' => 3, 'verein_offen' => 2, 'ul_offen' => 1];
        foreach ((array) $wpdb->get_results('SELECT id, benutzer_id, art, status, gueltig_bis FROM ' . tsvp_t('vertraege') . " WHERE status <> 'beendet'") as $v) {
            $b = (int) $v->benutzer_id;
            if (!isset($alle[$b]) || ($rang[$v->status] ?? 0) > ($rang[$alle[$b]->status] ?? 0)) {
                $alle[$b] = $v;
            }
        }
    }
    return $alle[(int) $benutzer_id] ?? null;
}

/** Abteilung für einen neuen Vertrag – beim Vorstand die (erste) Abteilung, in der er Übungsleitung ist. */
function tsvp_vertrag_abteilung($person)
{
    if ((int) $person->abteilung_id) {
        return (int) $person->abteilung_id;
    }
    foreach (tsvp_funktionen($person->id) as $f) {
        if ((int) $f->ul) {
            return (int) $f->abteilung_id;
        }
    }
    return 0;
}

/** Braucht diese Rolle einen Übungsleitervertrag? */
function tsvp_braucht_vertrag($rolle)
{
    return is_object($rolle) ? tsvp_uebt($rolle) : in_array($rolle, ['uebungsleiter', 'al_ul'], true);
}

/* ------------------------------------------------------------------ */
/* Persönlicher Link (ohne Anmeldung)                                  */
/* ------------------------------------------------------------------ */

const TSVP_VERTRAG_LINK_TAGE = 30;

/** Übungsleiterfreibetrag nach § 3 Nr. 26 EStG (seit 1.1.2026) – steht so in allen Verträgen. */
const TSVP_UL_FREIBETRAG = '3.300 €';

/** Neuen persönlichen Link für einen Vertrag erzeugen (alter Link wird ungültig). */
function tsvp_vertrag_token_neu($id)
{
    global $wpdb;
    $token = bin2hex(random_bytes(24));
    $wpdb->update(tsvp_t('vertraege'), [
        'token_hash' => hash('sha256', $token),
        'token_bis'  => gmdate('Y-m-d H:i:s', time() + TSVP_VERTRAG_LINK_TAGE * DAY_IN_SECONDS),
    ], ['id' => $id]);
    return $token;
}

/** Vertrag zu einem Link: zum Ausfüllen (offen) oder – nach Abschluss – zum Ansehen (gültig). */
function tsvp_vertrag_by_token($token)
{
    global $wpdb;
    if (!preg_match('/^[a-f0-9]{48}$/', (string) $token)) {
        return null;
    }
    $id = (int) $wpdb->get_var($wpdb->prepare(
        'SELECT id FROM ' . tsvp_t('vertraege') . " WHERE token_hash = %s AND status IN ('ul_offen','gueltig') AND token_bis > %s",
        hash('sha256', $token),
        gmdate('Y-m-d H:i:s')
    ));
    return $id ? tsvp_get_vertrag($id) : null;
}

function tsvp_vertrag_link_url($token)
{
    return tsvp_page_url(['vertrag' => $token]);
}

/** Mail an den Übungsleiter mit dem persönlichen Link. */
function tsvp_vertrag_link_mail($v, $person, $von_name)
{
    $token = tsvp_vertrag_token_neu($v->id);
    $art   = tsvp_vertrag_arten()[$v->art];
    $d     = is_array($v->d ?? null) ? $v->d : (json_decode((string) $v->daten, true) ?: []);
    return tsvp_mail($person->email, 'Dein ' . $art . ' ist bereit', [
        'titel'   => 'Dein ' . $art . ' ist bereit',
        'name'    => $person->name,
        'text'    => [
            $von_name . ' hat deinen ' . $art . ' vorbereitet.',
            'Bitte ergänze deine Angaben und unterschreibe den Vertrag online – das dauert nur ein paar Minuten und du brauchst dafür keinen Zugang zum Vereinsportal. Danach unterschreibt die Abteilungsleitung für den Verein.',
        ],
        'fakten'  => ['Abteilung' => tsvp_abteilung_name($v->abteilung_id), 'Tätigkeit' => $d['bezeichnung'] ?? ''],
        'button'  => ['Vertrag ausfüllen & unterschreiben', tsvp_vertrag_link_url($token)],
        'hinweis' => 'Der Link ist persönlich und ' . TSVP_VERTRAG_LINK_TAGE . ' Tage gültig – bitte nicht weitergeben. Bei minderjährigen Übungsleiter/innen unterschreibt ein gesetzlicher Vertreter.',
    ]);
}

/* ------------------------------------------------------------------ */
/* Rechte                                                              */
/* ------------------------------------------------------------------ */

function tsvp_kann_vertrag_sehen($u, $v)
{
    if (!$u || !$v) {
        return false;
    }
    if ((int) $v->benutzer_id === (int) $u->id || tsvp_is_vorstand($u)) {
        return true;
    }
    return tsvp_is_al($u) && (int) $u->abteilung_id && (int) $u->abteilung_id === (int) $v->abteilung_id;
}

/** Verträge anlegen, hochladen, löschen: wer die Person bearbeiten darf (nicht für sich selbst – außer Starten). */
function tsvp_kann_vertrag_verwalten($u, $person)
{
    return $person && tsvp_kann_person_bearbeiten($u, $person) && (int) $person->id !== (int) $u->id;
}

/** Für den Verein unterschreiben: Abteilungsleitung der Abteilung oder Vorstand – nie den eigenen Vertrag. */
function tsvp_kann_vertrag_verein($u, $v)
{
    if (!$u || !$v || $v->status !== 'verein_offen' || (int) $v->benutzer_id === (int) $u->id) {
        return false;
    }
    if (tsvp_is_vorstand($u)) {
        return true;
    }
    return tsvp_is_al($u) && (int) $u->abteilung_id && (int) $u->abteilung_id === (int) $v->abteilung_id;
}

/* ------------------------------------------------------------------ */
/* Aktionen                                                            */
/* ------------------------------------------------------------------ */

/** Online-Vertrag starten – durch Verwaltung (für eine Person) oder durch den Übungsleiter selbst. */
function tsvp_action_vertrag_start($u)
{
    global $wpdb;
    $pid    = absint(tsvp_post('benutzer_id')) ?: (int) $u->id;
    $person = tsvp_get_benutzer($pid);
    $selbst = $person && (int) $person->id === (int) $u->id;
    if (!$person || (!$selbst && !tsvp_kann_vertrag_verwalten($u, $person))) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = $selbst ? ['bereich' => 'konto'] : ['bereich' => 'verwaltung', 'person' => $pid];
    if (tsvp_vertrag_aktiv(tsvp_vertraege_von($pid))) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_vorhanden']);
    }

    $art = tsvp_post('art') === 'helfer' ? 'helfer' : 'ul';
    $d   = [
        'bezeichnung' => mb_substr(sanitize_text_field(tsvp_post('bezeichnung')), 0, 160),
    ];
    if ($art === 'ul') {
        $lizenz = sanitize_key(tsvp_post('lizenz'));
        $d['lizenz'] = isset(tsvp_vertrag_lizenz_tabelle()[$lizenz]) ? $lizenz : (string) $person->lizenz;
    } else {
        $gruppe = strtoupper(sanitize_key(tsvp_post('gruppe')));
        $d['gruppe']        = isset(tsvp_helfer_gruppen()[$gruppe]) ? $gruppe : 'A';
        $bis                = sanitize_text_field(tsvp_post('zunaechst_bis'));
        $d['zunaechst_bis'] = tsvp_ist_datum($bis) ? $bis : '';
    }
    if ($d['bezeichnung'] === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_bezeichnung']);
    }

    // Offene, noch nicht unterschriebene Verträge ersetzen
    $wpdb->query($wpdb->prepare('DELETE FROM ' . tsvp_t('vertraege') . " WHERE benutzer_id = %d AND status = 'ul_offen'", $pid));
    $wpdb->insert(tsvp_t('vertraege'), [
        'benutzer_id'  => $pid,
        'abteilung_id' => tsvp_vertrag_abteilung($person),
        'art'          => $art,
        'quelle'       => 'online',
        'status'       => 'ul_offen',
        'daten'        => wp_json_encode($d),
        'erstellt_von' => $u->id,
        'created_at'   => tsvp_now(),
    ]);
    $id = (int) $wpdb->insert_id;

    if ($selbst) {
        tsvp_redirect(['bereich' => 'vertrag', 'id' => $id]);
    }
    $ok = tsvp_vertrag_link_mail(tsvp_get_vertrag($id), $person, $u->name);
    tsvp_redirect($zurueck + ['tsvp_msg' => $ok ? 'vertrag_gestartet' : 'mail_fehler']);
}

/** Der Übungsleiter ergänzt seine Daten und unterschreibt (angemeldet im Portal). */
function tsvp_action_vertrag_ul($u)
{
    $id = absint(tsvp_post('id'));
    $v  = tsvp_get_vertrag($id);
    if (!$v || (int) $v->benutzer_id !== (int) $u->id || $v->status !== 'ul_offen') {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    tsvp_vertrag_ul_speichern($v, $u, ['bereich' => 'vertrag', 'id' => $id], ['bereich' => 'vertrag', 'id' => $id]);
}

/** Dasselbe über den persönlichen Link aus der E-Mail – ohne Anmeldung. */
function tsvp_action_vertrag_link()
{
    $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
    $v     = tsvp_vertrag_by_token($token);
    if (!$v || $v->status !== 'ul_offen') {
        tsvp_redirect(['vertrag' => 'ungueltig']);
    }
    $person = tsvp_get_benutzer($v->benutzer_id);
    if (!$person) {
        tsvp_redirect(['vertrag' => 'ungueltig']);
    }
    tsvp_vertrag_ul_speichern($v, $person, ['vertrag' => $token], ['vertrag_fertig' => 1]);
}

function tsvp_vertrag_ul_speichern($v, $u, $zurueck, $fertig)
{
    global $wpdb;
    $id = (int) $v->id;
    $d  = $v->d;
    foreach (['nachname', 'vorname', 'strasse', 'ort', 'telefon', 'email'] as $f) {
        $d[$f] = mb_substr(sanitize_text_field(tsvp_post($f)), 0, 160);
    }
    $d['geburtsdatum'] = sanitize_text_field(tsvp_post('geburtsdatum'));
    $d['bezeichnung']  = mb_substr(sanitize_text_field(tsvp_post('bezeichnung', $d['bezeichnung'] ?? '')), 0, 160) ?: ($d['bezeichnung'] ?? '');

    if ($v->art === 'ul') {
        $lizenz = sanitize_key(tsvp_post('lizenz'));
        if (isset(tsvp_vertrag_lizenz_tabelle()[$lizenz])) {
            $d['lizenz'] = $lizenz;
        }
        $sa = sanitize_key(tsvp_post('selbstauskunft'));
        $d['selbstauskunft'] = isset(tsvp_selbstauskunft_optionen()[$sa]) ? $sa : '';
        $d['finanzamt']      = $d['selbstauskunft'] === 'selbstaendig' ? mb_substr(sanitize_text_field(tsvp_post('finanzamt')), 0, 120) : '';
        $d['steuernummer']   = $d['selbstauskunft'] === 'selbstaendig' ? mb_substr(sanitize_text_field(tsvp_post('steuernummer')), 0, 40) : '';
        $d['bemerkungen']    = mb_substr(sanitize_textarea_field(tsvp_post('bemerkungen')), 0, 1000);
        if ($d['selbstauskunft'] === '' || ($d['selbstauskunft'] === 'selbstaendig' && ($d['finanzamt'] === '' || $d['steuernummer'] === ''))) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_selbstauskunft']);
        }
        if (empty($d['lizenz'])) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_lizenz']);
        }
    } else {
        $gruppe = strtoupper(sanitize_key(tsvp_post('gruppe')));
        if (isset(tsvp_helfer_gruppen()[$gruppe])) {
            $d['gruppe'] = $gruppe;
        }
    }
    $d['unterzeichner']  = tsvp_post('unterzeichner') === 'vertreter' ? 'vertreter' : 'selbst';
    $d['vertreter_name'] = $d['unterzeichner'] === 'vertreter' ? mb_substr(sanitize_text_field(tsvp_post('vertreter_name')), 0, 120) : '';

    if ($d['nachname'] === '' || $d['vorname'] === '' || $d['strasse'] === '' || $d['ort'] === '' || !tsvp_ist_datum($d['geburtsdatum']) || !is_email($d['email'])) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_daten']);
    }
    if ($d['unterzeichner'] === 'vertreter' && $d['vertreter_name'] === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_vertreter']);
    }
    $sig = tsvp_sig_aus_post();
    if ($sig === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'unterschrift']);
    }

    // Helfer: endet spätestens mit Erreichen der Volljährigkeit
    $bis = null;
    if ($v->art === 'helfer') {
        $bis = DateTime::createFromFormat('!Y-m-d', $d['geburtsdatum'])->modify('+18 years')->format('Y-m-d');
    }

    $wpdb->update(tsvp_t('vertraege'), [
        'daten'           => wp_json_encode($d),
        'status'          => 'verein_offen',
        'unterschrift_ul' => $sig,
        'ul_am'           => tsvp_now(),
        'gueltig_bis'     => $bis,
        'token_hash'      => '',
        'token_bis'       => null,
    ], ['id' => $id]);

    tsvp_vertrag_verein_mails(tsvp_get_vertrag($id), $u->id);
    tsvp_redirect($fertig + ['tsvp_msg' => 'vertrag_unterschrieben']);
}

/** Abteilungsleitung bzw. Vorstand unterschreibt für den Verein → Vertrag gültig. */
function tsvp_action_vertrag_verein($u)
{
    global $wpdb;
    $id = absint(tsvp_post('id'));
    $v  = tsvp_get_vertrag($id);
    if (!tsvp_kann_vertrag_verein($u, $v)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = ['bereich' => 'vertrag', 'id' => $id];
    $sig     = tsvp_sig_aus_post();
    if ($sig === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'unterschrift']);
    }
    tsvp_vertrag_verein_unterschreiben($v, $u, $sig);
    tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_gueltig']);
}

/** Für den Verein unterschreiben: Vertrag gültig, Vergütung übernehmen, Person informieren. */
function tsvp_vertrag_verein_unterschreiben($v, $u, $sig)
{
    global $wpdb;
    $id      = (int) $v->id;
    $zurueck = ['bereich' => 'vertrag', 'id' => $id];
    $wpdb->update(tsvp_t('vertraege'), [
        'status'              => 'gueltig',
        'unterschrift_verein' => $sig,
        'verein_von'          => $u->id,
        'verein_am'           => tsvp_now(),
    ], ['id' => $id]);
    tsvp_vertrag_alte_beenden($v->benutzer_id, $id);

    // Vergütung aus dem Übungsleitervertrag in die Person übernehmen
    if ($v->art === 'ul' && !empty($v->d['lizenz']) && isset(tsvp_lizenzen()[$v->d['lizenz']])) {
        $wpdb->update(tsvp_t('benutzer'), ['lizenz' => $v->d['lizenz'], 'stundensatz' => tsvp_lizenzen()[$v->d['lizenz']][1]], ['id' => $v->benutzer_id]);
    }

    // Ohne Portalzugang: persönlicher Link zum Ansehen/Ausdrucken des fertigen Vertrags
    $person = tsvp_get_benutzer($v->benutzer_id);
    $ansehen = tsvp_page_url($zurueck);
    if ($person && (string) $person->pass_hash === '' && !(int) $person->wp_user_id) {
        $ansehen = tsvp_vertrag_link_url(tsvp_vertrag_token_neu($v->id));
    }
    tsvp_mail($v->person_email, 'Dein Vertrag ist gültig', [
        'titel'  => 'Dein Vertrag ist unterschrieben',
        'name'   => $v->person,
        'text'   => ['dein ' . tsvp_vertrag_arten()[$v->art] . ' wurde von ' . $u->name . ' für den TSV Much 1913 e.V. unterschrieben und ist damit gültig. Schön, dass du dabei bist!',
                     'Über den Button kannst du den Vertrag ansehen, ausdrucken oder als PDF speichern.'],
        'fakten' => ['Abteilung' => tsvp_abteilung_name($v->abteilung_id), 'Tätigkeit' => $v->d['bezeichnung'] ?? '', 'Vergütung' => tsvp_vertrag_verguetung_text($v->art, $v->d)],
        'button' => ['Vertrag ansehen', $ansehen],
        'ton'    => 'ok',
    ]);
}

/* ------------------------------------------------------------------ */
/* Persönlicher Link für die Vereinsunterschrift                       */
/* ------------------------------------------------------------------ */

/**
 * Mail(s) „Vertrag zur Unterschrift“ an die Abteilungsleitung (sonst Vorstand), jeweils mit persönlichem Link.
 * $erinnerung: als Erinnerung formulieren. Liefert die Anzahl verschickter Mails.
 */
function tsvp_vertrag_verein_mails($v, $exclude_id, $erinnerung = false, $von = '')
{
    $d = $v->d;
    $ul = trim(($d['vorname'] ?? '') . ' ' . ($d['nachname'] ?? '')) ?: $v->person;
    $tage = $v->ul_am ? (int) floor((time() - strtotime($v->ul_am . ' UTC')) / DAY_IN_SECONDS) : 0;
    $n = 0;
    foreach (tsvp_vertrag_verein_empfaenger($v, $exclude_id) as $an) {
        $token = tsvp_vertrag_verein_link_neu($v->id, $an->id);
        $fakten = [
            'Übungsleiter/in' => $ul,
            'Abteilung'       => tsvp_abteilung_name($v->abteilung_id),
            'Tätigkeit'       => $d['bezeichnung'] ?? '',
            'Vergütung'       => tsvp_vertrag_verguetung_text($v->art, $d),
        ];
        if ($erinnerung && $von !== '') {
            $fakten['Erinnert von'] = $von;
        }
        $ok = tsvp_mail($an->email, ($erinnerung ? 'Erinnerung: ' : '') . 'Vertrag zur Unterschrift: ' . $ul, [
            'titel'   => $erinnerung ? 'Vertrag wartet auf deine Unterschrift' : 'Vertrag zur Unterschrift',
            'name'    => $an->name,
            'text'    => [$erinnerung
                ? 'der ' . tsvp_vertrag_arten()[$v->art] . ' von ' . $ul . ' wartet' . ($tage > 1 ? ' seit ' . $tage . ' Tagen' : '') . ' noch auf die Unterschrift für den Verein. Erst danach ist er gültig.'
                : $ul . ' hat den ' . tsvp_vertrag_arten()[$v->art] . ' ausgefüllt und unterschrieben. Bitte prüfe die Angaben und unterschreibe für den Verein – damit wird der Vertrag gültig.'],
            'fakten'  => $fakten,
            'button'  => ['Vertrag prüfen & unterschreiben', $token !== '' ? tsvp_page_url(['vertrag_verein' => $token]) : tsvp_page_url(['bereich' => 'vertrag', 'id' => $v->id])],
            'hinweis' => 'Der Button ist dein persönlicher Link: Er öffnet nur diesen Vertrag, funktioniert ohne Anmeldung, ist ' . TSVP_VERTRAG_LINK_TAGE . ' Tage gültig und kann einmal zum Unterschreiben benutzt werden. Bitte nicht weiterleiten.',
            'ton'     => $erinnerung ? 'warn' : 'info',
        ]);
        $n += $ok ? 1 : 0;
    }
    return $n;
}

/** Vorstand oder die Person selbst erinnert die Abteilungsleitung an die Vereinsunterschrift. */
function tsvp_action_vertrag_erinnern($u)
{
    global $wpdb;
    $id = absint(tsvp_post('id'));
    $v  = tsvp_get_vertrag($id);
    $zurueck = ['bereich' => 'vertrag', 'id' => $id];
    if (!$v || $v->status !== 'verein_offen' || !(tsvp_is_vorstand($u) || (int) $v->benutzer_id === (int) $u->id)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $n = tsvp_vertrag_verein_mails($v, $v->benutzer_id, true, $u->name);
    if ($n) {
        $d = $v->d;
        $d['_erinnert'][] = ['von' => $u->name, 'am' => tsvp_now()];
        $wpdb->update(tsvp_t('vertraege'), ['daten' => wp_json_encode($d)], ['id' => $id]);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => $n ? 'vertrag_erinnert' : 'vertrag_erinnert_niemand']);
}

/** Kurztext, wer für den Verein unterschreiben soll – z. B. „Anna Beispiel (Abteilungsleitung)“ oder „den Vorstand“. */
function tsvp_vertrag_unterzeichner_text($v, $u = null)
{
    global $wpdb;
    $leute = [];
    if ($v->abteilung_id) {
        $leute = $wpdb->get_results($wpdb->prepare(
            'SELECT id, name FROM ' . tsvp_t('benutzer') . ' WHERE aktiv = 1 AND id <> %d AND ' . tsvp_sql_al_in($v->abteilung_id),
            (int) $v->benutzer_id
        ));
    }
    if (!$leute) {
        return 'den Vorstand';
    }
    $namen = array_map(function ($p) use ($u) { return $u && (int) $p->id === (int) $u->id ? 'dich' : $p->name; }, (array) $leute);
    return implode(' oder ', $namen) . ' (Abteilungsleitung)' . ($u && tsvp_is_vorstand($u) && !in_array('dich', $namen, true) ? ' oder den Vorstand' : '');
}

/** Wer für den Verein unterschreiben soll: aktive Abteilungsleitung der Abteilung, sonst der Vorstand. */
function tsvp_vertrag_verein_empfaenger($v, $exclude_id)
{
    global $wpdb;
    $ben = tsvp_t('benutzer');
    $leute = [];
    if ($v->abteilung_id) {
        $leute = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $ben WHERE aktiv = 1 AND id <> %d AND " . tsvp_sql_al_in($v->abteilung_id),
            (int) $exclude_id
        ));
    }
    if (!$leute) {
        $leute = $wpdb->get_results($wpdb->prepare("SELECT * FROM $ben WHERE aktiv = 1 AND funktionskonto = 0 AND rolle = 'vorstand' AND id <> %d", (int) $exclude_id));
    }
    return array_values(array_filter((array) $leute, function ($p) { return is_email($p->email); }));
}

/** Neuen Link für eine Person anlegen; gilt nur für diesen Vertrag und nur für sie. */
function tsvp_vertrag_verein_link_neu($vertrag_id, $benutzer_id)
{
    global $wpdb;
    $links = json_decode((string) $wpdb->get_var($wpdb->prepare('SELECT verein_links FROM ' . tsvp_t('vertraege') . ' WHERE id = %d', $vertrag_id)), true);
    $links = is_array($links) ? array_filter($links, function ($l) { return (int) ($l['bis'] ?? 0) > time(); }) : [];
    $token = bin2hex(random_bytes(24));
    $links[hash('sha256', $token)] = ['b' => (int) $benutzer_id, 'bis' => time() + TSVP_VERTRAG_LINK_TAGE * DAY_IN_SECONDS];
    $ok = $wpdb->update(tsvp_t('vertraege'), ['verein_links' => wp_json_encode($links)], ['id' => (int) $vertrag_id]);
    return $ok === false ? '' : $token;
}

/** [Vertrag, unterschreibende Person] zu einem gültigen Link – sonst null. */
function tsvp_vertrag_by_verein_token($token)
{
    global $wpdb;
    if (!preg_match('/^[a-f0-9]{48}$/', (string) $token)) {
        return null;
    }
    $h   = hash('sha256', $token);
    $ids = $wpdb->get_col($wpdb->prepare(
        'SELECT id FROM ' . tsvp_t('vertraege') . " WHERE status = 'verein_offen' AND verein_links LIKE %s",
        '%' . $wpdb->esc_like($h) . '%'
    ));
    foreach ((array) $ids as $id) {
        $v = tsvp_get_vertrag((int) $id);
        $links = $v ? json_decode((string) $v->verein_links, true) : null;
        $l = is_array($links) ? ($links[$h] ?? null) : null;
        if (!$l || (int) ($l['bis'] ?? 0) <= time()) {
            continue;
        }
        $wer = tsvp_get_benutzer((int) $l['b']);
        if ($wer && (int) $wer->aktiv && tsvp_kann_vertrag_verein($wer, $v)) {
            return [$v, $wer];
        }
    }
    return null;
}

/** Unterschrift über den persönlichen Link – ohne Anmeldung. */
function tsvp_action_vertrag_verein_link()
{
    global $wpdb;
    $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
    $x = tsvp_vertrag_by_verein_token($token);
    if (!$x) {
        tsvp_redirect(['vertrag_verein' => 'ungueltig']);
    }
    list($v, $wer) = $x;
    $sig = tsvp_sig_aus_post();
    if ($sig === '') {
        tsvp_redirect(['vertrag_verein' => $token, 'tsvp_msg' => 'unterschrift']);
    }
    tsvp_vertrag_verein_unterschreiben($v, $wer, $sig);
    $wpdb->update(tsvp_t('vertraege'), ['verein_links' => ''], ['id' => (int) $v->id]);   // alle Links verbraucht
    tsvp_redirect(['vertrag_verein_fertig' => 1]);
}

/** Öffentliche Seite zum persönlichen Unterschrifts-Link. */
function tsvp_view_vertrag_verein_link()
{
    echo '<div class="tsvp-linkseite">';
    echo '<div class="tsvp-auth__brand tsvp-linkseite__brand"><img class="tsvp-logo" src="' . esc_url(TSVP_URL . 'assets/logo.png') . '" alt="TSV Much" width="47" height="64"><div><strong>Vereinsportal</strong><span>' . esc_html(get_bloginfo('name')) . '</span></div></div>';
    if (isset($_GET['vertrag_verein_fertig'])) {
        echo '<div class="tsvp-card tsvp-linkseite__fertig"><h2>Vielen Dank!</h2>'
            . '<p>Du hast den Vertrag für den Verein unterschrieben – er ist jetzt gültig. Die Übungsleitung bekommt eine E-Mail.</p>'
            . '<p class="tsvp-muted">Du kannst dieses Fenster jetzt schließen.</p></div></div>';
        return;
    }
    $token = sanitize_text_field(wp_unslash($_GET['vertrag_verein']));
    $x = tsvp_vertrag_by_verein_token($token);
    if (!$x) {
        echo '<div class="tsvp-card tsvp-linkseite__fertig"><h2>Link nicht mehr gültig</h2>'
            . '<p>Dieser Link ist abgelaufen oder der Vertrag wurde bereits für den Verein unterschrieben.</p>'
            . '<p class="tsvp-muted">Du kannst den Vertrag auch nach der Anmeldung im Vereinsportal öffnen.</p></div></div>';
        return;
    }
    tsvp_notice();
    $x[1]->per_link = true;
    tsvp_view_vertrag($x[1], (int) $x[0]->id, '', $token);
    echo '</div>';
}

/** Link zum Ausfüllen erneut senden (z. B. abgelaufen oder Mail nicht angekommen). */
function tsvp_action_vertrag_erneut($u)
{
    $v      = tsvp_get_vertrag(absint(tsvp_post('id')));
    $person = $v ? tsvp_get_benutzer($v->benutzer_id) : null;
    if (!$v || $v->status !== 'ul_offen' || !tsvp_kann_vertrag_verwalten($u, $person)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $ok = tsvp_vertrag_link_mail($v, $person, $u->name);
    tsvp_redirect(['bereich' => 'verwaltung', 'person' => $person->id, 'tsvp_msg' => $ok ? 'vertrag_gestartet' : 'mail_fehler']);
}

/** Bereits unterschriebenen Vertrag (PDF/Foto) hinterlegen. */
function tsvp_action_vertrag_hochladen($u)
{
    global $wpdb;
    $pid    = absint(tsvp_post('benutzer_id'));
    $person = tsvp_get_benutzer($pid);
    if (!tsvp_kann_vertrag_verwalten($u, $person)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = ['bereich' => 'verwaltung', 'person' => $pid];
    if (tsvp_vertrag_aktiv(tsvp_vertraege_von($pid))) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_vorhanden']);
    }
    $bis     = sanitize_text_field(tsvp_post('gueltig_bis'));
    if ($bis !== '' && !tsvp_ist_datum($bis)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'datum']);
    }
    $datei = tsvp_store_upload($_FILES['vertrag_datei'] ?? null);
    if (!$datei) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'upload']);
    }
    $wpdb->insert(tsvp_t('vertraege'), [
        'benutzer_id'  => $pid,
        'abteilung_id' => tsvp_vertrag_abteilung($person),
        'art'          => tsvp_post('art') === 'helfer' ? 'helfer' : 'ul',
        'quelle'       => 'upload',
        'status'       => 'gueltig',
        'daten'        => wp_json_encode([]),
        'datei'        => $datei['datei'],
        'dateiname'    => $datei['name'],
        'gueltig_bis'  => $bis !== '' ? $bis : null,
        'verein_von'   => $u->id,
        'verein_am'    => tsvp_now(),
        'erstellt_von' => $u->id,
        'created_at'   => tsvp_now(),
    ]);
    tsvp_vertrag_alte_beenden($pid, (int) $wpdb->insert_id);
    tsvp_redirect($zurueck + ['tsvp_msg' => 'vertrag_hochgeladen']);
}

function tsvp_action_vertrag_loeschen($u)
{
    global $wpdb;
    $v      = tsvp_get_vertrag(absint(tsvp_post('id')));
    $person = $v ? tsvp_get_benutzer($v->benutzer_id) : null;
    if (!$v || !tsvp_kann_vertrag_verwalten($u, $person)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    if ($v->datei) {
        tsvp_delete_file($v->datei);
    }
    $wpdb->delete(tsvp_t('vertraege'), ['id' => $v->id]);
    tsvp_redirect(['bereich' => 'verwaltung', 'person' => $v->benutzer_id, 'tsvp_msg' => 'geloescht']);
}

/** Ein neuer gültiger Vertrag ersetzt die bisherigen. */
function tsvp_vertrag_alte_beenden($benutzer_id, $ausser_id)
{
    global $wpdb;
    $wpdb->query($wpdb->prepare(
        'UPDATE ' . tsvp_t('vertraege') . " SET status = 'beendet' WHERE benutzer_id = %d AND id <> %d AND status = 'gueltig'",
        $benutzer_id,
        $ausser_id
    ));
}

function tsvp_vertrag_verguetung_text($art, $d)
{
    if ($art === 'helfer') {
        $g = tsvp_helfer_gruppen()[$d['gruppe'] ?? ''] ?? null;
        return $g ? $g[0] . ' – ' . tsvp_money($g[1]) . ' je Stunde' : '';
    }
    $l = tsvp_lizenzen()[$d['lizenz'] ?? ''] ?? null;
    return $l ? (tsvp_vertrag_lizenz_tabelle()[$d['lizenz']] ?? $l[0]) . ' – ' . tsvp_money($l[1]) . ' je Stunde' : '';
}

/** Hinweis für Listen: [badge-klasse, text] oder null. */
function tsvp_vertrag_hinweis($p)
{
    if (!tsvp_braucht_vertrag($p)) {
        return null;
    }
    $v = tsvp_vertrag_aktuell($p->id);
    if (!$v) {
        return ['abgelehnt', 'Vertrag fehlt'];
    }
    if ($v->status !== 'gueltig') {
        return ['eingereicht', 'Vertrag in Arbeit'];
    }
    if ($v->gueltig_bis) {
        $heute = current_time('Y-m-d');
        if ($v->gueltig_bis < $heute) {
            return ['abgelehnt', 'Vertrag abgelaufen'];
        }
        if ($v->gueltig_bis <= date('Y-m-d', strtotime($heute . ' +60 days'))) {
            return ['eingereicht', 'Vertrag bis ' . tsvp_datum($v->gueltig_bis)];
        }
    }
    return null;
}

/* ------------------------------------------------------------------ */
/* Ansichten                                                           */
/* ------------------------------------------------------------------ */

/** Abschnitt „Vertrag“ im Personenformular (für Abteilungsleitung/Vorstand). */
/** Laufender Vertrag (offen oder gültig und nicht abgelaufen)? Dann keinen weiteren anbieten. */
function tsvp_vertrag_aktiv($liste)
{
    $heute = current_time('Y-m-d');
    foreach ((array) $liste as $v) {
        if (in_array($v->status, ['ul_offen', 'verein_offen'], true)) {
            return $v;
        }
        if ($v->status === 'gueltig' && (empty($v->gueltig_bis) || $v->gueltig_bis >= $heute)) {
            return $v;
        }
    }
    return null;
}

function tsvp_view_person_vertrag($u, $p)
{
    if (!$p || !tsvp_kann_vertrag_verwalten($u, $p)) {
        return;
    }
    $liste  = tsvp_vertraege_von($p->id);
    $status = tsvp_vertrag_status_labels();
    $badge  = ['ul_offen' => 'eingereicht', 'verein_offen' => 'pruefung_al', 'gueltig' => 'freigegeben'];
    ?>
    <section class="tsvp-card tsvp-vertragbox">
        <h3 class="tsvp-sec">Übungsleitervertrag</h3>
        <?php if (!$liste) : ?>
            <p class="tsvp-muted">Für <?php echo esc_html($p->name); ?> ist noch kein Vertrag hinterlegt.</p>
        <?php else : ?>
            <ul class="tsvp-list">
                <?php foreach ($liste as $v) :
                    $link = $v->quelle === 'upload'
                        ? esc_url(add_query_arg(['tsvp_datei' => 'vertrag', 'id' => $v->id], tsvp_page_url()))
                        : tsvp_link(['bereich' => 'vertrag', 'id' => $v->id]); ?>
                    <li class="tsvp-vertragzeile">
                        <a href="<?php echo $link; ?>"<?php echo $v->quelle === 'upload' ? ' target="_blank" rel="noopener"' : ''; ?>>
                            <span class="tsvp-list__main"><strong><?php echo esc_html(tsvp_vertrag_arten()[$v->art]); ?></strong>
                                <small><?php echo esc_html(($v->quelle === 'upload' ? 'Hochgeladen: ' . $v->dateiname : 'Online') . ' · ' . tsvp_datum_utc($v->created_at)
                                    . ($v->gueltig_bis ? ' · gültig bis ' . tsvp_datum($v->gueltig_bis) : '')); ?></small></span>
                            <span class="tsvp-badge tsvp-badge--<?php echo esc_attr($badge[$v->status] ?? 'eingereicht'); ?>"><?php echo esc_html($status[$v->status] ?? $v->status); ?></span>
                        </a>
                        <?php if ($v->status === 'ul_offen') : ?>
                            <form method="post" class="tsvp-form--inline">
                                <?php tsvp_form_fields('vertrag_erneut'); ?>
                                <input type="hidden" name="id" value="<?php echo (int) $v->id; ?>">
                                <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" title="Link zum Ausfüllen erneut per E-Mail senden">Erneut senden</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" class="tsvp-form--inline" onsubmit="return confirm('Diesen Vertrag wirklich löschen?');">
                            <?php tsvp_form_fields('vertrag_loeschen'); ?>
                            <input type="hidden" name="id" value="<?php echo (int) $v->id; ?>">
                            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" title="Vertrag löschen">Löschen</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (tsvp_vertrag_aktiv($liste)) : ?>
            <p class="tsvp-muted tsvp-small">Es gibt einen laufenden Vertrag – ein weiterer kann erst abgeschlossen werden, wenn dieser gelöscht oder abgelaufen ist.</p>
        <?php else : ?>
        <div class="tsvp-vertragwege">
            <details class="tsvp-vertragweg">
                <summary>Vertrag online abschließen</summary>
                <form method="post" class="tsvp-form">
                    <?php tsvp_form_fields('vertrag_start'); ?>
                    <input type="hidden" name="benutzer_id" value="<?php echo (int) $p->id; ?>">
                    <?php tsvp_vertrag_start_felder($p); ?>
                    <p class="tsvp-muted"><?php echo esc_html($p->name); ?> bekommt eine E-Mail mit einem persönlichen Link, ergänzt die eigenen Daten und unterschreibt – dafür ist kein Zugang zum Portal nötig. Danach unterschreibt die Abteilungsleitung für den Verein.</p>
                    <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Vertrag an <?php echo esc_html($p->name); ?> senden</button></div>
                </form>
            </details>
            <details class="tsvp-vertragweg">
                <summary>Unterschriebenen Vertrag hochladen</summary>
                <form method="post" class="tsvp-form" enctype="multipart/form-data">
                    <?php tsvp_form_fields('vertrag_hochladen'); ?>
                    <input type="hidden" name="benutzer_id" value="<?php echo (int) $p->id; ?>">
                    <div class="tsvp-grid">
                        <label>Art<select name="art"><?php foreach (tsvp_vertrag_arten() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label>
                        <label>Gültig bis <small>nur wenn befristet, z. B. Helfer bis 18 – sonst leer lassen (verlängert sich automatisch)</small><input type="date" name="gueltig_bis"></label>
                    </div>
                    <label>Datei (PDF oder Foto)<input type="file" name="vertrag_datei" accept=".pdf,image/*" required></label>
                    <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Hochladen</button></div>
                </form>
            </details>
        </div>
        <?php endif; ?>
    </section>
    <?php
}

/** Felder, die der Verein beim Start festlegt (Art, Tätigkeit, Vergütung). */
function tsvp_vertrag_start_felder($p)
{
    ?>
    <div class="tsvp-grid" data-vertrag-start>
        <label>Art des Vertrags<select name="art" data-vertrag-art>
            <?php foreach (tsvp_vertrag_arten() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($l); ?></option><?php endforeach; ?>
        </select></label>
        <label>Tätigkeit / genaue Bezeichnung<input type="text" name="bezeichnung" maxlength="160" required placeholder="z. B. Kinderturnen 6–10 Jahre"></label>
        <label data-vertrag-nur="ul">Qualifikation / Lizenz<select name="lizenz" required>
            <option value="">– bitte wählen –</option>
            <?php foreach (tsvp_vertrag_lizenz_tabelle() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($p->lizenz ?? '', $k); ?>><?php echo esc_html($l . ' – ' . tsvp_money(tsvp_lizenzen()[$k][1] ?? 0)); ?></option><?php endforeach; ?>
        </select></label>
        <label data-vertrag-nur="helfer" hidden>Vergütungsgruppe<select name="gruppe">
            <?php foreach (tsvp_helfer_gruppen() as $k => $g) : ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($g[0] . ' – ' . tsvp_money($g[1]) . ' (' . $g[2] . ')'); ?></option><?php endforeach; ?>
        </select></label>
        <label data-vertrag-nur="helfer" hidden>Gilt zunächst bis<input type="date" name="zunaechst_bis"></label>
    </div>
    <?php
}

/** „Mein Vertrag“ auf der Kontoseite. */
function tsvp_view_konto_vertrag($u)
{
    if (!tsvp_braucht_vertrag($u) || !empty($u->ansicht)) {
        return;
    }
    $liste = tsvp_vertraege_von($u->id);
    ?>
    <section class="tsvp-card tsvp-vertragbox">
        <h3 class="tsvp-sec">Mein Übungsleitervertrag</h3>
        <?php if ($liste) : ?>
            <ul class="tsvp-list">
                <?php foreach ($liste as $v) :
                    $link = $v->quelle === 'upload'
                        ? esc_url(add_query_arg(['tsvp_datei' => 'vertrag', 'id' => $v->id], tsvp_page_url()))
                        : tsvp_link(['bereich' => 'vertrag', 'id' => $v->id]); ?>
                    <li><a href="<?php echo $link; ?>"<?php echo $v->quelle === 'upload' ? ' target="_blank" rel="noopener"' : ''; ?>>
                        <span class="tsvp-list__main"><strong><?php echo esc_html(tsvp_vertrag_arten()[$v->art]); ?></strong>
                            <small><?php echo esc_html(tsvp_datum_utc($v->created_at) . ($v->gueltig_bis ? ' · gültig bis ' . tsvp_datum($v->gueltig_bis) : '')); ?></small></span>
                        <span class="tsvp-badge tsvp-badge--<?php echo $v->status === 'gueltig' ? 'freigegeben' : 'eingereicht'; ?>"><?php echo esc_html(tsvp_vertrag_status_labels()[$v->status]); ?></span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        <?php else : ?>
            <p class="tsvp-muted">Für dich ist noch kein Übungsleitervertrag hinterlegt. Du kannst ihn hier direkt online abschließen.</p>
            <details class="tsvp-vertragweg" open>
                <summary>Vertrag online abschließen</summary>
                <form method="post" class="tsvp-form">
                    <?php tsvp_form_fields('vertrag_start'); ?>
                    <?php tsvp_vertrag_start_felder($u); ?>
                    <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Weiter zum Vertrag</button></div>
                </form>
            </details>
        <?php endif; ?>
    </section>
    <?php
}

/** Vertragsseite: Ansicht, Ausfüllen durch den Übungsleiter, Unterschrift des Vereins. */
function tsvp_view_vertrag($u, $id, $token = '', $verein_token = '')
{
    $v = tsvp_get_vertrag($id);
    if (!tsvp_kann_vertrag_sehen($u, $v) || $v->quelle !== 'online') {
        tsvp_empty('Nicht gefunden', 'Diesen Vertrag gibt es nicht oder du darfst ihn nicht sehen.');
        return;
    }
    $eigen     = (int) $v->benutzer_id === (int) $u->id;
    $ausfuellen = $eigen && $v->status === 'ul_offen' && empty($u->ansicht);
    $verein    = tsvp_kann_vertrag_verein($u, $v) && empty($u->ansicht);
    $d         = $v->d;
    $person    = tsvp_get_benutzer($v->benutzer_id);
    if ($ausfuellen) {
        // Vorbelegung aus dem Profil
        $teile = preg_split('/\s+/', trim((string) $person->name));
        $d += [
            'nachname' => count($teile) > 1 ? array_pop($teile) : '',
            'vorname'  => implode(' ', count($teile) ? $teile : [$person->name]),
            'email'    => $person->email,
        ];
    }

    if ($token !== '' || $verein_token !== '') {
        // Persönlicher Link: keine Navigation ins Portal
    } elseif ($eigen) {
        tsvp_back('Mein Konto', ['bereich' => 'konto']);
    } elseif (tsvp_kann_vertrag_verwalten($u, $person)) {
        tsvp_back($person->name, ['bereich' => 'verwaltung', 'person' => $person->id]);
    } else {
        tsvp_back('Start', []);
    }
    $labels = tsvp_vertrag_status_labels();
    $badge  = ['ul_offen' => 'eingereicht', 'verein_offen' => 'pruefung_al', 'gueltig' => 'freigegeben', 'beendet' => 'inaktiv'];
    $helfer = $v->art === 'helfer';
    $wer    = $helfer ? 'der/die „ÜLH“' : 'der/die Übungsleiter/in';
    $feld   = function ($name, $label, $typ = 'text', $pflicht = true) use ($ausfuellen, $d) {
        $wert = (string) ($d[$name] ?? '');
        if ($ausfuellen) {
            echo '<label class="tsvp-vfeld"><span>' . esc_html($label) . '</span><input type="' . esc_attr($typ) . '" name="' . esc_attr($name) . '" value="' . esc_attr($wert) . '"' . ($pflicht ? ' required' : '') . '></label>';
        } else {
            echo '<div class="tsvp-vfeld"><span>' . esc_html($label) . '</span><strong>' . esc_html($typ === 'date' ? tsvp_datum($wert) : $wert) . '</strong></div>';
        }
    };
    ?>
    <div class="tsvp-pagehead tsvp-noprint">
        <div><h2><?php echo esc_html(tsvp_vertrag_arten()[$v->art]); ?></h2>
            <p class="tsvp-muted"><?php echo esc_html($v->person . ' · ' . tsvp_abteilung_name($v->abteilung_id)); ?>
                <span class="tsvp-badge tsvp-badge--<?php echo esc_attr($badge[$v->status] ?? 'eingereicht'); ?>"><?php echo esc_html($labels[$v->status]); ?></span></p></div>
        <div class="tsvp-pagehead__actions"><button type="button" class="tsvp-btn" onclick="window.print()">Drucken / PDF</button></div>
    </div>

    <?php if ($ausfuellen) : ?>
        <div class="tsvp-notice tsvp-notice--ok tsvp-noprint">Bitte ergänze deine Angaben, lies den Vertrag durch und unterschreibe ganz unten. Danach unterschreibt die Abteilungsleitung für den Verein.</div>
        <form method="post" class="tsvp-form" data-tsvp-vertrag>
        <?php if ($token !== '') : ?>
            <?php tsvp_form_fields('vertrag_link'); ?>
            <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
        <?php else : ?>
            <?php tsvp_form_fields('vertrag_ul'); ?>
            <input type="hidden" name="id" value="<?php echo (int) $v->id; ?>">
        <?php endif; ?>
    <?php elseif ($v->status === 'verein_offen' && $verein) : ?>
        <div class="tsvp-notice tsvp-notice--ok tsvp-noprint">Bitte prüfe die Angaben und unterschreibe unten für den Verein.</div>
    <?php elseif ($v->status === 'ul_offen' && !$eigen) : ?>
        <div class="tsvp-notice tsvp-notice--warn tsvp-noprint"><strong>Zuerst unterschreibt <?php echo esc_html($v->person); ?>.</strong>
            Der Vertrag wurde per E-Mail zum Ausfüllen verschickt<?php echo $v->ul_am ? '' : ' und ist noch nicht unterschrieben'; ?>. Sobald das passiert ist, bekommt die Abteilungsleitung eine E-Mail und hier erscheint das Unterschriftsfeld für den Verein.</div>
    <?php elseif ($v->status === 'verein_offen' && $eigen && !$ausfuellen) : ?>
        <div class="tsvp-notice tsvp-notice--warn tsvp-noprint">Das ist dein eigener Vertrag – für den Verein unterschreibt die Abteilungsleitung bzw. ein anderes Vorstandsmitglied.</div>
    <?php elseif ($v->status === 'verein_offen' && !empty($u->ansicht)) : ?>
        <div class="tsvp-notice tsvp-notice--warn tsvp-noprint">Du bist in der Vorschau einer Abteilungsleitung – hier kannst du nur lesen. Wechsle zurück in deine Vorstandsansicht, um zu unterschreiben.</div>
    <?php endif; ?>

    <?php if ($v->status === 'verein_offen' && $verein_token === '' && $token === '' && empty($u->ansicht) && (tsvp_is_vorstand($u) || $eigen)) :
        $erinnert = (array) ($d['_erinnert'] ?? []);
        $letzte   = $erinnert ? end($erinnert) : null; ?>
        <form method="post" class="tsvp-vertrag-erinnern tsvp-noprint">
            <?php tsvp_form_fields('vertrag_erinnern'); ?><input type="hidden" name="id" value="<?php echo (int) $v->id; ?>">
            <span>Wartet auf die Unterschrift für den Verein<?php echo $v->ul_am ? ' – vom Übungsleiter unterschrieben am ' . esc_html(tsvp_datum_utc($v->ul_am)) : ''; ?>.</span>
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit">🔔 Abteilungsleitung erneut erinnern</button>
            <?php if ($letzte) : ?><small class="tsvp-muted">Zuletzt erinnert am <?php echo esc_html(tsvp_datum_utc($letzte['am'], 'd.m.Y, H:i')); ?> Uhr von <?php echo esc_html($letzte['von']); ?><?php echo count($erinnert) > 1 ? ' (' . count($erinnert) . '×)' : ''; ?></small><?php endif; ?>
        </form>
    <?php endif; ?>

    <article class="tsvp-card tsvp-vertrag">
        <header class="tsvp-vertrag__kopf">
            <img src="<?php echo esc_url(TSVP_URL . 'assets/logo.png'); ?>" alt="" width="56" height="56">
            <div><strong>TSV Much 1913 e.V.</strong><h1>Vereinbarung über eine <?php echo $helfer ? 'Übungsleiterhelfertätigkeit' : 'Übungsleitertätigkeit'; ?></h1></div>
        </header>
        <?php if ($helfer) : ?><p>zwischen dem TSV Much 1913 e.V. und Frau / Herrn (nachstehend „ÜLH“ genannt)</p><?php endif; ?>

        <div class="tsvp-vertrag__daten">
            <?php
            $feld('nachname', 'Name');
            $feld('vorname', 'Vorname');
            $feld('strasse', 'Straße');
            $feld('ort', 'Ort');
            $feld('geburtsdatum', 'Geburtsdatum', 'date');
            $feld('telefon', 'Telefon', 'tel', false);
            $feld('email', 'E-Mail', 'email');
            ?>
        </div>

        <p>Dieser Vertrag gilt nur unter Berücksichtigung von § 3 Nr. 26 EStG, sowie folgenden Maßgaben:</p>
        <p>Der Aufgabenbereich umfasst die systematischen Übungen bzw. das Training in der Abteilung
            <strong class="tsvp-vertrag__luecke"><?php echo esc_html(tsvp_abteilung_name($v->abteilung_id)); ?></strong>,
            genaue Bezeichnung:
            <?php if ($ausfuellen) : ?>
                <input class="tsvp-vertrag__inline" type="text" name="bezeichnung" value="<?php echo esc_attr($d['bezeichnung'] ?? ''); ?>" required>
            <?php else : ?>
                <strong class="tsvp-vertrag__luecke"><?php echo esc_html($d['bezeichnung'] ?? ''); ?></strong>
            <?php endif; ?>
        </p>

        <ol class="tsvp-vertrag__punkte">
            <li>Die/der <?php echo $helfer ? '„ÜLH“' : 'Übungsleiter/in'; ?> erhält vom TSV Much 1913 e.V., vertreten durch den/die Abteilungsleiter/in, Vorgaben über den grundsätzlichen Zweck und das angestrebte Ziel der Trainingseinheiten. Die hierfür zur Verfügung stehenden Übungszeiten werden durch den TSV Much 1913 e.V. festgelegt und sind verbindlich. Die Durchführung und der Umfang der Übungs- und Trainingseinheiten sind unter Berücksichtigung obiger Vorgaben vom <?php echo $helfer ? '„ÜLH“' : 'Übungsleiter'; ?> eigenverantwortlich auszuarbeiten und umzusetzen. Im Falle einer Verhinderung hat <?php echo esc_html($wer); ?>, evtl. in Absprache mit dem/der Abteilungsleiter/in, dafür zu sorgen, dass die Trainingsstunden ordnungsgemäß durchgeführt werden.</li>

            <?php if ($helfer) : ?>
                <li>Die Vereinbarung gilt zunächst bis <strong class="tsvp-vertrag__luecke"><?php echo esc_html(!empty($d['zunaechst_bis']) ? tsvp_datum($d['zunaechst_bis']) : '__________'); ?></strong>, längstens bis zum Erreichen der Volljährigkeit<?php echo $v->gueltig_bis ? ' (' . esc_html(tsvp_datum($v->gueltig_bis)) . ')' : ''; ?>. Sie verlängert sich jeweils um ein Kalenderjahr, soweit nichts anderes vereinbart wird. In Ausnahmefällen kann sie im gegenseitigen Einvernehmen zum nächsten Monatsende beendet werden.</li>
                <li>Zur Abgeltung des Aufwandes erhält die/der „ÜLH“ je Übungsstunde (= 60 min) als steuerfreie Entschädigung nach § 3 Nr. 26 EStG (die Abrechnung erfolgt ¼-jährlich entsprechend der Finanzordnung des TSV Much 1913 e.V.) die nachfolgende Vergütung:
                    <table class="tsvp-vertrag__tabelle">
                        <?php foreach (tsvp_helfer_gruppen() as $k => $g) : $an = ($d['gruppe'] ?? '') === $k; ?>
                            <tr class="<?php echo $an ? 'is-an' : ''; ?>">
                                <td class="tsvp-vertrag__kreuz"><?php if ($ausfuellen) : ?><input type="radio" name="gruppe" value="<?php echo esc_attr($k); ?>"<?php checked($an); ?> required><?php else : echo $an ? '☒' : '☐'; endif; ?></td>
                                <td><?php echo esc_html($g[0]); ?></td><td class="num"><?php echo esc_html(tsvp_money($g[1])); ?></td><td><?php echo esc_html($g[2]); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </li>
                <li>Die/der „ÜLH“ wird darauf hingewiesen, dass gemäß § 3 Nr. 26 EStG bzw. § 14 Abs. 1 Satz 2 SGB IV Einnahmen aus nebenberuflichen Tätigkeiten als Übungsleiter, Ausbilder, Erzieher oder einer vergleichbaren Tätigkeit nur bis zu einer Höhe von insgesamt <?php echo TSVP_UL_FREIBETRAG; ?> im Kalenderjahr nicht steuer- bzw. beitragspflichtig sind.
                    <br><br>Einnahmen aus mehreren Tätigkeiten im Sinne von § 3 Nr. 26 EStG müssen zusammengerechnet werden und dürfen im Kalenderjahr <?php echo TSVP_UL_FREIBETRAG; ?> nicht überschreiten. Bei Überschreiten oder voraussichtlicher Überschreitung der o.g. Grenze von <?php echo TSVP_UL_FREIBETRAG; ?> im Kalenderjahr wird die Vereinbarung zwischen dem TSV Much und der/dem „ÜLH“ unmittelbar ungültig. Für die Einhaltung dieser Grenze ist die/der „ÜLH“ selbst verantwortlich.</li>
            <?php else : ?>
                <li>Die Vereinbarung gilt zunächst bis Ende des Jahres. Sie verlängert sich jeweils um ein Kalenderjahr, soweit nichts anderes vereinbart wird. In Ausnahmefällen kann sie im gegenseitigen Einvernehmen zum nächsten Monatsende beendet werden.</li>
                <li>Zur Abgeltung des Aufwandes erhält die/der Übungsleiter/in je Übungsstunde eine steuerfreie Entschädigung nach § 3 Nr. 26 EStG (die Abrechnung erfolgt vierteljährlich entsprechend der Finanzordnung des TSV Much 1913 e.V.). Die jeweilige Vergütung für Lizenztrainer wird nur so lange gewährt, wie die Lizenz ihre Gültigkeit behält. Der/die Übungsleiter/in hat den Nachweis zur Gültigkeit der Lizenz auf Anforderung des TSV Much 1913 e.V. nachzuweisen. Bei Nichtnachweis erfolgt eine Rückstufung auf Gruppe C „keine Lizenz“.
                    <p>Der/die Übungsleiter/in erhält eine Vergütung gemäß Qualifikation/Lizenz:</p>
                    <table class="tsvp-vertrag__tabelle">
                        <thead><tr><th>Qualifikation/Lizenz</th><th>Zutreffendes</th><th class="num">Vergütung je Stunde</th></tr></thead>
                        <?php foreach (tsvp_vertrag_lizenz_tabelle() as $k => $l) : $an = ($d['lizenz'] ?? '') === $k; ?>
                            <tr class="<?php echo $an ? 'is-an' : ''; ?>">
                                <td><?php echo esc_html($l); ?></td>
                                <td class="tsvp-vertrag__kreuz"><?php if ($ausfuellen) : ?><input type="radio" name="lizenz" value="<?php echo esc_attr($k); ?>"<?php checked($an); ?> required><?php else : echo $an ? '☒' : '☐'; endif; ?></td>
                                <td class="num"><?php echo esc_html(tsvp_money(tsvp_lizenzen()[$k][1] ?? 0)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr><td colspan="3"><em>Ähnliche Ausbildungen und deren Vergütung sind mit dem Vorstand abzusprechen.</em></td></tr>
                    </table>
                </li>
                <li>Die/der Übungsleiter/in wird darauf hingewiesen, dass gemäß § 3 Nr. 26 EStG bzw. § 14 Abs. 1 Satz 2 SGB IV Einnahmen aus nebenberuflichen Tätigkeiten als Übungsleiter, Ausbilder, Erzieher oder einer vergleichbaren Tätigkeit nur bis zu einer Höhe von derzeit insgesamt <?php echo TSVP_UL_FREIBETRAG; ?> im Kalenderjahr nicht steuer- bzw. beitragspflichtig sind.</li>
                <li>Einnahmen aus mehreren Tätigkeiten im Sinne von § 3 Nr. 26 EStG müssen zusammengerechnet werden und dürfen in einem Kalenderjahr <?php echo TSVP_UL_FREIBETRAG; ?> nicht überschreiten. Bei Überschreiten oder voraussichtlicher Überschreitung der o.g. Grenze von derzeit <?php echo TSVP_UL_FREIBETRAG; ?> im Kalenderjahr wird die Vereinbarung zwischen dem TSV Much 1913 e.V. und der/dem Übungsleiter/in unmittelbar ungültig. Für die Einhaltung dieser Grenze ist der/die Übungsleiter/in selbst verantwortlich.</li>
                <li>Die/der Übungsleiter/in steht mit seiner/ihrer Tätigkeit mit Kindern und Jugendlichen in Kontakt. Die/der Übungsleiter/in verpflichtet sich, ein sog. Erweitertes Führungszeugnis i. S. d. § 30a BZRG zu beantragen und unverzüglich, spätestens zu Beginn der Tätigkeit vorzulegen. Der TSV Much 1913 e.V. verpflichtet sich zur Einhaltung der datenschutzrechtlichen Bestimmungen § 72a Abs. 5 SGB VIII, insbesondere zur Löschung der Daten nach Beendigung der Tätigkeit.</li>
                <li>Die/der Übungsleiter/in wird beitragspflichtiges Mitglied im TSV Much 1913 e.V.</li>
                <li>Selbstauskunft über Tätigkeiten und Einnahmen als nebenberufliche/r Übungsleiter/in:
                    <div class="tsvp-vertrag__auskunft">
                        <?php foreach (tsvp_selbstauskunft_optionen() as $k => $text) : $an = ($d['selbstauskunft'] ?? '') === $k; ?>
                            <div class="tsvp-vertrag__option<?php echo $an ? ' is-an' : ''; ?>">
                                <span class="tsvp-vertrag__kreuz"><?php if ($ausfuellen) : ?><input type="radio" name="selbstauskunft" value="<?php echo esc_attr($k); ?>"<?php checked($an); ?> required data-auskunft><?php else : echo $an ? '☒' : '☐'; endif; ?></span>
                                <span><?php echo esc_html($text); ?>
                                    <?php if ($k === 'selbstaendig') : ?>
                                        <?php if ($ausfuellen) : ?>
                                            <span class="tsvp-vertrag__steuer" data-steuer>
                                                <label>Finanzamt<input type="text" name="finanzamt" value="<?php echo esc_attr($d['finanzamt'] ?? ''); ?>"></label>
                                                <label>Steuernummer<input type="text" name="steuernummer" value="<?php echo esc_attr($d['steuernummer'] ?? ''); ?>"></label>
                                            </span>
                                        <?php elseif ($an) : ?>
                                            <br>Finanzamt: <strong><?php echo esc_html($d['finanzamt'] ?? ''); ?></strong> · Steuernummer: <strong><?php echo esc_html($d['steuernummer'] ?? ''); ?></strong>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($ausfuellen) : ?>
                            <label>Bemerkungen<textarea name="bemerkungen" rows="2"><?php echo esc_textarea($d['bemerkungen'] ?? ''); ?></textarea></label>
                        <?php elseif (!empty($d['bemerkungen'])) : ?>
                            <p>Bemerkungen: <?php echo esc_html($d['bemerkungen']); ?></p>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endif; ?>
        </ol>

        <p class="tsvp-vertrag__ort">Much, den <strong class="tsvp-vertrag__luecke"><?php echo esc_html($v->verein_am ? tsvp_datum_utc($v->verein_am) : ($v->ul_am ? tsvp_datum_utc($v->ul_am) : tsvp_datum(current_time('Y-m-d')))); ?></strong></p>

        <div class="tsvp-vertrag__unterschriften">
            <div>
                <?php if ($verein) : ?>
                    <form method="post" class="tsvp-form" id="tsvp-vertrag-verein">
                        <?php if ($verein_token !== '') : ?>
                            <?php tsvp_form_fields('vertrag_verein_link'); ?>
                            <input type="hidden" name="token" value="<?php echo esc_attr($verein_token); ?>">
                        <?php else : ?>
                            <?php tsvp_form_fields('vertrag_verein'); ?>
                            <input type="hidden" name="id" value="<?php echo (int) $v->id; ?>">
                        <?php endif; ?>
                        <?php tsvp_sig_feld('Für den Vorstand des TSV Much 1913 e.V.'); ?>
                        <p class="tsvp-muted">Unterschrift durch <?php echo esc_html($u->name); ?> (<?php echo esc_html(tsvp_rolle_label($u)); ?>)</p>
                        <button class="tsvp-btn tsvp-btn--primary" data-sig-pflicht>Für den Verein unterschreiben</button>
                    </form>
                <?php else :
                    $von = $v->verein_von ? tsvp_get_benutzer($v->verein_von) : null;
                    tsvp_sig_anzeige($v->unterschrift_verein, 'Für den Vorstand des TSV Much 1913 e.V.', $von ? $von->name . ' · ' . tsvp_datum_utc($v->verein_am) : 'noch offen');
                endif; ?>
            </div>
            <div>
                <?php if ($ausfuellen) : ?>
                    <div class="tsvp-vertrag__wer">
                        <label class="tsvp-check"><input type="radio" name="unterzeichner" value="selbst"<?php checked(($d['unterzeichner'] ?? 'selbst') !== 'vertreter'); ?> data-unterzeichner> Ich unterschreibe selbst</label>
                        <label class="tsvp-check"><input type="radio" name="unterzeichner" value="vertreter"<?php checked(($d['unterzeichner'] ?? '') === 'vertreter'); ?> data-unterzeichner> Gesetzlicher Vertreter (bei Minderjährigen)</label>
                        <label data-vertreter hidden>Name des gesetzlichen Vertreters<input type="text" name="vertreter_name" value="<?php echo esc_attr($d['vertreter_name'] ?? ''); ?>"></label>
                    </div>
                    <?php tsvp_sig_feld($helfer ? 'Übungsleiterhelfer/in oder gesetzlicher Vertreter' : 'Übungsleiter/in oder gesetzlicher Vertreter'); ?>
                <?php else :
                    $unter = ($d['unterzeichner'] ?? '') === 'vertreter' ? 'Gesetzl. Vertreter: ' . ($d['vertreter_name'] ?? '') : trim(($d['vorname'] ?? '') . ' ' . ($d['nachname'] ?? ''));
                    tsvp_sig_anzeige($v->unterschrift_ul, ($helfer ? 'Übungsleiterhelfer/in' : 'Übungsleiter/in') . ' oder gesetzlicher Vertreter', $v->ul_am ? $unter . ' · ' . tsvp_datum_utc($v->ul_am) : 'noch offen');
                endif; ?>
            </div>
        </div>
    </article>

    <?php if ($ausfuellen) : ?>
        <label class="tsvp-check tsvp-noprint"><input type="checkbox" required> Ich habe den Vertrag gelesen und bin mit den Bedingungen einverstanden.</label>
        <div class="tsvp-actions tsvp-noprint"><button class="tsvp-btn tsvp-btn--primary" data-sig-pflicht>Vertrag unterschreiben &amp; absenden</button></div>
        </form>
    <?php endif;
}

/** Download eines hochgeladenen Vertrags. Liefert [datei, name, mime] oder beendet mit Fehler. */
function tsvp_vertrag_download($u, $id)
{
    $v = tsvp_get_vertrag($id);
    if (!$v || !$v->datei || !tsvp_kann_vertrag_sehen($u, $v)) {
        wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
    }
    $ft = wp_check_filetype($v->dateiname, tsvp_erlaubte_mimes());
    return [$v->datei, $v->dateiname, $ft['type'] ?: 'application/octet-stream'];
}

/** Öffentliche Seite für den persönlichen Vertragslink (ohne Anmeldung). */
function tsvp_view_vertrag_link()
{
    echo '<div class="tsvp-linkseite">';
    echo '<div class="tsvp-auth__brand tsvp-linkseite__brand"><img class="tsvp-logo" src="' . esc_url(TSVP_URL . 'assets/logo.png') . '" alt="TSV Much" width="47" height="64"><div><strong>Vereinsportal</strong><span>' . esc_html(get_bloginfo('name')) . '</span></div></div>';
    if (isset($_GET['vertrag_fertig'])) {
        echo '<div class="tsvp-card tsvp-linkseite__fertig"><h2>Vielen Dank!</h2>'
            . '<p>Dein Vertrag ist unterschrieben und wurde an die Abteilungsleitung weitergeleitet. Sobald sie für den Verein unterschrieben hat, bekommst du eine E-Mail.</p>'
            . '<p class="tsvp-muted">Du kannst dieses Fenster jetzt schließen.</p></div></div>';
        return;
    }
    $token = sanitize_text_field(wp_unslash($_GET['vertrag']));
    $v     = tsvp_vertrag_by_token($token);
    $person = $v ? tsvp_get_benutzer($v->benutzer_id) : null;
    if (!$v || !$person) {
        echo '<div class="tsvp-card tsvp-linkseite__fertig"><h2>Link nicht mehr gültig</h2>'
            . '<p>Dieser Link ist abgelaufen oder der Vertrag wurde bereits unterschrieben.</p>'
            . '<p class="tsvp-muted">Bitte wende dich an deine Abteilungsleitung – sie kann dir den Vertrag erneut zuschicken.</p></div></div>';
        return;
    }
    tsvp_notice();
    // Ansicht als die Person, für die der Vertrag gedacht ist – nur diese eine Seite.
    $person->per_link = true;
    tsvp_view_vertrag($person, (int) $v->id, $token);
    echo '</div>';
}
