<?php
/**
 * Bausteine aus den bisherigen Vereinsformularen:
 * Lizenz-Stundensätze, Quartale, Fahrtkosten, Unterschriften und Kursabrechnungen.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Fahrtkosten je km (einfache Strecke) */
define('TSVP_KM_SATZ', 0.30);

/* ------------------------------------------------------------------ */
/* Lizenzen und Stundensätze (Vereinsregelung)                         */
/* ------------------------------------------------------------------ */

function tsvp_lizenzen()
{
    return apply_filters('tsvp_lizenzen', [
        'u18_ohne'      => ['Keine Lizenz (unter 18-Jährige)', 7.00],
        'u18_helfer'    => ['Gruppenhelfer mit Lizenz (unter 18-Jährige)', 8.50],
        'ohne'          => ['Keine Lizenz (über 18 Jahre)', 10.50],
        'c_breiten'     => ['Lizenz C „Breitensport“', 12.00],
        'c_leistung'    => ['Lizenz C „Leistungssport“', 12.50],
        'b_breiten'     => ['Lizenz B „Breitensport“', 14.00],
        'b_leistung'    => ['Lizenz B „Leistungssport“', 14.50],
        'b_praevention' => ['Lizenz B „Präventionssport“', 14.00],
        'b_reha'        => ['Lizenz B „Rehabilitationssport“', 14.00],
        'a'             => ['Lizenz A', 17.00],
        'ortho_herz'    => ['Orthopädie / Herzsport', 22.00],
        'arzt'          => ['Ärzte', 30.00],
        'koronar'       => ['Koronarsport', 32.00],
    ]);
}

/** Erweitertes Führungszeugnis: gültig 3 Jahre ab dem Tag der Einsichtnahme. */
function tsvp_fz_bis($am)
{
    $d = DateTime::createFromFormat('!Y-m-d', (string) $am);
    return $d ? $d->modify('+3 years')->format('Y-m-d') : '';
}

/** Ist $ymd ein echtes Datum (JJJJ-MM-TT)? */
function tsvp_ist_datum($ymd)
{
    $d = DateTime::createFromFormat('!Y-m-d', (string) $ymd);
    return $d && $d->format('Y-m-d') === $ymd;
}

/**
 * Hinweise zu Lizenz und Führungszeugnis einer Person, z. B. für die Personenliste.
 * Liefert [[badge-klasse, text], …] – leer, wenn alles in Ordnung ist.
 */
function tsvp_nachweis_hinweise($p)
{
    $heute = current_time('Y-m-d');
    $bald  = date('Y-m-d', strtotime($heute . ' +60 days'));
    $out   = [];
    if (!empty($p->lizenz_bis)) {
        if ($p->lizenz_bis < $heute) {
            $out[] = ['abgelehnt', 'Lizenz abgelaufen'];
        } elseif ($p->lizenz_bis <= $bald) {
            $out[] = ['eingereicht', 'Lizenz läuft bis ' . tsvp_datum($p->lizenz_bis)];
        }
    }
    $uebt = in_array($p->rolle ?? '', ['uebungsleiter', 'al_ul'], true);
    if (empty($p->fz_gesehen) || empty($p->fz_bis)) {
        if ($uebt) {
            $out[] = ['abgelehnt', 'Führungszeugnis fehlt'];
        }
    } elseif ($p->fz_bis < $heute) {
        $out[] = ['abgelehnt', 'Führungszeugnis abgelaufen'];
    } elseif ($p->fz_bis <= $bald) {
        $out[] = ['eingereicht', 'Führungszeugnis bis ' . tsvp_datum($p->fz_bis)];
    }
    return $out;
}

/**
 * Eigene (individuelle) Lizenzen, vom Vorstand gepflegt: nur in einer Abteilung
 * und ggf. nur für eine Person sichtbar. key => [label, satz, abteilung_id, benutzer_id]
 */
function tsvp_lizenzen_eigene()
{
    $out = [];
    foreach ((array) get_option('tsvp_lizenzen_eigene', []) as $k => $l) {
        if (is_array($l) && !empty($l['label'])) {
            $out[$k] = [(string) $l['label'], (float) $l['satz'], (int) ($l['abteilung_id'] ?? 0), (int) ($l['benutzer_id'] ?? 0)];
        }
    }
    return $out;
}

/** Alle Lizenzen (Standard + eigene): key => [label, satz]. */
function tsvp_lizenzen_alle()
{
    $alle = tsvp_lizenzen();
    foreach (tsvp_lizenzen_eigene() as $k => $l) {
        $alle[$k] = [$l[0], $l[1]];
    }
    return $alle;
}

/** Darf diese (eigene) Lizenz bei dieser Abteilung/Person verwendet werden? */
function tsvp_lizenz_erlaubt($key, $abteilung_id, $benutzer_id)
{
    if (isset(tsvp_lizenzen()[$key])) {
        return true;
    }
    $e = tsvp_lizenzen_eigene()[$key] ?? null;
    return $e && (!$e[2] || $e[2] === (int) $abteilung_id) && (!$e[3] || $e[3] === (int) $benutzer_id);
}

function tsvp_lizenz_satz($key)
{
    return (float) (tsvp_lizenzen_alle()[$key][1] ?? 0);
}

function tsvp_lizenz_label($key)
{
    $l = tsvp_lizenzen_alle();
    return isset($l[$key]) ? $l[$key][0] : '';
}

/**
 * Auswahlliste der Lizenzen (mit Satz). Eigene Lizenzen tragen data-abt/data-person,
 * damit die Seite sie nur in der passenden Abteilung bzw. bei der passenden Person zeigt.
 */
function tsvp_lizenz_options($selected = '', $leer = 'Individueller Stundensatz', $person = null)
{
    $out = '<option value="">' . esc_html($leer) . '</option>';
    foreach (tsvp_lizenzen() as $k => $l) {
        $out .= '<option value="' . esc_attr($k) . '" data-satz="' . esc_attr(number_format($l[1], 2, '.', '')) . '"'
            . selected($selected, $k, false) . '>' . esc_html($l[0] . ' – ' . tsvp_money($l[1]) . ' / Std.') . '</option>';
    }
    $eigene = tsvp_lizenzen_eigene();
    if ($eigene) {
        $out .= '<optgroup label="Individuelle Lizenzen">';
        foreach ($eigene as $k => $l) {
            if ($person !== null && !tsvp_lizenz_erlaubt($k, $person->abteilung_id ?? 0, $person->id ?? 0) && $selected !== $k) {
                continue;
            }
            $out .= '<option value="' . esc_attr($k) . '" data-satz="' . esc_attr(number_format($l[1], 2, '.', '')) . '" data-abt="' . (int) $l[2] . '" data-person="' . (int) $l[3] . '"'
                . selected($selected, $k, false) . '>' . esc_html($l[0] . ' – ' . tsvp_money($l[1]) . ' / Std.') . '</option>';
        }
        $out .= '</optgroup>';
    }
    return $out;
}

