<?php
/**
 * Aufnahmeanträge aus dem Online-Formular (aufnahme-relay.php).
 *
 * Das Formular speichert die Anträge in aufnahme-data.json im Hauptverzeichnis
 * der Homepage, Unterschriften und PDFs in aufnahme-sigs/. Das Portal liest und
 * ändert genau diese Dateien – mit denselben Regeln wie das Relay.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ------------------------------------------------------------------ */
/* Daten                                                               */
/* ------------------------------------------------------------------ */

/** Ordner, in dem aufnahme-relay.php liegt (Standard: Hauptverzeichnis von WordPress). */
function tsvp_aufnahme_dir()
{
    $dir = defined('TSVP_AUFNAHME_DIR') ? TSVP_AUFNAHME_DIR : ABSPATH;
    return trailingslashit(apply_filters('tsvp_aufnahme_dir', $dir));
}

function tsvp_aufnahme_datei()
{
    return tsvp_aufnahme_dir() . 'aufnahme-data.json';
}

function tsvp_aufnahme_sig_dir()
{
    return tsvp_aufnahme_dir() . 'aufnahme-sigs/';
}

/** Abteilungen mit hinterlegter Abteilungsleitung im Relay (Namen exakt wie im Formular). */
function tsvp_aufnahme_al_sportarten()
{
    return apply_filters('tsvp_aufnahme_al_sportarten', [
        'Badminton', 'Bogensport', 'Leichtathletik', 'Fußball', 'Schwimmen',
        'Volleyball', 'Prävention + Reha', 'Turnen', 'Eltern / Kind Turnen',
    ]);
}

function tsvp_aufnahme_status_labels()
{
    return [
        'neu'            => 'Neu',
        'in_bearbeitung' => 'In Bearbeitung',
        'aufgenommen'    => 'Aufgenommen',
        'abgelehnt'      => 'Abgelehnt',
    ];
}

/** Alle Anträge (neueste zuerst). */
function tsvp_aufnahme_alle()
{
    $f = tsvp_aufnahme_datei();
    if (!is_readable($f)) {
        return [];
    }
    $d = json_decode((string) file_get_contents($f), true);
    if (!is_array($d)) {
        return [];
    }
    $d = array_values(array_filter($d, 'is_array'));
    usort($d, function ($a, $b) {
        return strcmp((string) ($b['eingegangen'] ?? ''), (string) ($a['eingegangen'] ?? ''));
    });
    return $d;
}

function tsvp_aufnahme_id_ok($id)
{
    return is_string($id) && $id !== '' && strlen($id) < 64 && preg_match('/^[A-Za-z0-9.]+$/', $id);
}

function tsvp_aufnahme_get($id)
{
    if (!tsvp_aufnahme_id_ok($id)) {
        return null;
    }
    foreach (tsvp_aufnahme_alle() as $e) {
        if (($e['id'] ?? '') === $id) {
            return $e;
        }
    }
    return null;
}

/**
 * Ändert einen Antrag mit Dateisperre. $fn bekommt den Eintrag per Referenz und
 * gibt false zurück, um ihn zu löschen. Liefert den geänderten Eintrag oder null.
 */