/** Alle Lizenzen einer Person: Hauptlizenz + weitere. [[key, label, satz, bis], …] */
/** „Keine Lizenz …“ – dafür gibt es kein Gültig-bis-Datum. */
function tsvp_lizenz_ohne_nachweis($key)
{
    return $key !== '' && stripos(tsvp_lizenz_label($key), 'Keine Lizenz') === 0;
}

function tsvp_person_lizenzen($p, $abteilung = 0)
{
    $out = tsvp_person_lizenzen_alle($p);
    if ($abteilung) {
        // Nur Lizenzen für diese Abteilung (Zuordnung in der Verwaltung oder Einschränkung der individuellen Lizenz)
        $out = array_values(array_filter($out, function ($l) use ($p, $abteilung) {
            return (empty($l[4]) || (int) $l[4] === (int) $abteilung) && ($l[0] === '' || tsvp_lizenz_erlaubt($l[0], $abteilung, $p->id ?? 0));
        }));
    }
    return $out;
}

/** Normaler Stundensatz der Person in einer Abteilung (Haupt-Lizenz, sonst erste dort gültige). */
function tsvp_person_satz_in($p, $abteilung)
{
    $haupt_abt = (int) ($p->lizenz_abt ?? 0);
    if (!$abteilung || ((!$haupt_abt || $haupt_abt === (int) $abteilung) && (empty($p->lizenz) || tsvp_lizenz_erlaubt($p->lizenz, $abteilung, $p->id ?? 0)))) {
        return (float) ($p->stundensatz ?? 0);
    }
    $l = tsvp_person_lizenzen($p, $abteilung);
    return $l ? (float) $l[0][2] : 0.0;
}

function tsvp_person_lizenzen_alle($p)
{
    $out = [];
    if (!empty($p->lizenz) && tsvp_lizenz_label($p->lizenz) !== '') {
        $out[] = [$p->lizenz, tsvp_lizenz_label($p->lizenz), tsvp_lizenz_satz($p->lizenz), (string) ($p->lizenz_bis ?? ''), (int) ($p->lizenz_abt ?? 0)];
    } elseif ((float) ($p->stundensatz ?? 0) > 0) {
        $out[] = ['', 'Individueller Stundensatz', (float) $p->stundensatz, '', (int) ($p->lizenz_abt ?? 0)];
    }
    foreach ((array) json_decode((string) ($p->lizenzen_weitere ?? ''), true) as $w) {
        $k = (string) ($w['lizenz'] ?? '');
        if ($k !== '' && tsvp_lizenz_label($k) !== '' && $k !== ($p->lizenz ?? '')) {
            $out[] = [$k, tsvp_lizenz_label($k), tsvp_lizenz_satz($k), (string) ($w['bis'] ?? ''), (int) ($w['abt'] ?? 0)];
        }
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/* Quartale                                                            */
/* ------------------------------------------------------------------ */

function tsvp_quartal_von_datum($ymd)
{
    $ts = strtotime($ymd);
    return (int) date('Y', $ts) . '-Q' . (int) ceil(date('n', $ts) / 3);
}

function tsvp_quartal_aktuell()
{
    return tsvp_quartal_von_datum(current_time('Y-m-d'));
}

function tsvp_ist_quartal($zeitraum)
{
    return (bool) preg_match('/^\d{4}-Q[1-4]$/', (string) $zeitraum);
}

/** Erster und letzter Tag eines Quartals als Y-m-d. */
function tsvp_quartal_grenzen($zeitraum)
{
    if (!tsvp_ist_quartal($zeitraum)) {
        return [null, null];
    }
    $jahr = (int) substr($zeitraum, 0, 4);
    $q    = (int) substr($zeitraum, -1);
    $m1   = ($q - 1) * 3 + 1;
    $von  = sprintf('%04d-%02d-01', $jahr, $m1);
    $bis  = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $jahr, $m1 + 2)));
    return [$von, $bis];
}

function tsvp_quartal_label($zeitraum)
{
    if (!tsvp_ist_quartal($zeitraum)) {
        return $zeitraum;
    }
    $monate = [1 => 'Jan – Mär', 2 => 'Apr – Jun', 3 => 'Jul – Sep', 4 => 'Okt – Dez'];
    $q = (int) substr($zeitraum, -1);
    return $q . '. Quartal ' . substr($zeitraum, 0, 4) . ' (' . $monate[$q] . ')';
}

/** Die letzten Quartale zur Auswahl (aktuelles zuerst). */
function tsvp_quartal_auswahl($anzahl = 5)
{
    $out  = [];
    $jahr = (int) current_time('Y');
    $q    = (int) ceil(current_time('n') / 3);
    for ($i = 0; $i < $anzahl; $i++) {
        $k       = sprintf('%04d-Q%d', $jahr, $q);
        $out[$k] = tsvp_quartal_label($k);
        if (--$q < 1) {
            $q = 4;
            $jahr--;
        }
    }
    return $out;
}

/** Ist $zeitraum ein Monat (JJJJ-MM)? */
function tsvp_ist_monat_zeitraum($zeitraum)
{
    return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $zeitraum);
}

/** Erster und letzter Tag eines Quartals (JJJJ-Qn) oder Monats (JJJJ-MM). */
function tsvp_zeitraum_grenzen($zeitraum)
{
    if (tsvp_ist_monat_zeitraum($zeitraum)) {
        $von = $zeitraum . '-01';
        return [$von, date('Y-m-t', strtotime($von . ' 12:00:00'))];
    }
    return tsvp_quartal_grenzen($zeitraum);
}

/** Die letzten Monate zur Auswahl (aktueller zuerst). */
function tsvp_monat_auswahl($anzahl = 12)
{
    $out = [];
    $ts  = strtotime(current_time('Y-m') . '-01 12:00:00');
    for ($i = 0; $i < $anzahl; $i++) {
        $k       = date('Y-m', strtotime("-$i months", $ts));
        $out[$k] = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int) substr($k, 5, 2)] . ' ' . substr($k, 0, 4);
    }
    return $out;
}