function tsvp_aufnahme_aendern($id, callable $fn)
{
    $f = tsvp_aufnahme_datei();
    if (!tsvp_aufnahme_id_ok($id) || !is_file($f)) {
        return null;
    }
    $h = fopen($f, 'c+');
    if (!$h) {
        return null;
    }
    flock($h, LOCK_EX);
    $d = json_decode((string) stream_get_contents($h), true);
    $d = is_array($d) ? $d : [];
    $treffer = null;
    foreach ($d as $i => $e) {
        if (is_array($e) && ($e['id'] ?? '') === $id) {
            if ($fn($e) === false) {
                unset($d[$i]);
                $treffer = $e + ['_geloescht' => true];
            } else {
                $d[$i]   = $e;
                $treffer = $e;
            }
            break;
        }
    }
    if ($treffer !== null) {
        ftruncate($h, 0);
        rewind($h);
        fwrite($h, json_encode(array_values($d), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        fflush($h);
    }
    flock($h, LOCK_UN);
    fclose($h);
    return $treffer;
}

/** Abteilungen, die für den Antrag zustimmen müssen. */
function tsvp_aufnahme_noetig($e)
{
    $al  = tsvp_aufnahme_al_sportarten();
    $out = [];
    foreach ((array) ($e['sportarten'] ?? []) as $s) {
        if (in_array($s, $al, true) && !in_array($s, $out, true)) {
            $out[] = $s;
        }
    }
    return $out;
}

/** Abteilungen, deren Zustimmung noch fehlt. */
function tsvp_aufnahme_offen($e)
{
    $done = (array) ($e['freigaben'] ?? []);
    return array_values(array_filter(tsvp_aufnahme_noetig($e), function ($s) use ($done) {
        return !isset($done[$s]);
    }));
}

/**
 * Stand der Abteilungsleitungs-Freigaben je Sportart:
 * [['sportart' => …, 'ok' => bool, 'am' => ISO-Zeit, 'von' => Name|''], …]
 */
function tsvp_aufnahme_al_stand($e)
{
    $done = (array) ($e['freigaben'] ?? []);
    $wer  = [];
    foreach ((array) ($e['freigabe_portal'] ?? []) as $f) {
        foreach ((array) ($f['abteilungen'] ?? []) as $s) {
            $wer[$s] = $f['von'] ?? '';
        }
    }
    $out = [];
    foreach (tsvp_aufnahme_noetig($e) as $s) {
        $out[] = ['sportart' => $s, 'ok' => isset($done[$s]), 'am' => $done[$s] ?? '', 'von' => $wer[$s] ?? ''];
    }
    return $out;
}

/** Kurzanzeige der AL-Freigaben als kleine Marken (für Liste und Detail). */
function tsvp_aufnahme_al_marken($e, $mit_details = false)
{
    $stand = tsvp_aufnahme_al_stand($e);
    if (!$stand) {
        return '<span class="tsvp-alfg tsvp-alfg--keine">keine AL-Freigabe nötig</span>';
    }
    $out = '';
    foreach ($stand as $s) {
        $text = ($s['ok'] ? '✓ ' : '⏳ ') . $s['sportart'];
        $titel = $s['ok']
            ? 'Freigegeben' . ($s['von'] ? ' von ' . $s['von'] : '') . ($s['am'] ? ' am ' . tsvp_aufnahme_zeit($s['am']) : '')
            : 'Abteilungsleitung hat noch nicht freigegeben';
        $out .= '<span class="tsvp-alfg ' . ($s['ok'] ? 'is-ok' : 'is-offen') . '" title="' . esc_attr($titel) . '">' . esc_html($text);
        if ($mit_details) {
            $out .= '<small>' . esc_html($s['ok'] ? trim(($s['von'] ? $s['von'] . ' · ' : '') . tsvp_aufnahme_zeit($s['am'])) : 'noch nicht freigegeben') . '</small>';
        }
        $out .= '</span>';
    }
    if (!empty($e['freigabe_durch_vorstand'])) {
        $out .= '<span class="tsvp-alfg tsvp-alfg--vorstand">durch Vorstand freigegeben</span>';
    }
    return $out;
}

/** Wartet der Antrag noch auf Abteilungsleitungen? (wie im Vorstands-Dashboard) */
function tsvp_aufnahme_wartet($e)
{
    return array_key_exists('freigegeben', $e) && $e['freigegeben'] === false;
}

function tsvp_aufnahme_norm($s)
{
    $s = mb_strtolower((string) $s);
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    return preg_replace('/[^a-z]/', '', $s);
}

/** Welche Sportarten aus dem Formular gehören zu einer Portal-Abteilung? */
function tsvp_aufnahme_sportarten_fuer($abteilung_id)
{
    $name = tsvp_abteilung_name($abteilung_id);
    $n    = tsvp_aufnahme_norm($name);
    if ($n === '') {
        return [];
    }
    $out = [];
    foreach (tsvp_aufnahme_al_sportarten() as $s) {
        $sn = tsvp_aufnahme_norm($s);
        $passt = strpos($sn, $n) !== false || strpos($n, $sn) !== false
            || (strpos($n, 'reha') !== false && strpos($sn, 'reha') !== false)
            || ($n === 'fussball' && $sn === 'fussball');
        if ($passt) {
            $out[] = $s;
        }
    }
    return apply_filters('tsvp_aufnahme_sportarten_fuer', $out, $abteilung_id, $name);
}

/* ------------------------------------------------------------------ */
/* Rechte                                                              */
/* ------------------------------------------------------------------ */

function tsvp_darf_aufnahmen($u)
{
    return tsvp_darf_verwalten($u);
}

/** Sportarten, für die $u zuständig ist (Vorstand: alle = null). */
function tsvp_aufnahme_meine_sportarten($u)
{
    if (tsvp_is_vorstand($u)) {
        return null;
    }
    if (tsvp_is_al($u) && $u->abteilung_id) {
        return tsvp_aufnahme_sportarten_fuer($u->abteilung_id);
    }
    return [];
}

function tsvp_kann_aufnahme_sehen($u, $e)
{
    if (!$u || !$e || !tsvp_darf_aufnahmen($u)) {
        return false;
    }
    $meine = tsvp_aufnahme_meine_sportarten($u);
    if ($meine === null) {
        return true;
    }
    return (bool) array_intersect($meine, (array) ($e['sportarten'] ?? []));
}

/** Sportarten, die $u bei diesem Antrag noch freigeben kann. */
function tsvp_aufnahme_kann_freigeben($u, $e)
{
    if (!tsvp_kann_aufnahme_sehen($u, $e) || ($e['freigegeben'] ?? null) === true || ($e['status'] ?? '') === 'abgelehnt') {
        return [];
    }
    $offen = tsvp_aufnahme_offen($e);
    $meine = tsvp_aufnahme_meine_sportarten($u);
    return $meine === null ? $offen : array_values(array_intersect($offen, $meine));
}

/** Status aus Sicht einer Abteilungsleitung (wie im Abteilungs-Dashboard). */
function tsvp_aufnahme_al_status($u, $e)
{
    if (($e['freigegeben'] ?? null) === true) {
        return 'freigegeben';
    }
    $meine = (array) tsvp_aufnahme_meine_sportarten($u);
    $done  = (array) ($e['freigaben'] ?? []);
    $eigen = array_intersect($meine, tsvp_aufnahme_noetig($e));
    if ($eigen && !array_diff($eigen, array_keys($done))) {
        return 'freigegeben';
    }
    if (($e['status'] ?? '') === 'abgelehnt') {
        return 'abgelehnt';
    }
    return 'ausstehend';
}

/* ------------------------------------------------------------------ */
/* Aktionen                                                            */
/* ------------------------------------------------------------------ */

function tsvp_aufnahme_zurueck($id, $msg)
{
    tsvp_redirect(array_filter(['bereich' => 'aufnahmen', 'aid' => $id, 'tsvp_msg' => $msg]));
}

function tsvp_action_aufnahme_freigabe($u)
{
    $id = sanitize_text_field(tsvp_post('aid'));
    $e  = tsvp_aufnahme_get($id);
    $kann = $e ? tsvp_aufnahme_kann_freigeben($u, $e) : [];
    if (!$kann) {
        tsvp_aufnahme_zurueck($id, 'keine_rechte');
    }
    $neu = tsvp_aufnahme_freigabe_speichern($id, $kann, $u->name, tsvp_is_vorstand($u));
    if (!$neu) {
        tsvp_aufnahme_zurueck($id, 'aufnahme_fehler');
    }
    tsvp_aufnahme_zurueck($id, ($neu['freigegeben'] ?? null) === true ? 'aufnahme_frei' : 'aufnahme_teil');
}

/**
 * Freigabe für die Sportarten $kann speichern; ist der Antrag damit komplett, wird der Vorstand informiert.
 * Liefert den geänderten Antrag oder null.
 */
function tsvp_aufnahme_freigabe_speichern($id, $kann, $von, $vorstand = false)
{
    $neu = tsvp_aufnahme_aendern($id, function (&$e) use ($kann, $vorstand, $von) {
        $f = (array) ($e['freigaben'] ?? []);
        foreach ($kann as $s) {
            if (!isset($f[$s])) {
                $f[$s] = date('c');
            }
        }
        $e['freigaben'] = $f;
        if ($vorstand) {
            $e['freigabe_durch_vorstand'] = true;
        }
        $e['freigabe_portal'][] = ['von' => $von, 'am' => date('c'), 'abteilungen' => array_values($kann)];
        if (!tsvp_aufnahme_offen($e)) {
            $e['freigegeben']     = true;
            $e['freigegeben_am']  = date('c');
            $e['freigegeben_abt'] = $vorstand ? 'Vorstand' : (implode(', ', array_keys($f)) ?: implode(', ', $kann));
        }
    });
    if ($neu && ($neu['freigegeben'] ?? null) === true) {
        $sports = implode(', ', (array) ($neu['sportarten'] ?? []));
        tsvp_mail(
            apply_filters('tsvp_aufnahme_vorstand_mail', 'info@tsv-much.de'),
            'Aufnahmeantrag freigegeben – ' . ($neu['name'] ?? ''),
            [
                'titel'  => 'Neues Mitglied freigegeben',
                'text'   => ['Der Aufnahmeantrag von ' . ($neu['name'] ?? '') . ' ist freigegeben'
                    . ($vorstand ? ' (durch den Vorstand).' : ' – alle beteiligten Abteilungen haben zugestimmt.')
                    . ' Das Mitglied kann jetzt in der Mitgliederverwaltung angelegt werden.'],
                'fakten' => [
                    'Name'            => $neu['name'] ?? '',
                    'Sportart'        => $sports,
                    'Mitglied ab'     => tsvp_aufnahme_datum($neu['mitglied_beginn'] ?? ''),
                    'Freigegeben von' => $von,
                ],
                'button' => ['Antrag öffnen', tsvp_page_url(['bereich' => 'aufnahmen', 'aid' => $id])],
                'ton'    => 'ok',
            ]
        );
    }
    return $neu;
}

/* ------------------------------------------------------------------ */
/* Persönlicher Freigabe-Link (für Abteilungsleitungen ohne Zugang)    */
/* ------------------------------------------------------------------ */

if (!defined('TSVP_AUFNAHME_LINK_TAGE')) {
    define('TSVP_AUFNAHME_LINK_TAGE', 30);
}

/** Neuen Link anlegen: gilt nur für diesen Antrag und nur für die genannten Sportarten. */
function tsvp_aufnahme_link_neu($id, $an, $sportarten)
{
    $token = bin2hex(random_bytes(24));
    $ok = tsvp_aufnahme_aendern($id, function (&$e) use ($token, $an, $sportarten) {
        $links = (array) ($e['freigabe_links'] ?? []);
        foreach ($links as $h => $l) {   // abgelaufene aufräumen
            if (($l['bis'] ?? 0) < time() - 30 * DAY_IN_SECONDS) {
                unset($links[$h]);
            }
        }
        $links[hash('sha256', $token)] = [
            'an'         => $an,
            'sportarten' => array_values($sportarten),
            'erstellt'   => date('c'),
            'bis'        => time() + TSVP_AUFNAHME_LINK_TAGE * DAY_IN_SECONDS,
        ];
        $e['freigabe_links'] = $links;
    });
    return $ok ? $token : '';
}

function tsvp_aufnahme_link_url($token)
{
    return tsvp_page_url(['aufnahme' => $token]);
}

/** [Antrag, Link-Daten, Hash] zu einem gültigen, unbenutzten Link – sonst null. */
function tsvp_aufnahme_by_link($token)
{
    if (!preg_match('/^[a-f0-9]{48}$/', (string) $token)) {
        return null;
    }
    $h = hash('sha256', $token);
    foreach (tsvp_aufnahme_alle() as $e) {
        $l = $e['freigabe_links'][$h] ?? null;
        if (is_array($l) && empty($l['genutzt']) && (int) ($l['bis'] ?? 0) > time()) {
            return [$e, $l, $h];
        }
    }
    return null;
}

/** Sportarten des Links, die bei diesem Antrag noch offen sind. */
function tsvp_aufnahme_link_offen($e, $l)
{
    return array_values(array_intersect((array) ($l['sportarten'] ?? []), tsvp_aufnahme_offen($e)));
}

/** Freigabe über den persönlichen Link – ohne Anmeldung, nur dieser Antrag. */
function tsvp_action_aufnahme_link()
{
    $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
    $x = tsvp_aufnahme_by_link($token);
    if (!$x || ($x[0]['status'] ?? '') === 'abgelehnt') {
        tsvp_redirect(['aufnahme' => 'ungueltig']);
    }
    list($e, $l, $h) = $x;
    $kann = tsvp_aufnahme_link_offen($e, $l);
    $neu  = $kann ? tsvp_aufnahme_freigabe_speichern($e['id'], $kann, 'Abteilungsleitung per E-Mail-Link (' . ($l['an'] ?? '') . ')') : $e;
    tsvp_aufnahme_aendern($e['id'], function (&$e) use ($h) {
        $e['freigabe_links'][$h]['genutzt'] = date('c');
    });
    tsvp_redirect(['aufnahme_fertig' => $neu && ($neu['freigegeben'] ?? null) === true ? 'komplett' : 'teil']);
}

/** Öffentliche Seite zum persönlichen Freigabe-Link. */
function tsvp_view_aufnahme_link()
{
    echo '<div class="tsvp-linkseite">';
    echo '<div class="tsvp-auth__brand tsvp-linkseite__brand"><img class="tsvp-logo" src="' . esc_url(TSVP_URL . 'assets/logo.png') . '" alt="TSV Much" width="47" height="64"><div><strong>Vereinsportal</strong><span>' . esc_html(get_bloginfo('name')) . '</span></div></div>';
    if (isset($_GET['aufnahme_fertig'])) {
        $komplett = $_GET['aufnahme_fertig'] === 'komplett';
        echo '<div class="tsvp-card tsvp-linkseite__fertig"><h2>Vielen Dank!</h2>'
            . '<p>' . ($komplett ? 'Deine Freigabe ist gespeichert. Der Antrag ist damit vollständig freigegeben und der Vorstand wurde informiert.'
                : 'Deine Freigabe ist gespeichert. Der Antrag wartet noch auf die Zustimmung einer weiteren Abteilung.') . '</p>'
            . '<p class="tsvp-muted">Du kannst dieses Fenster jetzt schließen.</p></div></div>';
        return;
    }
    $token = sanitize_text_field(wp_unslash($_GET['aufnahme']));
    $x = tsvp_aufnahme_by_link($token);
    if (!$x || ($x[0]['status'] ?? '') === 'abgelehnt') {
        echo '<div class="tsvp-card tsvp-linkseite__fertig"><h2>Link nicht mehr gültig</h2>'
            . '<p>Dieser Link ist abgelaufen, wurde schon benutzt oder der Antrag ist bereits erledigt.</p>'
            . '<p class="tsvp-muted">Bei Fragen wende dich bitte an den Vorstand (info@tsv-much.de).</p></div></div>';
        return;
    }
    list($e, $l) = $x;
    $offen = tsvp_aufnahme_link_offen($e, $l);
    $d = (array) ($e['daten'] ?? []);
    $p = (array) ($d['person'] ?? []);
    $k = (array) ($d['kind'] ?? []);
    $feld = function ($label, $wert) {
        $wert = trim((string) $wert);
        echo '<div><dt>' . esc_html($label) . '</dt><dd>' . ($wert === '' ? '<span class="tsvp-muted">–</span>' : esc_html($wert)) . '</dd></div>';
    };
    tsvp_notice();
    ?>
    <div class="tsvp-pagehead"><div><h2><?php echo esc_html($e['name'] ?? 'Aufnahmeantrag'); ?></h2>
        <p class="tsvp-muted">Aufnahmeantrag · <?php echo esc_html(implode(', ', (array) ($e['sportarten'] ?? []))); ?> · eingegangen am <?php echo esc_html(tsvp_aufnahme_zeit($e['eingegangen'] ?? '')); ?> Uhr</p></div></div>
    <div class="tsvp-alstand is-offen"><div class="tsvp-alstand__kopf">
        <strong><?php echo $offen ? 'Bitte prüfen und für ' . esc_html(implode(' und ', $offen)) . ' freigeben' : 'Bereits freigegeben'; ?></strong>
        <span>Über diesen Link kannst du nur diesen einen Antrag ansehen und freigeben.</span>
    </div></div>
    <div class="tsvp-card">
        <h3 class="tsvp-sec">Persönliche Daten</h3>
        <dl class="tsvp-meta tsvp-meta--auf"><?php
            $feld('Vorname', $p['vorname'] ?? '');
            $feld('Nachname', $p['name'] ?? '');
            $feld('Geburtsdatum', !empty($p['gebDatum']) ? tsvp_aufnahme_datum($p['gebDatum']) : '');
            $feld('Wohnort', trim(($p['plz'] ?? '') . ' ' . ($p['ort'] ?? '')));
            $feld('E-Mail', $p['email'] ?? ($e['email'] ?? ''));
            $feld('Telefon', $p['telefon'] ?? ($e['telefon'] ?? ''));
        ?></dl>
        <?php if (trim((string) ($k['vorname'] ?? '') . ($k['gebDatum'] ?? '')) !== '') : ?>
            <h3 class="tsvp-sec">Kind</h3>
            <dl class="tsvp-meta tsvp-meta--auf"><?php
                $feld('Vorname', $k['vorname'] ?? '');
                $feld('Nachname', ($k['name'] ?? '') !== '' ? $k['name'] : ($p['name'] ?? ''));
                $feld('Geburtsdatum', !empty($k['gebDatum']) ? tsvp_aufnahme_datum($k['gebDatum']) : '');
            ?></dl>
        <?php endif; ?>
        <h3 class="tsvp-sec">Mitgliedschaft</h3>
        <dl class="tsvp-meta tsvp-meta--auf"><?php
            $feld('Sportarten', implode(', ', (array) ($e['sportarten'] ?? [])));
            $feld('Mitglied ab', tsvp_aufnahme_datum($e['mitglied_beginn'] ?? ''));
        ?></dl>
    </div>
    <?php if ($offen) : ?>
        <form method="post" class="tsvp-card tsvp-aufn-linkfrei">
            <?php tsvp_form_fields('aufnahme_link'); ?>
            <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
            <p>Mit der Freigabe bestätigst du, dass die Person in <?php echo esc_html(implode(' und ', $offen)); ?> aufgenommen werden kann. Danach legt der Vorstand die Mitgliedschaft an.</p>
            <button class="tsvp-btn tsvp-btn--primary" type="submit" data-confirm="Antrag von „<?php echo esc_attr($e['name'] ?? ''); ?>“ für <?php echo esc_attr(implode(' und ', $offen)); ?> freigeben?">Antrag freigeben</button>
            <p class="tsvp-small tsvp-muted">Stimmt etwas nicht? Dann gib den Antrag nicht frei und melde dich beim Vorstand (info@tsv-much.de).</p>
        </form>
    <?php endif;
    echo '</div>';
}

function tsvp_action_aufnahme_status($u)
{
    $id     = sanitize_text_field(tsvp_post('aid'));
    $status = sanitize_key(tsvp_post('status'));
    $e      = tsvp_aufnahme_get($id);
    if (!$e || !tsvp_kann_aufnahme_sehen($u, $e) || !isset(tsvp_aufnahme_status_labels()[$status])) {
        tsvp_aufnahme_zurueck($id, 'keine_rechte');
    }
    // Abteilungsleitungen dürfen nur ablehnen (wie im Abteilungs-Dashboard).
    if (!tsvp_is_vorstand($u) && $status !== 'abgelehnt') {
        tsvp_aufnahme_zurueck($id, 'keine_rechte');
    }
    $ok = tsvp_aufnahme_aendern($id, function (&$e) use ($status, $u) {
        $e['status'] = $status;
        $e['status_portal'] = ['von' => $u->name, 'am' => date('c')];
    });
    tsvp_aufnahme_zurueck($id, $ok ? 'status' : 'aufnahme_fehler');
}

function tsvp_action_aufnahme_geladen($u)
{
    $id   = sanitize_text_field(tsvp_post('aid'));
    $e    = tsvp_aufnahme_get($id);
    if (!$e || !tsvp_is_vorstand($u)) {
        tsvp_aufnahme_zurueck($id, 'keine_rechte');
    }
    $wert = tsvp_post('wert') === '1';
    tsvp_aufnahme_aendern($id, function (&$e) use ($wert) {
        $e['heruntergeladen'] = $wert ? date('c') : null;
    });
    tsvp_aufnahme_zurueck($id, 'gespeichert');
}

function tsvp_action_aufnahme_loeschen($u)
{
    $id = sanitize_text_field(tsvp_post('aid'));
    $e  = tsvp_aufnahme_get($id);
    if (!$e || !tsvp_is_vorstand($u)) {
        tsvp_aufnahme_zurueck($id, 'keine_rechte');
    }
    $weg = tsvp_aufnahme_entfernen($id);
    tsvp_redirect(['bereich' => 'aufnahmen', 'tsvp_msg' => $weg ? 'geloescht' : 'aufnahme_fehler']);
}

/** E-Mail-Adressen der Abteilungsleitungen, die für die offenen Sportarten noch zustimmen müssen. */
function tsvp_aufnahme_al_adressen($e, &$ohne_konto = [])
{
    global $wpdb;
    // Rückfall: Adressen wie im bisherigen Aufnahme-Relay, falls im Portal keine Leitung zugeordnet ist
    $relay = apply_filters('tsvp_aufnahme_relay_al_mails', [
        'Badminton' => 'gertz.florian@googlemail.com', 'Bogensport' => 'volkerwende@gmx.de', 'Leichtathletik' => 'h.topmann@freenet.de',
        'Fußball' => 'saso3@freenet.de', 'Schwimmen' => 'urte.schaudinn@yahoo.de', 'Volleyball' => 'frank.stommel@baucon-koeln.de',
        'Prävention + Reha' => 'b.tuchel@gmx.de', 'Turnen' => 'kinderturnen@web.de', 'Eltern / Kind Turnen' => 'kinderturnen@web.de',
    ]);
    $rollen = tsvp_al_rollen();
    $adressen = [];
    foreach (tsvp_aufnahme_offen($e) as $sport) {
        $gefunden = false;
        foreach (tsvp_abteilungen() as $abt_id => $name) {
            if (!in_array($sport, tsvp_aufnahme_sportarten_fuer($abt_id), true)) {
                continue;
            }
            $leute = $wpdb->get_results($wpdb->prepare(
                'SELECT email, pass_hash FROM ' . tsvp_t('benutzer') . ' WHERE aktiv = 1 AND abteilung_id = %d AND rolle IN (' . implode(',', array_fill(0, count($rollen), '%s')) . ')',
                array_merge([$abt_id], $rollen)
            ));
            foreach ((array) $leute as $l) {
                if (is_email($l->email)) {
                    $adressen[strtolower($l->email)][] = $sport;
                    if ((string) $l->pass_hash === '') {
                        $ohne_konto[strtolower($l->email)] = true;   // eingeladen, aber noch kein Passwort gesetzt
                    }
                    $gefunden = true;
                }
            }
        }
        if (!$gefunden && !empty($relay[$sport]) && is_email($relay[$sport])) {
            $adressen[strtolower($relay[$sport])][] = $sport;
            $ohne_konto[strtolower($relay[$sport])] = true;
        }
    }
    return array_map('array_unique', $adressen);
}

/** Vorstand erinnert die Abteilungsleitung(en) an einen offenen Aufnahmeantrag. */
function tsvp_action_aufnahme_erinnern($u)
{
    $id = sanitize_text_field(tsvp_post('aid'));
    $e  = tsvp_aufnahme_get($id);
    if (!$e || !tsvp_is_vorstand($u)) {
        tsvp_aufnahme_zurueck($id, 'keine_rechte');
    }
    $ohne_konto = [];
    $adressen = tsvp_aufnahme_al_adressen($e, $ohne_konto);
    if (!$adressen) {
        tsvp_aufnahme_zurueck($id, 'aufn_erinnert_niemand');
    }
    $tage = !empty($e['eingegangen']) ? (int) floor((time() - strtotime($e['eingegangen'])) / DAY_IN_SECONDS) : 0;
    $n = 0;
    foreach ($adressen as $an => $sports) {
        global $wpdb;
        $link = isset($ohne_konto[$an]) ? tsvp_aufnahme_link_neu($id, $an, $sports) : '';
        $vorname = (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . tsvp_t('benutzer') . ' WHERE email = %s LIMIT 1', $an));
        $ok = tsvp_mail($an, 'Erinnerung: Aufnahmeantrag wartet auf deine Freigabe – ' . ($e['name'] ?? ''), [
            'titel'  => 'Aufnahmeantrag wartet auf deine Freigabe',
            'name'   => $vorname,
            'text'   => [
                ($vorname !== '' ? 'der' : 'Der') . ' Aufnahmeantrag von ' . ($e['name'] ?? '') . ' wartet' . ($tage > 1 ? ' seit ' . $tage . ' Tagen' : '') . ' noch auf die Freigabe deiner Abteilung.',
                'Bitte prüfe den Antrag und gib ihn frei, damit das neue Mitglied angelegt werden kann.',
            ],
            'fakten' => [
                'Name'        => $e['name'] ?? '',
                'Sportart'    => implode(', ', $sports),
                'Mitglied ab' => tsvp_aufnahme_datum($e['mitglied_beginn'] ?? ''),
                'Eingegangen' => tsvp_aufnahme_zeit($e['eingegangen'] ?? '') . ' Uhr',
                'Erinnert von' => $u->name,
            ],
            // Ohne Portal-Zugang: persönlicher Link nur für diesen Antrag und diese Sportart(en)
            'button' => $link !== ''
                ? ['Antrag prüfen & freigeben', tsvp_aufnahme_link_url($link)]
                : ['Antrag prüfen & freigeben', tsvp_page_url(['bereich' => 'aufnahmen', 'aid' => $id])],
            'hinweis' => $link !== ''
                ? 'Dieser persönliche Link gilt nur für diesen einen Antrag, ' . TSVP_AUFNAHME_LINK_TAGE . ' Tage lang und ohne Anmeldung.'
                : 'Falls du nicht angemeldet bist, melde dich mit deinem Vereinsportal-Zugang an – danach öffnet sich der Antrag direkt.',
            'ton'    => 'warn',
        ]);
        $n += $ok ? 1 : 0;
    }
    tsvp_aufnahme_aendern($id, function (&$e) use ($u, $adressen) {
        $e['erinnert_portal'][] = ['von' => $u->name, 'am' => date('c'), 'an' => array_keys($adressen)];
    });
    tsvp_aufnahme_zurueck($id, $n ? 'aufn_erinnert' : 'aufnahme_fehler');
}

/** Antrag samt Unterschriften und PDF löschen. */
function tsvp_aufnahme_entfernen($id)
{
    $weg = tsvp_aufnahme_aendern($id, function (&$e) {
        return false;
    });
    if ($weg) {
        foreach (['sigMitglied', 'sigSEPA'] as $typ) {
            $f = tsvp_aufnahme_sig_dir() . $id . '_' . $typ . '.png';
            if (is_file($f)) {
                unlink($f);
            }
        }
        $pdf = tsvp_aufnahme_sig_dir() . $id . '_antrag.pdf';
        if (is_file($pdf)) {
            unlink($pdf);
        }
    }
    return (bool) $weg;
}

/** Ausgewählte IDs aus einer Anfrage (Array), nur gültige und höchstens 500. */
function tsvp_aufnahme_ids($roh)
{
    $ids = [];
    foreach ((array) $roh as $x) {
        $x = sanitize_text_field(wp_unslash((string) $x));
        if (tsvp_aufnahme_id_ok($x)) {
            $ids[$x] = true;
        }
    }
    return array_slice(array_keys($ids), 0, 500);
}

/** Vorstand: mehrere Anträge auf einmal – Status setzen, als geladen markieren oder löschen. */
function tsvp_action_aufnahme_sammel($u)
{
    $was = sanitize_key(tsvp_post('was'));
    $ids = tsvp_aufnahme_ids($_POST['ids'] ?? []);
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect(['bereich' => 'aufnahmen', 'tsvp_msg' => 'keine_rechte']);
    }
    $n = 0;
    foreach ($ids as $id) {
        if ($was === 'loeschen') {
            $n += tsvp_aufnahme_entfernen($id) ? 1 : 0;
        } elseif (isset(tsvp_aufnahme_status_labels()[$was])) {
            $n += tsvp_aufnahme_aendern($id, function (&$e) use ($was, $u) {
                $e['status'] = $was;
                $e['status_portal'] = ['von' => $u->name, 'am' => date('c')];
            }) ? 1 : 0;
        }
    }
    $msg = !$n ? 'aufnahme_fehler' : ($was === 'loeschen' ? 'aufn_sammel_geloescht' : 'aufn_sammel_status');
    tsvp_redirect(['bereich' => 'aufnahmen', 'tsvp_msg' => $msg, 'n' => $n]);
}