/** Alle Zeitraum-Schlüssel, die sich mit $zeitraum überschneiden (Quartal ↔ seine Monate). */
function tsvp_zeitraum_ueberschneidungen($zeitraum)
{
    if (tsvp_ist_monat_zeitraum($zeitraum)) {
        $jahr = substr($zeitraum, 0, 4);
        return [$zeitraum, $jahr . '-Q' . (int) ceil((int) substr($zeitraum, 5, 2) / 3)];
    }
    if (tsvp_ist_quartal($zeitraum)) {
        $jahr = substr($zeitraum, 0, 4);
        $m1   = ((int) substr($zeitraum, -1) - 1) * 3 + 1;
        return [$zeitraum, sprintf('%s-%02d', $jahr, $m1), sprintf('%s-%02d', $jahr, $m1 + 1), sprintf('%s-%02d', $jahr, $m1 + 2)];
    }
    return [$zeitraum];
}

/** Stunden aus „von“ und „bis“ (HH:MM). */
function tsvp_stunden_aus_zeit($von, $bis)
{
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $von, $a) || !preg_match('/^(\d{1,2}):(\d{2})$/', $bis, $b)) {
        return 0.0;
    }
    $min = ((int) $b[1] * 60 + (int) $b[2]) - ((int) $a[1] * 60 + (int) $a[2]);
    return $min > 0 ? round($min / 60, 2) : 0.0;
}

/* ------------------------------------------------------------------ */
/* Unterschriften                                                      */
/* ------------------------------------------------------------------ */

/** Unterschriftenfeld (Finger oder Maus). */
function tsvp_sig_feld($label, $name = 'unterschrift', $hinweis = 'Mit Finger oder Maus unterschreiben oder ein Foto hochladen')
{
    ?>
    <div class="tsvp-sig" data-sig>
        <span class="tsvp-sig__label"><?php echo esc_html($label); ?></span>
        <canvas class="tsvp-sig__flaeche" aria-label="<?php echo esc_attr($label); ?>"></canvas>
        <input type="hidden" name="<?php echo esc_attr($name); ?>" value="">
        <div class="tsvp-sig__fuss"><span class="tsvp-muted"><?php echo esc_html($hinweis); ?></span>
            <span class="tsvp-sig__aktionen">
                <label class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-sig__upload">Foto hochladen
                    <input type="file" accept="image/*" data-sig-datei hidden></label>
                <button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-sig-clear>Löschen</button>
            </span></div>
    </div>
    <?php
}

/** Prüft eine übermittelte Unterschrift (PNG als Data-URL). Gibt sie zurück oder ''. */
function tsvp_sig_aus_post($name = 'unterschrift')
{
    $raw    = (string) tsvp_post($name);
    $prefix = 'data:image/png;base64,';
    if (strpos($raw, $prefix) !== 0 || strlen($raw) > 600000) {
        return '';
    }
    $bytes = base64_decode(substr($raw, strlen($prefix)), true);
    if ($bytes === false || strncmp($bytes, "\x89PNG", 4) !== 0 || strlen($bytes) < 200) {
        return '';
    }
    return $prefix . base64_encode($bytes);
}

/** Marker statt Unterschrift: vom Vorstand ohne Unterschrift freigegeben. */
const TSVP_SIG_VORSTAND = 'vorstand';

/** Unterschrift aus dem Formular – oder der Marker, wenn der Vorstand „ohne Unterschrift freigeben“ gewählt hat. */
function tsvp_sig_oder_vorstand($u)
{
    if (tsvp_post('ohne_unterschrift') && tsvp_is_vorstand($u)) {
        return TSVP_SIG_VORSTAND;
    }
    return tsvp_sig_aus_post();
}

/** Text der Status-Zeile, z. B. „Freigegeben durch den Vorstand (Name) am … – ohne Unterschrift, elektronisch im Vereinsportal“. */
function tsvp_status_text($label, $row, $bearb)
{
    if (!$bearb) {
        return $label;
    }
    $am = tsvp_datum_utc($row->bearbeitet_am);
    if (($row->unterschrift_freigabe ?? '') === TSVP_SIG_VORSTAND && in_array($row->status, ['freigegeben', 'genehmigt'], true)) {
        return $label . ' durch den Vorstand (' . $bearb->name . ') am ' . $am . ' – ohne Unterschrift, elektronisch im Vereinsportal';
    }
    return $label . ' von ' . $bearb->name . ' am ' . $am;
}

/** Vom Vorstand ohne Unterschrift freigegeben/genehmigt? */
function tsvp_vorstand_ohne_sig($row)
{
    return ($row->unterschrift_freigabe ?? '') === TSVP_SIG_VORSTAND && in_array($row->status, ['freigegeben', 'genehmigt'], true);
}

/** Zeigt eine gespeicherte Unterschrift an. */
function tsvp_sig_anzeige($sig, $label, $unter = '')
{
    echo '<figure class="tsvp-sigbild"><figcaption>' . esc_html($label) . '</figcaption>';
    if ($sig && preg_match('#^data:image/(png|jpe?g);base64,#', $sig)) {
        echo '<img src="' . esc_attr($sig) . '" alt="' . esc_attr($label) . '">';
    } elseif ($sig === TSVP_SIG_VORSTAND) {
        echo '<span class="tsvp-sigbild__vorstand">✓ Freigegeben durch den Vorstand<small>ohne Unterschrift, elektronisch im Vereinsportal</small></span>';
    } else {
        echo '<span class="tsvp-sigbild__leer">–</span>';
    }
    if ($unter !== '') {
        echo '<small>' . esc_html($unter) . '</small>';
    }
    echo '</figure>';
}

/* ------------------------------------------------------------------ */
/* Auszahlungsanträge: Positionen und Belege                           */
/* ------------------------------------------------------------------ */

function tsvp_antrag_positionen($row)
{
    $p = $row && !empty($row->positionen) ? json_decode($row->positionen, true) : [];
    return is_array($p) ? $p : [];
}

/** Alle Belege eines Antrags (neue Liste + alter Einzelbeleg). */
function tsvp_antrag_belege($row)
{
    $b = $row && !empty($row->belege) ? json_decode($row->belege, true) : [];
    $b = is_array($b) ? $b : [];
    if ($row && !empty($row->beleg_datei)) {
        array_unshift($b, ['datei' => $row->beleg_datei, 'name' => $row->beleg_name]);
    }
    return $b;
}

/** Mehrere hochgeladene Dateien aus $_FILES[$feld] speichern (max. $max). */
function tsvp_store_uploads($feld, $max = 10)
{
    $out = [];
    if (empty($_FILES[$feld]) || !is_array($_FILES[$feld]['name'])) {
        return $out;
    }
    $f = $_FILES[$feld];
    foreach ($f['name'] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE || $name === '') {
            continue;
        }
        if (count($out) >= $max) {
            return null;
        }
        $gespeichert = tsvp_store_upload([
            'name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
            'error' => $f['error'][$i], 'size' => $f['size'][$i],
        ]);
        if (!$gespeichert) {
            foreach ($out as $o) {
                tsvp_delete_file($o['datei']);
            }
            return null;
        }
        $out[] = ['datei' => $gespeichert['datei'], 'name' => $gespeichert['name']];
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/* Kursabrechnungen                                                    */
/* ------------------------------------------------------------------ */

function tsvp_status_kurs()
{
    return [
        'eingereicht' => 'Eingereicht',
        'freigegeben' => 'Freigegeben',
        'verbucht'    => 'Verbucht',
        'abgelehnt'   => 'Abgelehnt',
    ];
}

function tsvp_wochentage()
{
    return ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
}

/** Vereinskonto, auf das Kurseinnahmen eingezahlt werden. */
function tsvp_vereinskonto()
{
    return apply_filters('tsvp_vereinskonto', 'DE49 3705 0299 0007 0007 97');
}

function tsvp_get_kurs($id)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare(
        'SELECT x.*, b.name AS person, b.email AS person_email
         FROM ' . tsvp_t('kurse') . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = x.benutzer_id
         WHERE x.id = %d',
        $id
    ));
}

function tsvp_kann_kurs_status($u, $row, $neu)
{
    if (!$u || !$row) {
        return false;
    }
    if (in_array($neu, ['freigegeben', 'abgelehnt'], true)) {
        // Vorstand darf auch eigene Kursabrechnungen freigeben
        if ($row->status !== 'eingereicht' || ((int) $row->benutzer_id === (int) $u->id && !tsvp_is_vorstand($u))) {
            return false;
        }
        return tsvp_is_vorstand($u) || (tsvp_is_al($u) && $u->abteilung_id && (int) $row->abteilung_id === (int) $u->abteilung_id);
    }
    if ($neu === 'verbucht') {
        return $row->status === 'freigegeben' && tsvp_is_vorstand($u);
    }
    return false;
}

function tsvp_action_kurs_speichern($u)
{
    global $wpdb;
    $zurueck = ['bereich' => 'kurse', 'neu' => 1];

    $f = [];
    foreach (['bezeichnung', 'wochentag', 'uhrzeit_von', 'uhrzeit_bis', 'kursbeginn', 'kursende', 'datum', 'kursleiter'] as $k) {
        $f[$k] = sanitize_text_field(tsvp_post($k));
    }
    $termine = absint(tsvp_post('termine'));
    $m_anz   = absint(tsvp_post('mitglieder_anz'));
    $m_betr  = tsvp_parse_amount(tsvp_post('mitglieder_betrag'));
    $n_anz   = absint(tsvp_post('nicht_anz'));
    $n_betr  = tsvp_parse_amount(tsvp_post('nicht_betrag'));

    $datum_ok = function ($d) {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
    };
    $zeit_ok = function ($z) {
        return (bool) preg_match('/^\d{1,2}:\d{2}$/', $z);
    };
    if ($f['bezeichnung'] === '' || $f['kursleiter'] === '' || !in_array($f['wochentag'], tsvp_wochentage(), true)
        || !$zeit_ok($f['uhrzeit_von']) || !$zeit_ok($f['uhrzeit_bis'])
        || !$datum_ok($f['kursbeginn']) || !$datum_ok($f['kursende']) || !$datum_ok($f['datum']) || $termine < 1) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if ($f['kursende'] < $f['kursbeginn']) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'kurs_datum']);
    }
    if ($m_anz + $n_anz < 1) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'kurs_teilnehmer']);
    }
    $sig = tsvp_sig_aus_post();
    if ($sig === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'unterschrift']);
    }

    $abteilung = (int) $u->abteilung_id;
    if (!$abteilung || tsvp_is_vorstand($u)) {
        $wahl = absint(tsvp_post('abteilung_id', 0));
        if ($wahl && isset(tsvp_abteilungen()[$wahl])) {
            $abteilung = $wahl;
        }
    }
    $summe_m = round($m_anz * $m_betr, 2);
    $summe_n = round($n_anz * $n_betr, 2);

    $wpdb->insert(tsvp_t('kurse'), [
        'benutzer_id'       => $u->id,
        'abteilung_id'      => $abteilung,
        'bezeichnung'       => mb_substr($f['bezeichnung'], 0, 190),
        'kursleiter'        => mb_substr($f['kursleiter'], 0, 120),
        'wochentag'         => $f['wochentag'],
        'uhrzeit_von'       => $f['uhrzeit_von'],
        'uhrzeit_bis'       => $f['uhrzeit_bis'],
        'kursbeginn'        => $f['kursbeginn'],
        'kursende'          => $f['kursende'],
        'abrechnungsdatum'  => $f['datum'],
        'termine'           => $termine,
        'mitglieder_anz'    => $m_anz,
        'mitglieder_betrag' => $m_betr,
        'nicht_anz'         => $n_anz,
        'nicht_betrag'      => $n_betr,
        'gesamt'            => $summe_m + $summe_n,
        'bemerkung'         => sanitize_textarea_field(tsvp_post('bemerkung')),
        'unterschrift'      => $sig,
        'status'            => 'eingereicht',
        'kommentar'         => '',
        'created_at'        => tsvp_now(),
    ]);
    $id = (int) $wpdb->insert_id;

    $link   = tsvp_page_url(['bereich' => 'kurse', 'id' => $id]);
    $fakten = ['Kurs' => $f['bezeichnung'], 'Abteilung' => tsvp_abteilung_name($abteilung), 'Teilnehmende' => (string) ($m_anz + $n_anz), 'Einnahmen' => tsvp_money($summe_m + $summe_n)];
    tsvp_mail_eingang($u, 'Deine Kursabrechnung ist angekommen', [
        'vielen Dank! Deine Kursabrechnung „' . $f['bezeichnung'] . '“ ist bei uns eingegangen.',
        'Bitte denk daran, die Einnahmen auf das Vereinskonto ' . tsvp_vereinskonto() . ' zu überweisen, falls noch nicht geschehen. Sobald die Abrechnung freigegeben ist, bekommst du Bescheid.',
    ], $fakten, $link, 'Kursabrechnung ansehen');
    tsvp_mail_pruefer($abteilung, $u->id, 'Neue Kursabrechnung: ' . $f['bezeichnung'], [
        'titel'  => 'Neue Kursabrechnung zur Prüfung',
        'text'   => [$u->name . ' hat eine Kursabrechnung eingereicht. Bitte prüfe sie und gib sie mit deiner Unterschrift frei.'],
        'fakten' => ['Von' => $u->name] + $fakten,
        'button' => ['Jetzt prüfen', $link],
    ]);
    tsvp_redirect(['bereich' => 'kurse', 'id' => $id, 'tsvp_msg' => 'eingereicht']);
}