/** Mehrere Antrags-PDFs auf einmal: eins direkt, mehrere als ZIP. */
function tsvp_aufnahme_pdfs($u)
{
    $dateien = [];
    foreach (tsvp_aufnahme_ids($_GET['ids'] ?? []) as $id) {
        $e = tsvp_aufnahme_get($id);
        $f = tsvp_aufnahme_sig_dir() . $id . '_antrag.pdf';
        if (!$e || !tsvp_kann_aufnahme_sehen($u, $e) || !is_file($f)) {
            continue;
        }
        $name = 'Aufnahmeantrag_' . preg_replace('/[^A-Za-z0-9_-]/', '_', remove_accents((string) ($e['nachname'] ?? '') . '_' . ($e['vorname'] ?? '')));
        $n = 1;
        $basis = $name;
        while (isset($dateien[$name . '.pdf'])) {
            $name = $basis . '_' . (++$n);
        }
        $dateien[$name . '.pdf'] = $f;
        if (tsvp_is_vorstand($u) && empty($e['heruntergeladen'])) {
            tsvp_aufnahme_aendern($id, function (&$e) {
                $e['heruntergeladen'] = date('c');
            });
        }
    }
    if (!$dateien) {
        wp_die('Zu den ausgewählten Anträgen gibt es keine PDF-Dateien.', 'Vereinsportal', ['response' => 404, 'link_url' => tsvp_link(['bereich' => 'aufnahmen']), 'link_text' => 'Zurück']);
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    nocache_headers();
    header('X-Content-Type-Options: nosniff');
    if (count($dateien) === 1) {
        $pfad = reset($dateien);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . key($dateien) . '"');
        header('Content-Length: ' . filesize($pfad));
        readfile($pfad);
        exit;
    }
    if (!class_exists('ZipArchive')) {
        wp_die('Auf dem Server fehlt die ZIP-Funktion. Bitte die PDFs einzeln laden.', 'Vereinsportal', ['response' => 500]);
    }
    $tmp = wp_tempnam('aufnahmen.zip');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    foreach ($dateien as $name => $pfad) {
        $zip->addFile($pfad, $name);
    }
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="Aufnahmeantraege_' . wp_date('Y-m-d', time()) . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

/** Unterschrift oder PDF ausliefern (mit Rechteprüfung). */
function tsvp_aufnahme_download($u)
{
    $id  = isset($_GET['aid']) ? sanitize_text_field(wp_unslash($_GET['aid'])) : '';
    $typ = isset($_GET['typ']) ? sanitize_key($_GET['typ']) : '';
    $e   = tsvp_aufnahme_get($id);
    if (!$e || !tsvp_kann_aufnahme_sehen($u, $e)) {
        wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
    }
    $typen = ['sigmitglied' => ['sigMitglied', 'png'], 'sigsepa' => ['sigSEPA', 'png'], 'pdf' => ['antrag', 'pdf']];
    if (!isset($typen[$typ])) {
        wp_die('Ungültige Anfrage.', 'Vereinsportal', ['response' => 400]);
    }
    $path = tsvp_aufnahme_sig_dir() . $id . '_' . $typen[$typ][0] . '.' . $typen[$typ][1];
    if (!is_file($path)) {
        wp_die('Datei nicht vorhanden.', 'Vereinsportal', ['response' => 404]);
    }
    if ($typ === 'pdf' && tsvp_is_vorstand($u) && empty($e['heruntergeladen'])) {
        tsvp_aufnahme_aendern($id, function (&$e) {
            $e['heruntergeladen'] = date('c');
        });
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    nocache_headers();
    $name = $typ === 'pdf'
        ? 'Aufnahmeantrag_' . preg_replace('/[^A-Za-z0-9_-]/', '_', remove_accents((string) ($e['nachname'] ?? '') . '_' . ($e['vorname'] ?? ''))) . '.pdf'
        : $id . '_' . $typen[$typ][0] . '.png';
    header('Content-Type: ' . ($typ === 'pdf' ? 'application/pdf' : 'image/png'));
    header('Content-Disposition: inline; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

/* ------------------------------------------------------------------ */
/* Beitrag (gleiche Regeln wie im Aufnahmeantrag)                      */
/* ------------------------------------------------------------------ */

function tsvp_aufnahme_grundbeitrag($geb, $jahr)
{
    $g = strtotime($geb);
    if (!$g) {
        return null;
    }
    $stichtag = mktime(0, 0, 0, 12, 31, $jahr - 1);
    $alter = (int) date('Y', $stichtag) - (int) date('Y', $g);
    if ((int) date('md', $stichtag) < (int) date('md', $g)) {
        $alter--;
    }
    if ($alter < 14) {
        return 85;
    }
    if ($alter < 18) {
        return 95;
    }
    return 115;
}

/** [erstes Jahr, Folgejahr, Jahr] oder null */
function tsvp_aufnahme_beitrag($e)
{
    $d      = (array) ($e['daten'] ?? []);
    $p      = (array) ($d['person'] ?? []);
    $beginn = (string) ($e['mitglied_beginn'] ?? ($d['mitgliedBeginn'] ?? ''));
    if (!preg_match('/^(\d{4})-(\d{2})/', $beginn, $m)) {
        return null;
    }
    $jahr   = (int) $m[1];
    $monat  = (int) $m[2];
    $sports = (array) ($e['sportarten'] ?? []);
    $ek     = $sports && !array_diff($sports, ['Eltern / Kind Turnen']);
    if ($ek) {
        $jb = $folge = 60 + 48;
    } else {
        if (empty($p['gebDatum'])) {
            return null;
        }
        $jb    = tsvp_aufnahme_grundbeitrag($p['gebDatum'], $jahr);
        $folge = tsvp_aufnahme_grundbeitrag($p['gebDatum'], $jahr + 1);
        if ($jb === null) {
            return null;
        }
    }
    $anteil = round($jb / 12 * (12 - $monat + 1), 2);
    return [$anteil + 20, $folge, $jahr];
}

/* ------------------------------------------------------------------ */
/* Ansichten                                                           */
/* ------------------------------------------------------------------ */

function tsvp_aufnahme_datum($ymd)
{
    $ymd = (string) $ymd;
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $m) ? "$m[3].$m[2].$m[1]" : ($ymd !== '' ? $ymd : '–');
}

function tsvp_aufnahme_zeit($iso)
{
    $ts = $iso ? strtotime((string) $iso) : false;
    return $ts ? wp_date('d.m.Y, H:i', $ts) : '–';
}

function tsvp_aufnahme_link($args = [])
{
    return tsvp_link(array_merge(['bereich' => 'aufnahmen'], $args));
}

function tsvp_view_aufnahmen($u)
{
    if (!empty($_GET['aid'])) {
        tsvp_view_aufnahme_detail($u, sanitize_text_field(wp_unslash($_GET['aid'])));
        return;
    }
    $vorstand = tsvp_is_vorstand($u);
    $meine    = tsvp_aufnahme_meine_sportarten($u);
    $alle     = array_values(array_filter(tsvp_aufnahme_alle(), function ($e) use ($u) {
        return tsvp_kann_aufnahme_sehen($u, $e);
    }));
    $filter = isset($_GET['filter']) ? sanitize_key($_GET['filter']) : '';
    $suche  = isset($_GET['suche']) ? sanitize_text_field(wp_unslash($_GET['suche'])) : '';
    $sport  = isset($_GET['sport']) ? sanitize_text_field(wp_unslash($_GET['sport'])) : '';
    $pdf    = isset($_GET['pdf']) ? sanitize_key($_GET['pdf']) : '';

    // Kacheln: [Bezeichnung, Untertitel, Farbe]
    if ($vorstand) {
        $kacheln = [
            ''               => ['Gesamt', 'Anträge insgesamt', 'blau'],
            'wartet'         => ['Wartet auf AL', 'Noch nicht freigegeben', 'orange'],
            'neu'            => ['Neu', 'Unbearbeitet', 'hellblau'],
            'in_bearbeitung' => ['In Bearbeitung', 'Werden geprüft', 'gelb'],
            'aufgenommen'    => ['Aufgenommen', 'Bestätigt', 'gruen'],
            'abgelehnt'      => ['Abgelehnt', 'Nicht aufgenommen', 'rot'],
        ];
        $zahl = function ($e) {
            return tsvp_aufnahme_wartet($e) ? 'wartet' : ($e['status'] ?? 'neu');
        };
    } else {
        $kacheln = [
            ''            => ['Gesamt', 'Anträge deiner Abteilung', 'blau'],
            'ausstehend'  => ['Ausstehend', 'Warten auf deine Freigabe', 'orange'],
            'freigegeben' => ['Freigegeben', 'Von dir freigegeben', 'gruen'],
            'abgelehnt'   => ['Abgelehnt', 'Nicht aufgenommen', 'rot'],
        ];
        $zahl = function ($e) use ($u) {
            return tsvp_aufnahme_al_status($u, $e);
        };
    }
    $anzahl = array_fill_keys(array_keys($kacheln), 0);
    $sportarten = [];
    foreach ($alle as $e) {
        $k = $zahl($e);
        if (isset($anzahl[$k])) {
            $anzahl[$k]++;
        }
        foreach ((array) ($e['sportarten'] ?? []) as $sa) {
            $sportarten[$sa] = true;
        }
    }
    $anzahl[''] = count($alle);
    $sportarten = array_keys($sportarten);
    sort($sportarten);

    $liste = array_values(array_filter($alle, function ($e) use ($filter, $zahl, $suche, $sport, $pdf) {
        if ($filter !== '' && $zahl($e) !== $filter) {
            return false;
        }
        if ($sport !== '' && !in_array($sport, (array) ($e['sportarten'] ?? []), true)) {
            return false;
        }
        if ($pdf === 'geladen' && empty($e['heruntergeladen'])) {
            return false;
        }
        if ($pdf === 'offen' && !empty($e['heruntergeladen'])) {
            return false;
        }
        if ($suche !== '') {
            $hay = mb_strtolower(($e['name'] ?? '') . ' ' . ($e['email'] ?? ''));
            if (mb_strpos($hay, mb_strtolower($suche)) === false) {
                return false;
            }
        }
        return true;
    }));
    $basis = array_filter(['suche' => $suche, 'sport' => $sport, 'pdf' => $pdf]);
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Aufnahmen</h2>
            <p class="tsvp-muted"><?php echo $vorstand
                ? 'Aufnahmeanträge aus dem Online-Formular – Status setzen, PDF laden, notfalls als Vorstand freigeben.'
                : 'Aufnahmeanträge für ' . esc_html($meine ? implode(' und ', $meine) : tsvp_abteilung_name($u->abteilung_id)) . ' – prüfen und freigeben.'; ?></p></div>
    </div>
    <?php
    if (!is_readable(tsvp_aufnahme_datei())) {
        tsvp_empty('Keine Anträge gefunden', 'Die Datei aufnahme-data.json liegt nicht im Hauptverzeichnis der Homepage.');
        return;
    }
    if (!$vorstand && !$meine) {
        tsvp_empty('Keine Zuordnung', 'Deine Abteilung „' . tsvp_abteilung_name($u->abteilung_id) . '“ passt zu keiner Sportart im Aufnahmeformular. Bitte wende dich an den Vorstand.');
        return;
    }
    ?>
    <div class="tsvp-aufk tsvp-aufk--<?php echo count($kacheln); ?>">
        <?php foreach ($kacheln as $k => $kd) : ?>
            <a class="tsvp-aufk__k tsvp-aufk__k--<?php echo esc_attr($kd[2]); ?><?php echo $k === $filter ? ' is-active' : ''; ?>" href="<?php echo tsvp_aufnahme_link(array_filter(['filter' => $k] + $basis)); ?>">
                <span class="tsvp-aufk__titel"><?php echo esc_html($kd[0]); ?></span>
                <strong><?php echo (int) $anzahl[$k]; ?></strong>
                <span class="tsvp-aufk__unter"><?php echo esc_html($kd[1]); ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="tsvp-aufn-werkzeug">
        <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-alt-filter">
            <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
            <input type="hidden" name="bereich" value="aufnahmen">
            <input type="search" name="suche" value="<?php echo esc_attr($suche); ?>" placeholder="Name oder E-Mail suchen …" aria-label="Aufnahmeanträge durchsuchen">
            <select name="filter" onchange="this.form.submit()" aria-label="Status">
                <?php foreach ($kacheln as $k => $kd) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($filter, $k); ?>><?php echo esc_html($k === '' ? 'Alle Status' : $kd[0]); ?></option><?php endforeach; ?>
            </select>
            <?php if (count($sportarten) > 1) : ?>
                <select name="sport" onchange="this.form.submit()" aria-label="Sportart"><option value="">Alle Sportarten</option>
                    <?php foreach ($sportarten as $sa) : ?><option<?php selected($sport, $sa); ?>><?php echo esc_html($sa); ?></option><?php endforeach; ?></select>
            <?php endif; ?>
            <?php if ($vorstand) : ?>
                <select name="pdf" onchange="this.form.submit()" aria-label="PDF-Status"><option value="">Alle (PDF-Status)</option>
                    <option value="offen"<?php selected($pdf, 'offen'); ?>>PDF noch nicht geladen</option>
                    <option value="geladen"<?php selected($pdf, 'geladen'); ?>>PDF geladen</option></select>
            <?php endif; ?>
        </form>

        <div class="tsvp-alt-auswahl" data-alt-auswahl>
            <span class="tsvp-aufn-anzahl"><span class="tsvp-small tsvp-muted"><?php echo count($liste) . ' von ' . count($alle) . ' Einträgen'; ?> · </span><span class="tsvp-small" data-alt-zahl>Keine ausgewählt</span></span>
            <?php if ($vorstand && !tsvp_in_ansicht($u)) : ?>
                <form method="post" class="tsvp-form tsvp-form--inline" data-alt-sammel>
                    <?php tsvp_form_fields('aufnahme_sammel'); ?><input type="hidden" name="was" value="aufgenommen">
                    <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit" disabled>✓ Als aufgenommen markieren</button>
                </form>
                <form method="post" class="tsvp-form tsvp-form--inline" data-alt-sammel>
                    <?php tsvp_form_fields('aufnahme_sammel'); ?><input type="hidden" name="was" value="abgelehnt">
                    <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit" disabled data-confirm="Die ausgewählten Anträge als abgelehnt markieren?">✕ Als abgelehnt markieren</button>
                </form>
            <?php endif; ?>
            <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" target="_blank" class="tsvp-form tsvp-form--inline" data-alt-sammel>
                <input type="hidden" name="tsvp_datei" value="aufnahmepdfs">
                <button class="tsvp-btn tsvp-btn--sm" type="submit" disabled>PDFs laden</button>
            </form>
            <?php if ($vorstand) : ?>
                <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" target="_blank" class="tsvp-form tsvp-form--inline" data-alt-sammel>
                    <input type="hidden" name="tsvp_datei" value="meinverein">
                    <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit" disabled title="Excel-Datei für den Mitglieder-Import in WISO MeinVerein">⇩ Für MeinVerein</button>
                </form>
            <?php endif; ?>
            <?php if ($vorstand && !tsvp_in_ansicht($u)) : ?>
                <form method="post" class="tsvp-form tsvp-form--inline" data-alt-sammel>
                    <?php tsvp_form_fields('aufnahme_sammel'); ?><input type="hidden" name="was" value="loeschen">
                    <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" type="submit" disabled data-confirm="Die ausgewählten Anträge endgültig löschen? Unterschriften und PDFs werden ebenfalls gelöscht. Das lässt sich nicht rückgängig machen.">Löschen</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php
    if (!$liste) {
        tsvp_empty($alle ? 'Nichts gefunden' : 'Noch keine Aufnahmeanträge', $alle ? 'Versuch es mit einem anderen Filter.' : '');
        return;
    }
    ?>
    <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-aufn-tabelle">
        <thead><tr><th class="tsvp-alt-cb"><input type="checkbox" data-alt-alle aria-label="Alle auswählen"></th><th>Name</th><th>Sportarten</th><th class="tsvp-hide-sm">Mitglied ab</th><th class="tsvp-hide-sm">Eingang</th><th>Freigabe AL</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($liste as $e) : $link = tsvp_aufnahme_link(['aid' => $e['id']]); ?>
            <tr data-href="<?php echo $link; ?>"<?php echo tsvp_aufnahme_wartet($e) && $vorstand ? ' class="is-wartet"' : ''; ?>>
                <td class="tsvp-alt-cb"><input type="checkbox" value="<?php echo esc_attr($e['id']); ?>" data-alt-id aria-label="<?php echo esc_attr(($e['name'] ?? 'Antrag') . ' auswählen'); ?>"></td>
                <td><a href="<?php echo $link; ?>"><strong><?php echo esc_html($e['name'] ?? '–'); ?></strong></a>
                    <small class="tsvp-block tsvp-muted"><?php echo esc_html($e['email'] ?? ''); ?></small>
                    <?php if ($vorstand && !empty($e['heruntergeladen'])) : ?><span class="tsvp-badge tsvp-badge--klein">PDF geladen</span><?php endif; ?>
                    <?php if ($vorstand && !empty($e['mv_export'])) : ?><span class="tsvp-badge tsvp-badge--klein tsvp-badge--mv" title="Am <?php echo esc_attr(tsvp_aufnahme_zeit($e['mv_export']['am'] ?? '')); ?> für MeinVerein exportiert">In MeinVerein-Datei</span><?php endif; ?></td>
                <td><?php echo esc_html(implode(', ', (array) ($e['sportarten'] ?? [])) ?: '–'); ?></td>
                <td class="tsvp-hide-sm"><?php echo esc_html(tsvp_aufnahme_datum($e['mitglied_beginn'] ?? '')); ?></td>
                <td class="tsvp-hide-sm tsvp-nowrap"><?php echo esc_html(tsvp_aufnahme_zeit($e['eingegangen'] ?? '')); ?></td>
                <td class="tsvp-alfg-zelle"><?php echo tsvp_aufnahme_al_marken($e); ?></td>
                <td><?php echo tsvp_aufnahme_status_badges($u, $e); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

function tsvp_aufnahme_status_badges($u, $e)
{
    if (!tsvp_is_vorstand($u)) {
        $s = tsvp_aufnahme_al_status($u, $e);
        $l = ['freigegeben' => 'Freigegeben', 'abgelehnt' => 'Abgelehnt', 'ausstehend' => 'Ausstehend'][$s];
        $out = '<span class="tsvp-badge tsvp-badge--auf-' . $s . '">' . $l . '</span>';
        $rest = array_diff(tsvp_aufnahme_offen($e), (array) tsvp_aufnahme_meine_sportarten($u));
        if ($s !== 'abgelehnt' && ($e['freigegeben'] ?? null) !== true && $rest) {
            $out .= '<small class="tsvp-block tsvp-wartet">wartet noch auf: ' . esc_html(implode(', ', $rest)) . '</small>';
        }
        return $out;
    }
    $labels = tsvp_aufnahme_status_labels();
    $st     = $e['status'] ?? 'neu';
    $out    = '<span class="tsvp-badge tsvp-badge--auf-' . esc_attr($st) . '">' . esc_html($labels[$st] ?? $st) . '</span>';
    return $out;
}

/** Feld mit Kopier-Knopf. */
/**
 * Feld mit Kopier-Knopf.
 * $opt: 'breit' (doppelte Breite), 'ohne_kopie', 'eine_zeile', 'kopie' (abweichender Kopierwert)
 */
function tsvp_aufnahme_feld($label, $wert, $opt = [])
{
    $opt  = is_array($opt) ? $opt : ($opt ? [] : ['ohne_kopie' => true]);
    $wert = trim((string) $wert);
    $cls  = trim((!empty($opt['breit']) ? 'is-breit ' : '') . (!empty($opt['eine_zeile']) ? 'is-zeile' : ''));
    echo '<div' . ($cls ? ' class="' . $cls . '"' : '') . '><dt>' . esc_html($label) . '</dt><dd>';
    if ($wert === '') {
        echo '<span class="tsvp-muted">–</span>';
    } else {
        echo '<span class="tsvp-feld">' . esc_html($wert) . '</span>';
        if (empty($opt['ohne_kopie'])) {
            $kopie = isset($opt['kopie']) ? (string) $opt['kopie'] : $wert;
            echo '<button type="button" class="tsvp-copy" data-copy="' . esc_attr($kopie) . '" title="Kopieren" aria-label="' . esc_attr($label) . ' kopieren">⧉</button>';
        }
    }
    echo '</dd></div>';
}

function tsvp_view_aufnahme_detail($u, $id)
{
    $e = tsvp_aufnahme_get($id);
    tsvp_back('Aufnahmen', ['bereich' => 'aufnahmen']);
    if (!$e || !tsvp_kann_aufnahme_sehen($u, $e)) {
        tsvp_empty('Nicht gefunden', 'Diesen Antrag gibt es nicht oder du darfst ihn nicht sehen.');
        return;
    }
    if (!empty($_GET['bearbeiten']) && tsvp_aufnahme_darf_bearbeiten($u)) {
        tsvp_aufnahme_bearbeiten_form($u, $e);
        return;
    }
    $vorstand = tsvp_is_vorstand($u);
    $d  = (array) ($e['daten'] ?? []);
    $p  = (array) ($d['person'] ?? []);
    $k  = (array) ($d['kind'] ?? []);
    $s  = (array) ($d['sepa'] ?? []);
    $c  = (array) ($d['consents'] ?? []);
    $fg = (array) ($e['freigaben'] ?? []);
    $noetig = tsvp_aufnahme_noetig($e);
    $datei  = function ($typ) use ($e) {
        return esc_url(add_query_arg(['tsvp_datei' => 'aufnahme', 'aid' => $e['id'], 'typ' => $typ], tsvp_page_url()));
    };
    $hat = function ($suffix) use ($e) {
        return is_file(tsvp_aufnahme_sig_dir() . $e['id'] . '_' . $suffix);
    };
    ?>
    <div class="tsvp-pagehead">
        <div><h2><?php echo esc_html($e['name'] ?? 'Aufnahmeantrag'); ?></h2>
            <p class="tsvp-muted">Aufnahmeantrag · <?php echo esc_html(implode(', ', (array) ($e['sportarten'] ?? []))); ?> · eingegangen am <?php echo esc_html(tsvp_aufnahme_zeit($e['eingegangen'] ?? '')); ?> Uhr</p></div>
        <div class="tsvp-pagehead__actions"><?php echo tsvp_aufnahme_status_badges($u, $e); ?>
            <?php if ($hat('antrag.pdf')) : ?><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo $datei('pdf'); ?>" target="_blank" rel="noopener">PDF öffnen</a><?php endif; ?>
            <?php if (tsvp_aufnahme_darf_bearbeiten($u)) : ?><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo esc_url(tsvp_link(['bereich' => 'aufnahmen', 'aid' => $e['id'], 'bearbeiten' => 1])); ?>">✎ Bearbeiten</a><?php endif; ?></div>
    </div>

    <?php $komplett = !$noetig || ($e['freigegeben'] ?? null) === true || !tsvp_aufnahme_offen($e); ?>
    <div class="tsvp-alstand <?php echo $komplett ? 'is-ok' : 'is-offen'; ?>">
        <div class="tsvp-alstand__kopf">
            <strong><?php echo !$noetig ? 'Keine Freigabe durch eine Abteilungsleitung nötig' : ($komplett ? 'Abteilungsleitung hat freigegeben' : 'Wartet auf Freigabe der Abteilungsleitung'); ?></strong>
            <?php if ($noetig && !$komplett) : ?><span><?php echo count($noetig) > 1 ? 'Der Antrag ist erst freigegeben, wenn alle beteiligten Abteilungen zugestimmt haben.' : 'Die Abteilungsleitung hat noch nicht zugestimmt.'; ?></span><?php endif; ?>
        </div>
        <?php if ($noetig) : ?><div class="tsvp-alstand__liste"><?php echo tsvp_aufnahme_al_marken($e, true); ?></div><?php endif; ?>
        <?php if ($noetig && !$komplett && tsvp_is_vorstand($u) && !tsvp_in_ansicht($u) && ($e['status'] ?? 'neu') !== 'abgelehnt') :
            $erinnert = (array) ($e['erinnert_portal'] ?? []);
            $letzte = $erinnert ? end($erinnert) : null; ?>
            <form method="post" class="tsvp-alstand__erinnern">
                <?php tsvp_form_fields('aufnahme_erinnern'); ?><input type="hidden" name="aid" value="<?php echo esc_attr($e['id']); ?>">
                <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit">🔔 Abteilungsleitung erneut erinnern</button>
                <?php if ($letzte) : ?><span class="tsvp-small tsvp-muted">Zuletzt erinnert am <?php echo esc_html(tsvp_aufnahme_zeit($letzte['am'] ?? '')); ?> Uhr<?php echo !empty($letzte['von']) ? ' von ' . esc_html($letzte['von']) : ''; ?><?php echo count($erinnert) > 1 ? ' (' . count($erinnert) . '×)' : ''; ?></span><?php endif; ?>
            </form>
        <?php endif; ?>
    </div>

    <div class="tsvp-card">
        <?php tsvp_aufnahme_bearbeitet_liste($e); ?>
        <h3 class="tsvp-sec">Persönliche Daten</h3>
        <dl class="tsvp-meta tsvp-meta--auf">
            <?php
            tsvp_aufnahme_feld('Vorname', $p['vorname'] ?? '');
            tsvp_aufnahme_feld('Nachname', $p['name'] ?? '');
            tsvp_aufnahme_feld('Geburtsdatum', !empty($p['gebDatum']) ? tsvp_aufnahme_datum($p['gebDatum']) : '');
            tsvp_aufnahme_feld('Geburtsort', $p['gebOrt'] ?? '');
            tsvp_aufnahme_feld('Straße', $p['strasse'] ?? '', ['breit' => true]);
            tsvp_aufnahme_feld('PLZ', $p['plz'] ?? '');
            tsvp_aufnahme_feld('Ort', $p['ort'] ?? '');
            tsvp_aufnahme_feld('E-Mail', $p['email'] ?? ($e['email'] ?? ''), ['breit' => true]);
            tsvp_aufnahme_feld('Telefon', $p['telefon'] ?? ($e['telefon'] ?? ''), ['breit' => true]);
            ?>
        </dl>

        <?php
        // Kinderdaten zeigen, sobald welche da sind (das Formular setzt „hatKind“ bei Eltern/Kind-Turnen nicht zuverlässig)
        $mit_kind = !empty($e['hat_kind']) || trim((string) ($k['vorname'] ?? '') . ($k['name'] ?? '') . ($k['gebDatum'] ?? '')) !== ''
            || in_array('Eltern / Kind Turnen', (array) ($e['sportarten'] ?? []), true);
        if ($mit_kind) : ?>
            <h3 class="tsvp-sec">Kind</h3>
            <dl class="tsvp-meta tsvp-meta--auf">
                <?php
                tsvp_aufnahme_feld('Vorname', $k['vorname'] ?? '');
                tsvp_aufnahme_feld('Nachname', ($k['name'] ?? '') !== '' ? $k['name'] : ($p['name'] ?? ''));
                tsvp_aufnahme_feld('Geburtsdatum', !empty($k['gebDatum']) ? tsvp_aufnahme_datum($k['gebDatum']) : '');
                tsvp_aufnahme_feld('Geburtsort', $k['gebOrt'] ?? '');
                if (trim((string) ($k['strasse'] ?? '') . ($k['plz'] ?? '') . ($k['ort'] ?? '')) !== '') {
                    tsvp_aufnahme_feld('Straße', $k['strasse'] ?? '', ['breit' => true]);
                    tsvp_aufnahme_feld('PLZ', $k['plz'] ?? '');
                    tsvp_aufnahme_feld('Ort', $k['ort'] ?? '');
                } else {
                    echo '<div class="is-breit"><dt>Anschrift</dt><dd><span class="tsvp-muted">wie Elternteil</span></dd></div>';
                }
                ?>
            </dl>
        <?php endif; ?>

        <h3 class="tsvp-sec">Mitgliedschaft</h3>
        <dl class="tsvp-meta tsvp-meta--auf">
            <?php
            tsvp_aufnahme_feld('Sportarten', implode(', ', (array) ($e['sportarten'] ?? [])), ['ohne_kopie' => true]);
            tsvp_aufnahme_feld('Mitglied ab', tsvp_aufnahme_datum($e['mitglied_beginn'] ?? ''));
            if ($vorstand) {
                $b = tsvp_aufnahme_beitrag($e);
                if ($b) {
                    tsvp_aufnahme_feld('Beitrag im Eintrittsjahr ' . $b[2], tsvp_money($b[0]));
                    tsvp_aufnahme_feld('Ab ' . ($b[2] + 1) . ' pro Jahr', tsvp_money($b[1]));
                }
            }
            ?>
        </dl>
        <?php if ($vorstand && !empty($b)) : ?><p class="tsvp-small tsvp-muted">Beitrag berechnet nach der Beitragsordnung, ohne Vergünstigungen und Abteilungsbeiträge.</p><?php endif; ?>

        <h3 class="tsvp-sec">SEPA-Lastschrift</h3>
        <dl class="tsvp-meta tsvp-meta--auf">
            <?php
            $iban = strtoupper(preg_replace('/\s+/', '', (string) ($s['iban'] ?? '')));
            tsvp_aufnahme_feld('Kontoinhaber', $s['inhaber'] ?? '', ['breit' => true]);
            tsvp_aufnahme_feld('Bank', $s['bank'] ?? '', ['breit' => true]);
            tsvp_aufnahme_feld('IBAN', $iban !== '' ? tsvp_iban_format($iban) : '', ['breit' => true, 'eine_zeile' => true, 'kopie' => $iban]);
            tsvp_aufnahme_feld('BIC', $s['bic'] ?? '');
            if ($vorstand) {
                tsvp_aufnahme_feld('Ort, Datum', trim(($s['ort'] ?? '') . (!empty($s['datum']) ? ', ' . tsvp_aufnahme_datum($s['datum']) : ''), ', '), ['ohne_kopie' => true]);
            }
            ?>
        </dl>

        <?php if ($vorstand) : ?>
            <h3 class="tsvp-sec">Einverständnis</h3>
            <dl class="tsvp-meta tsvp-meta--auf">
                <div><dt>Datenschutz</dt><dd><?php echo !empty($c['datenschutz']) ? '✓ Ja' : '✗ Nein'; ?></dd></div>
                <div><dt>Fotos / Videos</dt><dd><?php echo !empty($c['fotos']) ? '✓ Ja' : '✗ Nein'; ?></dd></div>
            </dl>
        <?php endif; ?>

        <h3 class="tsvp-sec">Unterschriften</h3>
        <div class="tsvp-sigs">
            <?php foreach (['sigmitglied' => ['sigMitglied.png', 'Mitglied'], 'sigsepa' => ['sigSEPA.png', 'SEPA-Lastschrift']] as $t => $info) : ?>
                <figure><figcaption><?php echo esc_html($info[1]); ?></figcaption>
                    <?php if ($hat($info[0])) : ?><img src="<?php echo $datei($t); ?>" alt="Unterschrift <?php echo esc_attr($info[1]); ?>" loading="lazy"><?php else : ?><span class="tsvp-muted">nicht vorhanden</span><?php endif; ?>
                </figure>
            <?php endforeach; ?>
        </div>
    </div>

    <?php tsvp_aufnahme_aktionen($u, $e); ?>
    <?php
}

function tsvp_aufnahme_aktionen($u, $e)
{
    $vorstand = tsvp_is_vorstand($u);
    $kann     = tsvp_aufnahme_kann_freigeben($u, $e);
    echo '<div class="tsvp-card tsvp-decide">';

    if ($kann) { ?>
        <form method="post" class="tsvp-form">
            <?php tsvp_form_fields('aufnahme_freigabe'); ?>
            <input type="hidden" name="aid" value="<?php echo esc_attr($e['id']); ?>">
            <h3><?php echo $vorstand ? 'Als Vorstand freigeben' : 'Prüfen'; ?></h3>
            <p class="tsvp-muted"><?php
                if ($vorstand) {
                    echo 'Ersetzt die noch fehlenden Freigaben von: ' . esc_html(implode(', ', $kann)) . '.';
                } else {
                    $rest = array_diff(tsvp_aufnahme_offen($e), $kann);
                    echo 'Du gibst den Antrag für ' . esc_html(implode(' und ', $kann)) . ' frei.'
                        . ($rest ? ' Danach fehlt noch die Zustimmung von: ' . esc_html(implode(', ', $rest)) . '.' : ' Danach geht er an den Vorstand.');
                }
            ?></p>
            <div class="tsvp-actions">
                <button class="tsvp-btn tsvp-btn--primary" data-confirm="<?php echo esc_attr($vorstand ? 'Antrag als Vorstand freigeben?' : 'Diesen Antrag für deine Abteilung freigeben?'); ?>">Antrag freigeben</button>
            </div>
        </form>
    <?php }

    if ($vorstand) { ?>
        <form method="post" class="tsvp-aufstatus">
            <?php tsvp_form_fields('aufnahme_status'); ?>
            <input type="hidden" name="aid" value="<?php echo esc_attr($e['id']); ?>">
            <h3>Status</h3>
            <div class="tsvp-actions">
                <select name="status" aria-label="Status">
                    <?php foreach (tsvp_aufnahme_status_labels() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($k, $e['status'] ?? 'neu'); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
                </select>
                <button class="tsvp-btn tsvp-btn--primary">Status speichern</button>
            </div>
        </form>
        <form method="post" class="tsvp-form tsvp-form--inline">
            <?php tsvp_form_fields('aufnahme_geladen'); ?>
            <input type="hidden" name="aid" value="<?php echo esc_attr($e['id']); ?>">
            <input type="hidden" name="wert" value="<?php echo empty($e['heruntergeladen']) ? '1' : '0'; ?>">
            <span class="tsvp-muted tsvp-small"><?php echo empty($e['heruntergeladen']) ? 'PDF noch nicht geladen.' : 'PDF geladen am ' . esc_html(tsvp_aufnahme_zeit($e['heruntergeladen'])) . '.'; ?></span>
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm"><?php echo empty($e['heruntergeladen']) ? 'Als geladen markieren' : 'Als nicht geladen markieren'; ?></button>
        </form>
        <form method="post" class="tsvp-form tsvp-form--inline">
            <?php tsvp_form_fields('aufnahme_loeschen'); ?>
            <input type="hidden" name="aid" value="<?php echo esc_attr($e['id']); ?>">
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" data-confirm="Antrag von „<?php echo esc_attr($e['name'] ?? ''); ?>“ wirklich löschen? Unterschriften und PDF werden ebenfalls gelöscht. Das lässt sich nicht rückgängig machen.">Antrag löschen</button>
        </form>
    <?php } elseif (tsvp_aufnahme_al_status($u, $e) === 'ausstehend') { ?>
        <form method="post" class="tsvp-form tsvp-form--inline">
            <?php tsvp_form_fields('aufnahme_status'); ?>
            <input type="hidden" name="aid" value="<?php echo esc_attr($e['id']); ?>">
            <input type="hidden" name="status" value="abgelehnt">
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" data-confirm="Antrag von „<?php echo esc_attr($e['name'] ?? ''); ?>“ ablehnen?">Antrag ablehnen</button>
        </form>
    <?php } elseif (!$kann) {
        $rest = tsvp_aufnahme_offen($e);
        if (($e['status'] ?? '') === 'abgelehnt') {
            $txt = 'Dieser Antrag wurde abgelehnt.';
        } elseif (($e['freigegeben'] ?? null) === true || !$rest) {
            $txt = 'Dieser Antrag ist freigegeben – der Vorstand kümmert sich um die Aufnahme.';
        } else {
            $txt = 'Deine Freigabe ist gespeichert. Es fehlt noch die Zustimmung von: ' . implode(', ', $rest) . '.';
        }
        echo '<p class="tsvp-muted">' . esc_html($txt) . '</p>';
    }
    echo '</div>';
}

/** Für die Startseite: wie viele Aufnahmeanträge warten auf $u? [anzahl, text, filter] oder null. */
/** Startseite: Eingang der Aufnahmeanträge – Kennzahlen, letzte 12 Monate, nach Sportart. */
/** Feste Farbe je Sportart – bleibt gleich, egal an welcher Stelle sie steht. */
function tsvp_aufnahme_sportfarbe($sport)
{
    $feste = [
        'badminton' => '#257de0', 'leichtathletik' => '#f47230', 'schwimmen' => '#00b894', 'volleyball' => '#f2a600',
        'turnen' => '#ee7fac', 'fussball' => '#008a17', 'bogensport' => '#6a4ce2', 'praevention' => '#ec4647', 'reha' => '#ec4647',
    ];
    $n = tsvp_aufnahme_norm($sport);
    foreach ($feste as $k => $f) {
        if (strpos($n, $k) !== false) {
            return $f;
        }
    }
    return '#7a8a9e';
}

function tsvp_aufnahme_statistik($u)
{
    if (!is_readable(tsvp_aufnahme_datei())) {
        return;
    }
    $tz    = wp_timezone();
    $jetzt = new DateTimeImmutable('now', $tz);
    $monate = [];
    for ($i = 11; $i >= 0; $i--) {
        $m = $jetzt->modify('first day of this month')->modify("-$i months");
        $monate[$m->format('Y-m')] = 0;
    }
    $mon_kurz = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
    $jahr = (int) $jetzt->format('Y');
    $bis_tag = $jetzt->format('m-d');
    $dieses_jahr = $vorjahr = 0;
    $sport = [];
    $alle = 0;
    $offen = $offen_neu = 0;   // noch nicht abgeschlossen (neu / in Bearbeitung)
    foreach (tsvp_aufnahme_alle() as $e) {
        if (!tsvp_kann_aufnahme_sehen($u, $e) || empty($e['eingegangen'])) {
            continue;
        }
        $ts = strtotime((string) $e['eingegangen']);
        if (!$ts) {
            continue;
        }
        $alle++;
        $st_e = $e['status'] ?? 'neu';
        if ($st_e === 'neu' || $st_e === 'in_bearbeitung') {
            $offen++;
            if ($st_e === 'neu') {
                $offen_neu++;
            }
        }
        $d = (new DateTimeImmutable('@' . $ts))->setTimezone($tz);
        $ym = $d->format('Y-m');
        if (isset($monate[$ym])) {
            $monate[$ym]++;
            foreach (array_unique((array) ($e['sportarten'] ?? [])) as $sa) {
                $sport[$sa] = ($sport[$sa] ?? 0) + 1;
            }
        }
        $y = (int) $d->format('Y');
        if ($y === $jahr) {
            $dieses_jahr++;
        } elseif ($y === $jahr - 1 && $d->format('m-d') <= $bis_tag) {
            $vorjahr++;
        }
    }
    $schluessel = array_keys($monate);
    $dieser = $monate[end($schluessel)];
    $voriger = $monate[$schluessel[10]];
    $summe12 = array_sum($monate);
    $max = max(1, max($monate));
    arsort($sport);
    $sport = array_slice($sport, 0, 6, true);
    $smax = max(1, $sport ? max($sport) : 1);
    $delta = function ($a, $b) {
        if ($b === 0) {
            return $a > 0 ? 'neu dabei' : '';
        }
        $p = (int) round(($a - $b) / $b * 100);
        return ($p > 0 ? '+' : ($p < 0 ? '−' : '±')) . abs($p) . ' %';
    };
    ?>
    <section class="tsvp-section tsvp-aufst">
        <div class="tsvp-section__head"><h3>Aufnahmeanträge</h3><a href="<?php echo tsvp_link(['bereich' => 'aufnahmen']); ?>">Alle anzeigen</a></div>
        <div class="tsvp-card">
            <div class="tsvp-aufst__zahlen tsvp-mst__zahlen">
                <div class="is-blau"><span>Diesen Monat</span><strong><?php echo (int) $dieser; ?></strong><small>Vormonat: <?php echo (int) $voriger; ?></small></div>
                <div class="is-gruen"><span>Seit Jahresbeginn</span><strong><?php echo (int) $dieses_jahr; ?></strong><small>Vorjahr bis heute: <?php echo (int) $vorjahr; ?><?php $dl = $delta($dieses_jahr, $vorjahr); echo $dl ? ' · ' . esc_html($dl) : ''; ?></small></div>
                <div class="is-orange"><span>Letzte 12 Monate</span><strong><?php echo (int) $summe12; ?></strong><small>Ø <?php echo esc_html(number_format_i18n($summe12 / 12, 1)); ?> pro Monat</small></div>
                <div class="is-lila"><span>Offen</span><strong><?php echo (int) $offen; ?></strong><small><?php echo $offen ? (int) $offen_neu . ' neu · ' . (int) ($offen - $offen_neu) . ' in Bearbeitung' : 'alles bearbeitet'; ?></small></div>
            </div>
            <?php if (!$alle) : ?>
                <p class="tsvp-muted">Noch keine Aufnahmeanträge eingegangen.</p>
            <?php else : ?>
            <div class="tsvp-aufst__grafik">
                <h4>Eingang pro Monat</h4>
                <div class="tsvp-aufst__balken" role="img" aria-label="Aufnahmeanträge pro Monat in den letzten 12 Monaten">
                    <?php $i = 0; foreach ($monate as $ym => $n) :
                        $letzt = ++$i === 12;
                        $mn = $mon_kurz[(int) substr($ym, 5, 2) - 1];
                        $lang = $mn . ' ' . substr($ym, 0, 4); ?>
                        <div class="tsvp-aufst__spalte<?php echo $letzt ? ' is-jetzt' : ''; ?>" tabindex="0" data-tipp="<?php echo esc_attr($lang . ': ' . $n . ($n === 1 ? ' Antrag' : ' Anträge')); ?>">
                            <span class="tsvp-aufst__wert"><?php echo (int) $n; ?></span>
                            <span class="tsvp-aufst__bar" style="height:<?php echo $n ? max(3, round($n / $max * 100)) : 0; ?>%"></span>
                            <span class="tsvp-aufst__monat"><?php echo esc_html($mn); ?><?php if ($i === 1 || substr($ym, 5) === '01') : ?><small> ’<?php echo esc_html(substr($ym, 2, 2)); ?></small><?php endif; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if (count($sport) > 1) : ?>
            <div class="tsvp-aufst__sport">
                <h4>Nach Sportart <small>(letzte 12 Monate)</small></h4>
                <?php foreach ($sport as $sa => $n) : ?>
                    <div class="tsvp-aufst__zeile"><span><i style="background:<?php echo esc_attr(tsvp_aufnahme_sportfarbe($sa)); ?>"></i><?php echo esc_html($sa); ?></span><span class="tsvp-aufst__spur"><span style="width:<?php echo round($n / $smax * 100); ?>%;background:<?php echo esc_attr(tsvp_aufnahme_sportfarbe($sa)); ?>"></span></span><strong><?php echo (int) $n; ?></strong></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

function tsvp_aufnahme_start_hinweis($u)
{
    if (!tsvp_darf_aufnahmen($u)) {
        return null;
    }
    $alle = array_filter(tsvp_aufnahme_alle(), function ($e) use ($u) { return tsvp_kann_aufnahme_sehen($u, $e); });
    if (tsvp_is_vorstand($u)) {
        $neu = count(array_filter($alle, function ($e) { return ($e['status'] ?? 'neu') === 'neu' && !tsvp_aufnahme_wartet($e); }));
        $wartet = count(array_filter($alle, function ($e) { return ($e['status'] ?? 'neu') === 'neu' && tsvp_aufnahme_wartet($e); }));
        if (!$neu && !$wartet) {
            return null;
        }
        $text = $neu
            ? ($neu === 1 ? 'Es gibt 1 neuen Aufnahmeantrag zu bearbeiten' : 'Es gibt ' . $neu . ' neue Aufnahmeanträge zu bearbeiten')
            : 'Keine neuen Aufnahmeanträge zu bearbeiten';
        $zusatz = $wartet ? ($wartet === 1 ? '1 weiterer wartet noch auf die Abteilungsleitung' : $wartet . ' weitere warten noch auf die Abteilungsleitung') : 'Bereits von den Abteilungen freigegeben';
        return [$neu, $text, $zusatz, $neu ? 'neu' : 'wartet'];
    }
    $offen = count(array_filter($alle, function ($e) use ($u) { return tsvp_aufnahme_al_status($u, $e) === 'ausstehend'; }));
    if (!$offen) {
        return null;
    }
    return [$offen, $offen === 1 ? 'Es gibt 1 neuen Aufnahmeantrag zum Freigeben' : 'Es gibt ' . $offen . ' neue Aufnahmeanträge zum Freigeben', 'Für deine Abteilung – bitte prüfen und freigeben', 'ausstehend'];
}