function tsvp_action_kurs_status($u)
{
    global $wpdb;
    $id  = absint(tsvp_post('id'));
    $row = tsvp_get_kurs($id);
    $neu = sanitize_key(tsvp_post('status'));
    $zurueck = ['bereich' => 'kurse', 'id' => $id];

    if (!tsvp_kann_kurs_status($u, $row, $neu)) {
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
    $wpdb->update(tsvp_t('kurse'), $daten, ['id' => $id]);

    $link   = tsvp_page_url($zurueck);
    $fakten = ['Kurs' => $row->bezeichnung, 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Einnahmen' => tsvp_money($row->gesamt)];
    tsvp_mail_status('kurs', $row, $neu, $u, $kommentar, $link, $fakten);
    if ($neu === 'freigegeben' && !tsvp_is_vorstand($u)) {
        tsvp_mail_rolle('vorstand', null, $u->id, 'Kursabrechnung freigegeben: ' . $row->bezeichnung, [
            'titel'  => 'Kursabrechnung zum Verbuchen',
            'text'   => [$u->name . ' hat die Kursabrechnung von ' . $row->person . ' geprüft und freigegeben. Sie kann jetzt verbucht werden.'],
            'fakten' => ['Von' => $row->person] + $fakten + ['Freigegeben von' => $u->name],
            'button' => ['Kursabrechnung öffnen', $link],
            'ton'    => 'ok',
        ]);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => 'status']);
}

function tsvp_action_kurs_loeschen($u)
{
    global $wpdb;
    $id  = absint(tsvp_post('id'));
    $row = tsvp_get_kurs($id);
    if (!tsvp_kann_loeschen($u, $row)) {
        tsvp_redirect(['bereich' => 'kurse', 'tsvp_msg' => 'keine_rechte']);
    }
    $wpdb->delete(tsvp_t('kurse'), ['id' => $id]);
    tsvp_redirect(['bereich' => 'kurse', 'tsvp_msg' => 'geloescht']);
}

function tsvp_view_kurse($u)
{
    if (!empty($_GET['neu'])) {
        tsvp_view_kurs_form($u);
        return;
    }
    if (!empty($_GET['id'])) {
        tsvp_view_kurs_detail($u, absint($_GET['id']));
        return;
    }
    if (tsvp_darf_verwalten($u) && function_exists('tsvp_abr_liste')) : ?>
        <div class="tsvp-pagehead">
            <div><h2>Abrechnungen</h2><p class="tsvp-muted">Kursabrechnungen: Einnahmen aus Kursen – die Abteilungsleitung prüft, der Vorstand verbucht.</p></div>
            <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'kurse', 'neu' => 1]); ?>">+ Neue Kursabrechnung</a></div>
        </div>
        <?php tsvp_abrechnung_umschalter($u, 'kurse');
        tsvp_abr_liste($u, 'kurs');
        return;
    endif;
    global $wpdb;
    $filter = isset($_GET['filter']) ? sanitize_key($_GET['filter']) : '';
    $labels = tsvp_status_kurs();
    $where  = tsvp_scope_sql($u);
    if (isset($labels[$filter])) {
        $where .= $wpdb->prepare(' AND x.status = %s', $filter);
    }
    $rows = $wpdb->get_results(
        'SELECT x.*, b.name AS person FROM ' . tsvp_t('kurse') . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . " b ON b.id = x.benutzer_id
         WHERE $where ORDER BY x.created_at DESC LIMIT 300"
    );
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Abrechnungen</h2><p class="tsvp-muted">Kursabrechnungen: Einnahmen aus Kursen melden – die Abteilungsleitung prüft, der Vorstand verbucht.</p></div>
        <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'kurse', 'neu' => 1]); ?>">+ Neue Kursabrechnung</a></div>
    </div>
    <?php tsvp_abrechnung_umschalter($u, 'kurse'); ?>
    <div class="tsvp-chips">
        <?php foreach (['' => 'Alle'] + $labels as $k => $l) : ?>
            <a class="<?php echo $k === $filter ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(array_filter(['bereich' => 'kurse', 'filter' => $k])); ?>"><?php echo esc_html($l); ?></a>
        <?php endforeach; ?>
    </div>
    <?php
    if (!$rows) {
        tsvp_empty('Keine Kursabrechnungen', 'Hier erscheinen Kursabrechnungen, sobald jemand eine einreicht.');
        return;
    }
    ?>
    <div class="tsvp-tablewrap"><table class="tsvp-table">
        <thead><tr><th>Kurs</th><th class="tsvp-hide-sm">Zeitraum</th><th class="tsvp-hide-sm">Abteilung</th><th class="tsvp-hide-sm">Kursleitung</th><th class="num">Einnahmen</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r) : $link = tsvp_link(['bereich' => 'kurse', 'id' => $r->id]); ?>
            <tr data-href="<?php echo $link; ?>">
                <td><a href="<?php echo $link; ?>"><?php echo esc_html($r->bezeichnung); ?></a></td>
                <td class="tsvp-hide-sm"><?php echo esc_html(tsvp_datum($r->kursbeginn) . ' – ' . tsvp_datum($r->kursende)); ?></td>
                <td class="tsvp-hide-sm"><?php echo esc_html(tsvp_abteilung_name($r->abteilung_id)); ?></td>
                <td class="tsvp-hide-sm"><?php echo esc_html($r->kursleiter); ?></td>
                <td class="num"><?php echo esc_html(tsvp_money($r->gesamt)); ?></td>
                <td><?php echo tsvp_badge($r->status, $labels); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

function tsvp_view_kurs_form($u)
{
    tsvp_back('Kursabrechnungen', ['bereich' => 'kurse']);
    $heute = current_time('Y-m-d');
    ?>
    <div class="tsvp-pagehead"><div><h2>Neue Kursabrechnung</h2><p class="tsvp-muted">Meldet die Einnahmen eines Kurses. Die Abteilungsleitung prüft und unterschreibt.</p></div></div>
    <form method="post" class="tsvp-card tsvp-form" data-tsvp-kurs>
        <?php tsvp_form_fields('kurs_speichern'); ?>
        <h3 class="tsvp-sec">Kurs</h3>
        <label>Kursbezeichnung<input type="text" name="bezeichnung" maxlength="190" required placeholder="z. B. Yoga für Anfänger"></label>
        <div class="tsvp-grid">
            <label>Wochentag<select name="wochentag" required><?php foreach (tsvp_wochentage() as $w) : ?><option><?php echo esc_html($w); ?></option><?php endforeach; ?></select></label>
            <label>Uhrzeit von<input type="time" name="uhrzeit_von" required></label>
            <label>Uhrzeit bis<input type="time" name="uhrzeit_bis" required></label>
        </div>
        <div class="tsvp-grid">
            <label>Kursbeginn<input type="date" name="kursbeginn" required></label>
            <label>Kursende<input type="date" name="kursende" required></label>
            <label>Anzahl Termine<input type="number" name="termine" min="1" max="200" required placeholder="z. B. 12"></label>
        </div>
        <div class="tsvp-grid">
            <label>Kursleitung (Name)<input type="text" name="kursleiter" maxlength="120" required value="<?php echo esc_attr($u->name); ?>"></label>
            <?php if ($u->abteilung_id && !tsvp_is_vorstand($u)) : ?>
                <div class="tsvp-field"><span>Abteilung</span><strong><?php echo esc_html(tsvp_abteilung_name($u->abteilung_id)); ?></strong></div>
            <?php else : ?>
                <label>Abteilung<select name="abteilung_id"><?php echo tsvp_abteilung_options((int) $u->abteilung_id); ?></select></label>
            <?php endif; ?>
            <label>Abrechnungsdatum<input type="date" name="datum" value="<?php echo esc_attr($heute); ?>" required></label>
        </div>

        <h3 class="tsvp-sec">Einnahmen</h3>
        <p class="tsvp-muted tsvp-small">Kursbeiträge der Teilnehmenden – Anzahl und Betrag je Person.</p>
        <div class="tsvp-einnahme">
            <span>Mitglieder</span>
            <label>Anzahl<input type="number" name="mitglieder_anz" min="0" value="0" data-kurs-anz></label>
            <span class="tsvp-einnahme__x">×</span>
            <label>Betrag je Person (€)<input type="number" name="mitglieder_betrag" min="0" step="0.01" inputmode="decimal" placeholder="0,00" data-kurs-betrag></label>
            <strong data-kurs-zeile>0,00 €</strong>
        </div>
        <div class="tsvp-einnahme">
            <span>Nicht-Mitglieder</span>
            <label>Anzahl<input type="number" name="nicht_anz" min="0" value="0" data-kurs-anz></label>
            <span class="tsvp-einnahme__x">×</span>
            <label>Betrag je Person (€)<input type="number" name="nicht_betrag" min="0" step="0.01" inputmode="decimal" placeholder="0,00" data-kurs-betrag></label>
            <strong data-kurs-zeile>0,00 €</strong>
        </div>
        <div class="tsvp-total"><span>Summe Einnahmen</span><strong class="tsvp-total__eur" data-kurs-summe>0,00 €</strong></div>
        <div class="tsvp-notice tsvp-notice--warn">Die Einnahmen werden auf das Vereinskonto eingezahlt: <strong><?php echo esc_html(tsvp_vereinskonto()); ?></strong></div>

        <label>Bemerkung <small>optional</small><textarea name="bemerkung" rows="2"></textarea></label>
        <?php tsvp_sig_feld('Unterschrift Kursleitung'); ?>
        <label class="tsvp-check"><input type="checkbox" required> Ich bestätige, dass meine Angaben vollständig und richtig sind.</label>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary" data-sig-pflicht>Kursabrechnung einreichen</button></div>
    </form>
    <?php
}

function tsvp_view_kurs_detail($u, $id)
{
    $row = tsvp_get_kurs($id);
    tsvp_back('Kursabrechnungen', ['bereich' => 'kurse']);
    if (!tsvp_kann_sehen($u, $row)) {
        tsvp_empty('Nicht gefunden', 'Diese Kursabrechnung gibt es nicht oder du darfst sie nicht sehen.');
        return;
    }
    $labels = tsvp_status_kurs();
    $bearb  = $row->bearbeitet_von ? tsvp_get_benutzer($row->bearbeitet_von) : null;
    $frei   = $row->freigabe_von ? tsvp_get_benutzer($row->freigabe_von) : null;
    ?>
    <div class="tsvp-pagehead">
        <div><h2><?php echo esc_html($row->bezeichnung); ?></h2>
            <p class="tsvp-muted">Kursabrechnung · <?php echo esc_html(tsvp_abteilung_name($row->abteilung_id)); ?></p></div>
        <div class="tsvp-pagehead__actions"><?php echo tsvp_badge($row->status, $labels); ?>
            <button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button></div>
    </div>
    <?php if (function_exists('tsvp_druck_kopf')) {
        tsvp_druck_kopf('Kursabrechnung', (string) $row->bezeichnung, ['Kursleitung' => $row->kursleiter, 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Beleg-Nr.' => 'K-' . $row->id, 'Status' => $labels[$row->status] ?? '']);
    } ?>
    <div class="tsvp-card">
        <dl class="tsvp-meta tsvp-meta--auf">
            <div><dt>Kursleitung</dt><dd><?php echo esc_html($row->kursleiter); ?></dd></div>
            <div><dt>Eingereicht von</dt><dd><?php echo esc_html($row->person); ?></dd></div>
            <div><dt>Wochentag &amp; Zeit</dt><dd><?php echo esc_html($row->wochentag . ', ' . $row->uhrzeit_von . '–' . $row->uhrzeit_bis . ' Uhr'); ?></dd></div>
            <div><dt>Termine</dt><dd><?php echo (int) $row->termine; ?></dd></div>
            <div><dt>Kursbeginn</dt><dd><?php echo esc_html(tsvp_datum($row->kursbeginn)); ?></dd></div>
            <div><dt>Kursende</dt><dd><?php echo esc_html(tsvp_datum($row->kursende)); ?></dd></div>
            <div><dt>Abrechnungsdatum</dt><dd><?php echo esc_html(tsvp_datum($row->abrechnungsdatum)); ?></dd></div>
            <div><dt>Eingereicht am</dt><dd><?php echo esc_html(tsvp_datum_utc($row->created_at, 'd.m.Y, H:i')); ?> Uhr</dd></div>
        </dl>
        <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-table--plain">
            <thead><tr><th>Gruppe</th><th class="num">Anzahl</th><th class="num">Betrag je Person</th><th class="num">Summe</th></tr></thead>
            <tbody>
                <tr><td>Mitglieder</td><td class="num"><?php echo (int) $row->mitglieder_anz; ?></td><td class="num"><?php echo esc_html(tsvp_money($row->mitglieder_betrag)); ?></td><td class="num"><?php echo esc_html(tsvp_money($row->mitglieder_anz * $row->mitglieder_betrag)); ?></td></tr>
                <tr><td>Nicht-Mitglieder</td><td class="num"><?php echo (int) $row->nicht_anz; ?></td><td class="num"><?php echo esc_html(tsvp_money($row->nicht_betrag)); ?></td><td class="num"><?php echo esc_html(tsvp_money($row->nicht_anz * $row->nicht_betrag)); ?></td></tr>
            </tbody>
            <tfoot><tr class="tsvp-table__total"><td colspan="3">Summe Einnahmen</td><td class="num"><?php echo esc_html(tsvp_money($row->gesamt)); ?></td></tr></tfoot>
        </table></div>
        <p class="tsvp-small tsvp-muted">Einzahlung auf das Vereinskonto <?php echo esc_html(tsvp_vereinskonto()); ?></p>
        <?php if ($row->bemerkung !== '') : ?>
            <div class="tsvp-note"><strong>Bemerkung</strong><p><?php echo nl2br(esc_html($row->bemerkung)); ?></p></div>
        <?php endif; ?>
        <?php $st_zeile = $bearb && !tsvp_vorstand_ohne_sig($row); // Vorstandsfreigabe steht schon unten bei den Unterschriften ?>
        <?php if ($row->kommentar !== '' || $st_zeile) : ?>
            <div class="tsvp-note tsvp-note--status"><?php if ($st_zeile) : ?><strong><?php echo esc_html(tsvp_status_text($labels[$row->status] ?? '', $row, $bearb)); ?></strong><?php endif; ?>
                <?php if ($row->kommentar !== '') : ?><p><?php echo nl2br(esc_html($row->kommentar)); ?></p><?php endif; ?></div>
        <?php endif; ?>
        <h3 class="tsvp-sec">Unterschriften</h3>
        <div class="tsvp-sigs">
            <?php
            tsvp_sig_anzeige($row->unterschrift, 'Kursleitung', $row->kursleiter);
            tsvp_sig_anzeige($row->unterschrift_freigabe, 'Abteilungsleitung', $frei ? $frei->name . ', ' . tsvp_datum_utc($row->freigabe_am) : 'noch offen');
            ?>
        </div>
    </div>
    <?php
    tsvp_status_box($u, $row, 'kurs');
}

/* ------------------------------------------------------------------ */
/* Übungsleiter-Abrechnung: Zwischenspeichern (Entwurf)                */
/* ------------------------------------------------------------------ */

function tsvp_abr_entwurf($uid)
{
    $e = get_option('tsvp_abr_entwurf_' . (int) $uid);
    return is_array($e) && !empty($e['tage']) ? $e : null;
}

function tsvp_abr_entwurf_loeschen($uid)
{
    delete_option('tsvp_abr_entwurf_' . (int) $uid);
}

/** Formular zwischenspeichern: nur Tage mit Stunden, dazu die übrigen Angaben. */
function tsvp_abr_entwurf_speichern($u)
{
    $zurueck = ['bereich' => 'abrechnungen', 'neu' => 1];
    if (tsvp_post('entwurf_verwerfen')) {
        tsvp_abr_entwurf_loeschen($u->id);
        tsvp_redirect((tsvp_post('zur_liste') ? ['bereich' => 'abrechnungen'] : $zurueck) + ['tsvp_msg' => 'entwurf_weg']);
    }
    $daten = (array) tsvp_post('datum', []);
    $stds  = (array) tsvp_post('stunden', []);
    $quals = (array) tsvp_post('qual', []);
    $vons  = (array) tsvp_post('von', []);
    $biss  = (array) tsvp_post('bis', []);
    $grs   = (array) tsvp_post('gruppe', []);   // Gruppen aus dem Hallenplan: Schlüssel „Datum|Gruppe“
    $oks   = (array) tsvp_post('ok', []);       // Haken „Stimmt“ (Vorschlag übernommen)
    $mini  = !empty($u->minijob);
    $alt   = tsvp_abr_entwurf($u->id);
    $tage  = [];
    foreach ($daten as $i => $d) {
        $d  = sanitize_text_field($d);
        $st = trim(sanitize_text_field($stds[$i] ?? ''));
        $v  = sanitize_text_field($vons[$i] ?? '');
        $b  = sanitize_text_field($biss[$i] ?? '');
        if ($mini) {
            $st = (string) tsvp_stunden_aus_zeit($v, $b);   // Minijob: Dauer aus Beginn und Ende
        }
        if (!tsvp_ist_datum($d) || $st === '' || count($tage) >= 400) {
            continue;
        }
        $h = tsvp_parse_amount($st);
        if ($h <= 0 || $h > 12) {
            continue;
        }
        $key = $d . (isset($grs[$i]) && $grs[$i] !== '' ? '|' . absint($grs[$i]) : '');
        $tage[$key] = ['std' => str_replace('.', ',', (string) $h), 'qual' => isset($quals[$i]) ? (string) absint($quals[$i]) : null, 'ok' => !empty($oks[$i])];
        if ($mini) {
            // Beginn/Ende und der Tag der ersten Erfassung (Nachweis der 7-Tage-Frist nach § 17 MiLoG)
            $tage[$key] += ['von' => $v, 'bis' => $b, 'erfasst' => $alt['tage'][$key]['erfasst'] ?? current_time('Y-m-d')];
        }
    }
    if (!$tage) {
        tsvp_abr_entwurf_loeschen($u->id);
        tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen']);
    }
    $jahr  = absint(tsvp_post('entwurf_jahr'));
    $monat = sanitize_text_field(tsvp_post('entwurf_monat'));
    if (absint(tsvp_post('abteilung_id', 0)) && (int) tsvp_post('abteilung_id') !== (int) $u->abteilung_id) {
        $zurueck['abt'] = absint(tsvp_post('abteilung_id'));
    }
    update_option('tsvp_abr_entwurf_' . (int) $u->id, [
        'tage'         => $tage,
        'jahr'         => $jahr ?: (int) current_time('Y'),
        'monat'        => preg_match('/^(0[1-9]|1[0-2])$/', $monat) ? $monat : '',
        'taetigkeit'   => mb_substr(sanitize_text_field(tsvp_post('taetigkeit_alle')), 0, 120),
        'abteilung_id' => absint(tsvp_post('abteilung_id', 0)),
        'fahrt'        => tsvp_post('fahrt') ? 1 : 0,
        'fahrt_tage'   => absint(tsvp_post('fahrt_tage')),
        'fahrt_km'     => sanitize_text_field(tsvp_post('fahrt_km')),
        'bemerkung'    => sanitize_textarea_field(tsvp_post('bemerkung')),
        'am'           => current_time('mysql'),
    ], false);
    tsvp_redirect($zurueck + ['tsvp_msg' => 'entwurf']);
}

/** Hinweis in der Abrechnungsliste: angefangene Abrechnung fortsetzen. */
function tsvp_abr_entwurf_hinweis($u)
{
    $e = tsvp_abr_entwurf($u->id);
    if (!$e) {
        return;
    }
    $std = 0;
    $tage = [];
    $monate = [];
    foreach ($e['tage'] as $k => $t) {
        $s = tsvp_parse_amount($t['std'] ?? '');
        if ($s > 0 || !empty($t['von'])) {
            $std += $s;
            $tag = substr((string) $k, 0, 10);
            $tage[$tag] = true;
            $monate[substr($tag, 0, 7)] = true;
        }
    }
    ksort($monate);
    $mt = array_map(function ($m) { return tsvp_monat($m); }, array_keys($monate));
    $abt = !empty($e['abteilung_id']) && function_exists('tsvp_person_abteilungen') && count(tsvp_person_abteilungen($u)) > 1 ? ' · ' . tsvp_abteilung_name($e['abteilung_id']) : '';
    $weiter = tsvp_link(['bereich' => 'abrechnungen', 'neu' => 1] + ($abt !== '' ? ['abt' => (int) $e['abteilung_id']] : []));
    ?>
    <div class="tsvp-notice tsvp-abentwurf tsvp-abentwurf--liste">
        <span><strong>Zwischenstand</strong> · <?php echo count($tage); ?> <?php echo count($tage) === 1 ? 'Tag' : 'Tage'; ?>, <?php echo esc_html(tsvp_num($std)); ?> Std.<?php echo $mt ? ' (' . esc_html(implode(', ', $mt)) . ')' : ''; ?><?php echo esc_html($abt); ?>
            <small class="tsvp-block">zuletzt gespeichert am <?php echo esc_html(mysql2date('d.m.Y, H:i', $e['am'])); ?> Uhr – noch nicht eingereicht</small></span>
        <span class="tsvp-abentwurf__knoepfe">
            <a class="tsvp-btn tsvp-btn--sm tsvp-btn--primary" href="<?php echo $weiter; ?>">Weitermachen</a>
            <form method="post" class="tsvp-form--inline"><?php tsvp_form_fields('abrechnung_speichern'); ?><input type="hidden" name="entwurf_verwerfen" value="1"><input type="hidden" name="zur_liste" value="1">
                <button type="submit" class="tsvp-btn tsvp-btn--sm tsvp-btn--ghost tsvp-abentwurf__loeschen" data-confirm="Zwischenstand wirklich löschen? Die eingetragenen Tage gehen verloren.">Löschen</button></form>
        </span>
    </div>
    <?php
}

/** Stundensatz einer Person für Anzeigen: Minijob-Satz, sonst Lizenz-Satz (Vorstand ohne Minijob: keiner). */
function tsvp_person_satz($p)
{
    if (!empty($p->minijob)) {
        return (float) ($p->minijob_satz ?? 0);
    }
    return ($p->rolle ?? '') === 'vorstand' ? 0.0 : (float) ($p->stundensatz ?? 0);
}

/** Mindestlohn und Minijob-Verdienstgrenze (monatlich) für ein Jahr. */
function tsvp_minijob_werte($jahr = null)
{
    $jahr  = (int) ($jahr ?: current_time('Y'));
    $werte = apply_filters('tsvp_minijob_werte', [
        2026 => [13.90, 603],
        2027 => [14.60, 633],
    ]);
    if (isset($werte[$jahr])) {
        return $werte[$jahr];
    }
    ksort($werte);
    return $jahr < array_key_first($werte) ? reset($werte) : end($werte);
}

/** Alle Monate (JJJJ-MM) eines Zeitraums: Monat, Quartal oder Bereich „JJJJ-MM:JJJJ-MM“. */
function tsvp_zeitraum_monate($zeitraum)
{
    $zeitraum = (string) $zeitraum;
    if (tsvp_ist_monat_zeitraum($zeitraum)) {
        return [$zeitraum];
    }
    if (tsvp_ist_quartal($zeitraum)) {
        $m1 = ((int) substr($zeitraum, -1) - 1) * 3 + 1;
        return [sprintf('%s-%02d', substr($zeitraum, 0, 4), $m1), sprintf('%s-%02d', substr($zeitraum, 0, 4), $m1 + 1), sprintf('%s-%02d', substr($zeitraum, 0, 4), $m1 + 2)];
    }
    if (preg_match('/^(\d{4}-\d{2}):(\d{4}-\d{2})$/', $zeitraum, $r) && $r[1] <= $r[2]) {
        $out = [];
        for ($t = strtotime($r[1] . '-01 12:00:00'), $n = 0; date('Y-m', $t) <= $r[2] && $n < 36; $t = strtotime('+1 month', $t), $n++) {
            $out[] = date('Y-m', $t);
        }
        return $out;
    }
    return [];
}

/** Schlüssel für das Feld „monat“ aus den abgerechneten Monaten: Monat, Quartal oder Bereich. */
function tsvp_zeitraum_aus_monaten($monate)
{
    $monate = array_values(array_unique($monate));
    sort($monate);
    if (count($monate) === 1) {
        return $monate[0];
    }
    $q = array_unique(array_map(function ($m) { return substr($m, 0, 4) . '-Q' . (int) ceil((int) substr($m, 5, 2) / 3); }, $monate));
    if (count($q) === 1) {
        return reset($q);   // mehrere Monate aus einem Quartal (wie bisher)
    }
    return $monate[0] . ':' . end($monate);
}
