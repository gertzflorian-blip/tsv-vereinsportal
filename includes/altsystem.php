<?php
/**
 * Archiv „altes System“: zeigt die Abrechnungen, Auszahlungsanträge und Kursabrechnungen aus den bisherigen
 * Online-Formularen (abrechnung-relay.php, auszahlung-relay.php, kursabrechnung-relay.php im Hauptverzeichnis
 * der Homepage) im Portal an.
 *
 * Die Daten werden direkt aus den Ordnern gelesen, in denen die Relays speichern (wie bei den Aufnahmeanträgen):
 *   abrechnung-archiv/ + abrechnung-data/, auszahlung-data/ + auszahlung-temp-ul/,
 *   kursabrechnung-archiv/ + kursabrechnung-data/
 * Der Vorstand kann „überwiesen“ setzen; das wird in dieselbe Datei geschrieben wie vom alten Dashboard.
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_alt_arten()
{
    return [
        'abrechnung' => ['Übungsleiter-Abrechnungen', 'abrechnung-relay.php'],
        'auszahlung' => ['Auszahlungsanträge', 'auszahlung-relay.php'],
        'kurs'       => ['Kursabrechnungen', 'kursabrechnung-relay.php'],
    ];
}

/** Bereich im Portal, in dem eine Art des alten Systems mit angezeigt wird. */
function tsvp_alt_bereich($art)
{
    return ['abrechnung' => 'abrechnungen', 'auszahlung' => 'auszahlungen', 'kurs' => 'kurse'][$art] ?? 'abrechnungen';
}

function tsvp_darf_altsystem($u)
{
    return $u && (tsvp_is_vorstand($u) || tsvp_is_al($u));
}

/** Hauptverzeichnis der Homepage, in dem die alten Relays ihre Ordner anlegen. */
function tsvp_alt_basis()
{
    $d = defined('TSVP_ALT_DIR') ? TSVP_ALT_DIR : (defined('TSVP_AUFNAHME_DIR') ? TSVP_AUFNAHME_DIR : ABSPATH);
    return trailingslashit(apply_filters('tsvp_alt_basis_dir', $d));
}

/** [Archiv-Ordner {jahr}/{abteilung}/*.json, Ordner der noch nicht freigegebenen Einreichungen] */
function tsvp_alt_ordner($art)
{
    $o = [
        'abrechnung' => ['abrechnung-archiv/', 'abrechnung-data/'],
        'auszahlung' => ['auszahlung-data/', 'auszahlung-temp-ul/'],
        'kurs'       => ['kursabrechnung-archiv/', 'kursabrechnung-data/'],
    ];
    return $o[$art] ?? null;
}

function tsvp_alt_json($datei)
{
    $inhalt = is_file($datei) && is_readable($datei) ? file_get_contents($datei) : false;
    $json = $inhalt !== false ? json_decode($inhalt, true) : null;
    return is_array($json) ? $json : null;
}

/** Absoluter Pfad zu einer Datei des alten Systems – nur innerhalb der bekannten Ordner. */
function tsvp_alt_pfad($art, $rel)
{
    $ordner = tsvp_alt_ordner($art);
    $rel = ltrim(str_replace('\\', '/', (string) $rel), '/');
    if (!$ordner || $rel === '' || strpos($rel, '..') !== false) {
        return null;
    }
    if (strpos($rel, $ordner[0]) !== 0 && strpos($rel, $ordner[1]) !== 0) {
        return null;
    }
    $pfad = tsvp_alt_basis() . $rel;
    return is_file($pfad) ? $pfad : null;
}

/** Betrag einer ÜL-Abrechnung wie in den Relays: Stunden × Satz + Tage × km × 0,30 */
/** Vergütung ohne Fahrtkosten (Stunden × Satz) einer Abrechnung des alten Systems. */
function tsvp_alt_abrechnung_verguetung($d)
{
    $std = 0;
    foreach ((array) ($d['zeiten'] ?? []) as $z) {
        $std += (float) str_replace(',', '.', (string) ($z['dauer'] ?? 0));
    }
    return round($std * (float) str_replace(',', '.', (string) ($d['personal']['stundensatz'] ?? 0)), 2);
}

function tsvp_alt_abrechnung_betrag($d)
{
    $std = 0;
    foreach ((array) ($d['zeiten'] ?? []) as $z) {
        $std += (float) str_replace(',', '.', (string) ($z['dauer'] ?? 0));
    }
    $satz = (float) str_replace(',', '.', (string) ($d['personal']['stundensatz'] ?? 0));
    $fahr = $d['fahr'] ?? [];
    $fk   = !empty($fahr['abrechnen']) ? (float) ($fahr['tage'] ?? 0) * (float) ($fahr['km'] ?? 0) * 0.30 : 0;
    return round($std * $satz + $fk, 2);
}

function tsvp_alt_quartal($q)
{
    $q = trim((string) $q);
    return $q === '' ? '' : (stripos($q, 'Q') === 0 ? strtoupper($q) : 'Q' . $q);
}

/** Einheitlicher Listeneintrag aus einer Datei des alten Systems (null = nicht anzeigen). */
function tsvp_alt_eintrag($art, $e, $rel, $wartet, $id = '')
{
    if ($wartet) {
        // Noch nicht von der Abteilungsleitung freigegeben
        $st = $art === 'abrechnung' ? ($e['_status'] ?? '') : ($e['status'] ?? 'offen');
        if ($art !== 'kurs' && $st !== 'offen') {
            return null;
        }
    }
    $id = $id !== '' ? $id : (string) ($e['id'] ?? '');
    $p = [];
    if ($art === 'abrechnung') {
        $d = $wartet ? $e : ($e['daten'] ?? []);
        $p = $d['personal'] ?? [];
        $name = $wartet ? trim(($p['vorname'] ?? '') . ' ' . ($p['name'] ?? '')) : (string) ($e['name'] ?? '');
        $abt  = $wartet ? ($p['abteilung'] ?? '') : ($e['abteilung'] ?? '');
        $jahr = $wartet ? (string) ($e['quartal']['jahr'] ?? '') : (string) ($e['jahr'] ?? '');
        $was  = trim(tsvp_alt_quartal($wartet ? ($e['quartal']['quartal'] ?? '') : ($e['quartal'] ?? '')) . ' ' . $jahr);
        $datum = $wartet ? ($e['_eingereicht_am'] ?? '') : ($e['archiviert_am'] ?? '');
        $betrag = tsvp_alt_abrechnung_betrag($d);
        $verguetung = tsvp_alt_abrechnung_verguetung($d);
        $quartal = (int) preg_replace('/\D/', '', tsvp_alt_quartal($wartet ? ($e['quartal']['quartal'] ?? '') : ($e['quartal'] ?? '')));
    } elseif ($art === 'auszahlung') {
        $ul   = $wartet || ($e['typ'] ?? '') === 'ul';
        $name = $ul ? ($e['name_ul'] ?? '') : ($e['antragsteller'] ?? '');
        $name = $name !== '' ? $name : ($e['kontoinhaber'] ?? '');
        $abt  = $e['abteilung'] ?? '';
        $was  = $ul ? 'Antrag Übungsleitung' : 'Antrag Abteilungsleitung';
        $datum = $e['eingereicht_am'] ?? '';
        $jahr = '';
        $betrag = tsvp_alt_betrag($e['gesamtbetrag'] ?? '');
    } else {
        $name = $e['name_kursleiter'] ?? '';
        $abt  = $e['abteilung'] ?? '';
        $was  = ($e['kursbezeichnung'] ?? '') !== '' ? $e['kursbezeichnung'] : 'Kurs';
        $datum = $e['eingereicht_am'] ?? ($e['datum'] ?? '');
        $jahr = '';
        $betrag = tsvp_alt_betrag($e['gesamteinnahmen'] ?? '');
    }
    $id = preg_replace('/[^a-z0-9]/', '', strtolower($id));
    if (strlen($id) !== 8) {
        return null;
    }
    $ts = $datum ? strtotime($datum) : false;
    return [
        'id'        => $id,
        'name'      => (string) $name,
        'email'     => $art === 'abrechnung' ? strtolower(trim((string) ($p['email'] ?? ''))) : '',
        'abteilung' => tsvp_alt_abteilung_anzeige((string) $abt),   // Namen wie im Portal (z. B. „Reha- Koronarsport“ → Rehasport)
        'was'       => (string) $was,
        'datum'     => (string) $datum,
        'jahr'      => $jahr !== '' ? $jahr : ($ts ? gmdate('Y', $ts) : ''),
        'betrag'    => $betrag,
        'verguetung'=> $verguetung ?? $betrag,
        'quartal'   => $quartal ?? 0,
        'status'    => $wartet ? 'wartet_auf_al' : (($e['status'] ?? 'offen') === 'ueberwiesen' ? 'ueberwiesen' : 'offen'),
        'pfad'      => $rel,
    ];
}

/** Liste einer Art direkt aus den Ordnern – 2 Minuten zwischengespeichert. null = Ordner nicht gefunden. */
function tsvp_alt_liste($art, $neu = false)
{
    $ordner = tsvp_alt_ordner($art);
    if (!$ordner) {
        return null;
    }
    $key = 'tsvp_alt_liste_' . $art;
    if (!$neu) {
        $c = get_transient($key);
        if (is_array($c)) {
            return $c;
        }
    }
    $basis = tsvp_alt_basis();
    if (!is_dir($basis . $ordner[0]) && !is_dir($basis . $ordner[1])) {
        return null;
    }
    $out = [];
    // Archiv: {jahr}/{abteilung}/*.json  (scandir statt glob – zuverlässiger bei „Fußball“ usw.)
    $archiv = $basis . $ordner[0];
    foreach (is_dir($archiv) ? scandir($archiv) : [] as $j) {
        if ($j[0] === '.' || !is_dir($archiv . $j)) {
            continue;
        }
        foreach (scandir($archiv . $j) as $a) {
            if ($a[0] === '.' || !is_dir($archiv . $j . '/' . $a)) {
                continue;
            }
            foreach (scandir($archiv . $j . '/' . $a) as $f) {
                if (substr($f, -5) !== '.json') {
                    continue;
                }
                $rel = $ordner[0] . $j . '/' . $a . '/' . $f;
                $e = tsvp_alt_json($basis . $rel);
                if ($e && ($x = tsvp_alt_eintrag($art, $e, $rel, false))) {
                    $out[] = $x;
                }
            }
        }
    }
    // Eingereicht, aber von der Abteilungsleitung noch nicht freigegeben: {id}.json
    $temp = $basis . $ordner[1];
    foreach (is_dir($temp) ? scandir($temp) : [] as $f) {
        if (!preg_match('/^([a-z0-9]{8})\.json$/', $f, $m)) {
            continue;
        }
        $e = tsvp_alt_json($temp . $f);
        if ($e && ($x = tsvp_alt_eintrag($art, $e, $ordner[1] . $f, true, $m[1]))) {
            if ($x['datum'] === '') {
                $x['datum'] = gmdate('c', (int) filemtime($temp . $f));
                $x['jahr']  = $x['jahr'] ?: substr($x['datum'], 0, 4);
            }
            $out[] = $x;
        }
    }
    usort($out, function ($a, $b) { return strcmp($b['datum'], $a['datum']); });
    set_transient($key, $out, 2 * MINUTE_IN_SECONDS);
    return $out;
}

/** Eintrag (Listenfelder) + vollständige Datei; null wenn nicht vorhanden. */
function tsvp_alt_finden($art, $id)
{
    foreach ([false, true] as $neu) {
        foreach ((array) tsvp_alt_liste($art, $neu) as $e) {
            if ($e['id'] === $id && ($pfad = tsvp_alt_pfad($art, $e['pfad'])) && ($d = tsvp_alt_json($pfad))) {
                return [$e, $d, $pfad];
            }
        }
    }
    return null;
}

function tsvp_alt_betrag($v)
{
    if (is_numeric($v)) {
        return (float) $v;
    }
    $v = trim(str_replace(['€', ' ', "\xc2\xa0"], '', (string) $v));
    if ($v === '') {
        return null;
    }
    if (strpos($v, ',') !== false) {
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);
    }
    return is_numeric($v) ? (float) $v : null;
}

/** Abteilungsname aus dem alten System passt zur Abteilung der Leitung? (Schreibweisen können abweichen) */
/** Abteilungsname vergleichbar machen; gleiche Abteilungen unter anderem Namen zusammenführen. */
function tsvp_alt_abteilung_norm($s)
{
    $s = mb_strtolower((string) $s);
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    $s = preg_replace('/[^a-z0-9]/', '', $s);
    // Im alten System hieß Rehasport „Reha- Koronarsport“ (auch „Prävention + Reha“, „Koronarsport“)
    $gleich = apply_filters('tsvp_abteilung_aliase', [
        'rehakoronarsport' => 'rehasport',
        'koronarsport'     => 'rehasport',
        'praeventionreha'  => 'rehasport',
    ]);
    return $gleich[$s] ?? $s;
}

/** Name einer Abteilung aus dem alten System so, wie sie im Portal heißt (sonst unverändert). */
function tsvp_alt_abteilung_anzeige($alt)
{
    static $cache = [];
    $alt = (string) $alt;
    if ($alt === '' || isset($cache[$alt])) {
        return $alt === '' ? '' : $cache[$alt];
    }
    $n = tsvp_alt_abteilung_norm($alt);
    foreach (tsvp_abteilungen() as $name) {
        if (tsvp_alt_abteilung_norm($name) === $n) {
            return $cache[$alt] = $name;
        }
    }
    return $cache[$alt] = $alt;
}

function tsvp_alt_abteilung_passt($alt, $abteilung_id)
{
    $norm = 'tsvp_alt_abteilung_norm';
    $a = $norm($alt);
    $b = $norm(tsvp_abteilung_name($abteilung_id));
    if ($a === '' || $b === '') {
        return false;
    }
    return $a === $b || strpos($a, $b) !== false || strpos($b, $a) !== false
        || substr($a, 0, 5) === substr($b, 0, 5);
}

function tsvp_alt_sichtbar($u, $e)
{
    if (tsvp_is_vorstand($u)) {
        return true;
    }
    if (tsvp_alt_ist_eigene($u, $e)) {
        return true;   // eigene alte Abrechnung – immer, egal welche Abteilung
    }
    return tsvp_is_al($u) && $u->abteilung_id && tsvp_alt_abteilung_passt($e['abteilung'], $u->abteilung_id);
}

/** Eigene alte Übungsleiter-Abrechnung? Nur über die E-Mail-Adresse (sicher), nicht über den Namen. */
function tsvp_alt_ist_eigene($u, $e)
{
    $m = strtolower(trim((string) ($u->email ?? '')));
    return $u && $m !== '' && ($e['email'] ?? '') !== '' && strtolower(trim($e['email'])) === $m;
}

/** Eigene alte Übungsleiter-Abrechnungen der angemeldeten Person. */
function tsvp_alt_eigene_liste($u)
{
    return array_values(array_filter((array) tsvp_alt_liste('abrechnung'), function ($e) use ($u) { return tsvp_alt_ist_eigene($u, $e); }));
}

/** Darf die Person diese alte Abrechnung öffnen? (Archiv-Rechte oder eigene) */
function tsvp_alt_darf_oeffnen($u, $art, $id)
{
    if (tsvp_darf_altsystem($u)) {
        return true;
    }
    if ($art !== 'abrechnung' || $id === '') {
        return false;
    }
    foreach (tsvp_alt_eigene_liste($u) as $e) {
        if ($e['id'] === $id) {
            return true;
        }
    }
    return false;
}

/** Bereich „Frühere Abrechnungen (altes System)“ für Übungsleiter – nur eigene, nur ansehen. */
function tsvp_alt_eigene_box($u)
{
    $rows = tsvp_alt_eigene_liste($u);
    if (!$rows) {
        return;
    } ?>
    <h3 class="tsvp-sec">Frühere Abrechnungen (altes System)</h3>
    <p class="tsvp-muted tsvp-small">Abrechnungen, die du früher über das alte Online-Formular eingereicht hast – zugeordnet über deine E&#8209;Mail-Adresse.</p>
    <div class="tsvp-tablewrap"><table class="tsvp-table">
        <thead><tr><th>Zeitraum</th><th class="tsvp-hide-sm">Abteilung</th><th class="tsvp-hide-sm">Eingang</th><th class="num">Betrag</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $e) : $l = tsvp_link(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => 'abrechnung', 'alt' => $e['id']]); ?>
            <tr class="is-klickbar" data-href="<?php echo $l; ?>">
                <td><a href="<?php echo $l; ?>"><strong><?php echo esc_html($e['was'] ?: '–'); ?></strong></a></td>
                <td class="tsvp-hide-sm"><?php echo esc_html($e['abteilung'] ?: '–'); ?></td>
                <td class="tsvp-hide-sm"><?php echo $e['datum'] ? esc_html(wp_date('d.m.Y', strtotime($e['datum']))) : '–'; ?></td>
                <td class="num"><?php echo $e['betrag'] !== null ? esc_html(tsvp_money($e['betrag'])) : '–'; ?></td>
                <td><?php echo tsvp_alt_status_badge('abrechnung', $e['status']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

function tsvp_alt_status_badge($art, $status)
{
    $map = [
        'ueberwiesen'   => ['ausgezahlt', $art === 'kurs' ? 'Verbucht' : 'Überwiesen'],
        'offen'         => ['eingereicht', $art === 'kurs' ? 'Offen' : 'Offen'],
        'wartet_auf_al' => ['pruefung_al', 'Wartet auf AL'],
    ];
    $x = $map[$status] ?? ['eingereicht', $status];
    return '<span class="tsvp-badge tsvp-badge--' . $x[0] . '">' . esc_html($x[1]) . '</span>';
}

/** Anhang (Belegdatei) eines alten Auszahlungsantrags ausliefern – nur für Berechtigte. */
function tsvp_alt_anhang_ausliefern($u)
{
    $id = preg_replace('/[^a-z0-9]/', '', strtolower((string) ($_GET['id'] ?? '')));
    $f  = tsvp_darf_altsystem($u) && strlen($id) === 8 ? tsvp_alt_finden('auszahlung', $id) : null;
    if (!$f || !tsvp_alt_sichtbar($u, $f[0])) {
        wp_die('Kein Zugriff.', 'Vereinsportal', ['response' => 403]);
    }
    $name  = basename((string) ($f[1]['anhang_datei'] ?? ''));
    $datei = $name !== '' ? dirname($f[2]) . '/' . $name : '';
    if ($datei === '' || !is_file($datei)) {
        wp_die('Kein Anhang vorhanden.', 'Vereinsportal', ['response' => 404]);
    }
    $ext = strtolower(pathinfo($datei, PATHINFO_EXTENSION));
    $typ = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'][$ext] ?? 'application/octet-stream';
    nocache_headers();
    header('Content-Type: ' . $typ);
    header('Content-Disposition: inline; filename="beleg-' . $id . '.' . ($ext ?: 'bin') . '"');
    header('Content-Length: ' . filesize($datei));
    header('X-Content-Type-Options: nosniff');
    readfile($datei);
    exit;
}

/** Vorstand setzt „überwiesen“ / „offen“ – schreibt in dieselbe Datei wie das alte Dashboard. */
/** Status eines Eintrags im alten System setzen (überwiesen/offen) – true bei Erfolg. */
function tsvp_alt_status_setzen($u, $art, $id, $neu)
{
    if (!tsvp_is_vorstand($u) || !tsvp_alt_ordner($art)) {
        return false;
    }
    $f = tsvp_alt_finden($art, $id);
    if (!$f || $f[0]['status'] === 'wartet_auf_al') {
        return false;
    }
    $pfad = $f[2];
    $h = fopen($pfad, 'c+');
    if (!$h || !flock($h, LOCK_EX)) {
        return false;
    }
    $json = json_decode(stream_get_contents($h), true);
    if (!is_array($json) || ($json['id'] ?? '') !== $id) {
        flock($h, LOCK_UN);
        fclose($h);
        return false;
    }
    $alt = $json['status'] ?? 'offen';
    $json['status'] = $neu;
    if ($neu === 'ueberwiesen') {
        $json['ueberwiesen_am'] = current_time('c');
        $json['ueberwiesen_durch'] = $u->name . ' (Vereinsportal)';
    } else {
        unset($json['ueberwiesen_am'], $json['ueberwiesen_durch']);
    }

    // Wie im alten Dashboard: Antragsteller/in per Mail informieren
    if ($neu === 'ueberwiesen' && $alt !== 'ueberwiesen' && $art !== 'kurs') {
        if ($art === 'abrechnung') {
            $p  = $json['daten']['personal'] ?? [];
            $an = trim((string) ($p['email'] ?? ''));
            $vor = (string) ($p['vorname'] ?? '');
            $fakten = ['Zeitraum' => $f[0]['was'], 'Abteilung' => $f[0]['abteilung'], 'Betrag' => tsvp_money(tsvp_alt_abrechnung_betrag($json['daten'] ?? []))];
            $iban = (string) ($p['iban'] ?? '');
            $titel = 'Deine Abrechnung wurde überwiesen';
        } else {
            $ul  = ($json['typ'] ?? '') === 'ul';
            $an  = trim((string) ($ul ? ($json['email_ul'] ?? '') : ($json['email_al'] ?? '')));
            $vor = strtok((string) $f[0]['name'], ' ');
            $fakten = ['Abteilung' => $f[0]['abteilung'], 'Betrag' => $f[0]['betrag'] !== null ? tsvp_money($f[0]['betrag']) : (string) ($json['gesamtbetrag'] ?? '')];
            $iban = (string) ($json['iban'] ?? '');
            $titel = 'Deine Auszahlung wurde überwiesen';
        }
        $iban = preg_replace('/\s+/', '', $iban);
        $fakten['Konto'] = $iban !== '' ? '…' . substr($iban, -4) : '';
        $fakten['Überwiesen am'] = wp_date('d.m.Y', time());
        if (is_email($an) && tsvp_mail($an, $titel, [
            'titel'  => $titel,
            'name'   => $vor,
            'text'   => ['der Betrag wurde vom Schatzmeister überwiesen. Je nach Bank kann es ein bis zwei Tage dauern, bis er auf deinem Konto ist.'],
            'fakten' => $fakten,
            'ton'    => 'ok',
        ])) {
            $json['mail_ueberwiesen'] = current_time('c') . ' an ' . $an;
        }
    }

    ftruncate($h, 0);
    rewind($h);
    fwrite($h, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    fflush($h);
    flock($h, LOCK_UN);
    fclose($h);
    delete_transient('tsvp_alt_liste_' . $art);
    return true;
}

/**
 * Vorstand gibt eine noch wartende Abrechnung des alten Systems ohne Unterschrift frei.
 * Macht dasselbe wie die alte Freigabe-Seite (abrechnung-relay.php, action=archiv):
 * Archiv-Datei {jahr}/{abteilung}/… anlegen und die Einreichung auf „freigegeben“ setzen –
 * dadurch lehnt das alte System eine spätere Freigabe über den AL-Link ab („bereits freigegeben“).
 * Rückgabe: Archiv-ID, 'schon' oder false.
 */
function tsvp_alt_vorstand_freigeben($u, $id)
{
    if (!tsvp_is_vorstand($u) || !preg_match('/^[a-z0-9]{8}$/', $id)) {
        return false;
    }
    $basis = tsvp_alt_basis();
    $temp  = $basis . 'abrechnung-data/' . $id . '.json';
    if (!is_file($temp)) {
        return false;
    }
    $h = fopen($temp, 'c+');
    if (!$h || !flock($h, LOCK_EX)) {
        return false;
    }
    $d = json_decode(stream_get_contents($h), true);
    $fertig = function ($r) use ($h) { flock($h, LOCK_UN); fclose($h); return $r; };
    if (!is_array($d)) {
        return $fertig(false);
    }
    if (($d['_status'] ?? 'offen') !== 'offen') {
        return $fertig('schon');
    }
    $p    = $d['personal'] ?? [];
    $abt  = trim((string) ($p['abteilung'] ?? ''));
    $name = trim(($p['vorname'] ?? '') . ' ' . ($p['name'] ?? '')) ?: 'Unbekannt';
    $q    = 'Q' . ($d['quartal']['quartal'] ?? '');
    $jahr = preg_replace('/\D/', '', (string) ($d['quartal']['jahr'] ?? '')) ?: gmdate('Y');
    if ($abt === '') {
        return $fertig(false);
    }
    // Ordner und Dateiname wie im alten System
    $ordner = $basis . 'abrechnung-archiv/' . $jahr . '/' . preg_replace('/[^a-zA-Z0-9äöüÄÖÜß\-]/', '_', $abt) . '/';
    if (!is_dir($ordner) && !wp_mkdir_p($ordner)) {
        return $fertig(false);
    }
    if (!is_file($ordner . 'index.php')) {
        @file_put_contents($ordner . 'index.php', '<?php // Silence is golden');
    }
    $zeichen = 'abcdefghjkmnpqrstuvwxyz23456789';
    $neu = '';
    for ($i = 0; $i < 8; $i++) {
        $neu .= $zeichen[random_int(0, strlen($zeichen) - 1)];
    }
    $daten = $d;
    unset($daten['_status'], $daten['_eingereicht_am']);
    $daten['quartal_daten']     = $d['quartal'] ?? [];
    $daten['unterschriftUL']    = $d['sigUL'] ?? '';
    $daten['unterschriftAL']    = '';
    $daten['freigabe_vorstand'] = ['name' => $u->name, 'am' => current_time('c')];
    unset($daten['sigUL']);
    $eintrag = [
        'id'            => $neu,
        'archiviert_am' => current_time('c'),
        'jahr'          => $jahr,
        'quartal'       => $q,
        'abteilung'     => $abt,
        'name'          => $name,
        'daten'         => $daten,
    ];
    $datei = $ordner . $jahr . '_' . $q . '_' . preg_replace('/[^a-zA-Z0-9]/', '', $name) . '_' . $neu . '.json';
    if (file_put_contents($datei, json_encode($eintrag, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
        return $fertig(false);
    }
    // Einreichung sperren – wie die alte Freigabe-Seite
    $d['_status']            = 'freigegeben';
    $d['_freigegeben_am']    = current_time('c');
    $d['_archiv_id']         = $neu;
    $d['_freigegeben_durch'] = $u->name . ' (Vorstand, Vereinsportal)';
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, json_encode($d, JSON_UNESCAPED_UNICODE));
    fflush($h);
    $fertig(true);
    delete_transient('tsvp_alt_liste_abrechnung');

    // Übungsleiter informieren (ohne PDF – die Abrechnung ist im Portal einsehbar)
    $an = trim((string) ($p['email'] ?? ''));
    if (is_email($an)) {
        tsvp_mail($an, 'Deine Abrechnung wurde freigegeben', [
            'titel'  => 'Deine Abrechnung wurde freigegeben',
            'name'   => (string) ($p['vorname'] ?? ''),
            'text'   => ['deine Übungsleiter-Abrechnung wurde vom Vorstand freigegeben und an den Schatzmeister weitergegeben.'],
            'fakten' => ['Zeitraum' => trim($q . ' ' . $jahr), 'Abteilung' => $abt, 'Betrag' => tsvp_money(tsvp_alt_abrechnung_betrag($d))],
            'ton'    => 'ok',
            'ohne_link' => true,
        ]);
    }
    // Schatzmeister wie bisher informieren
    tsvp_mail('schatzmeister@tsv-much.de', 'Freigegebene ÜL-Abrechnung – ' . $name . ' (' . $abt . ', ' . $q . '/' . $jahr . ')', [
        'titel'  => 'ÜL-Abrechnung freigegeben',
        'text'   => ['Freigegeben durch den Vorstand (' . $u->name . ') ohne Unterschrift der Abteilungsleitung. Details und IBAN stehen im Vereinsportal.'],
        'fakten' => ['Name' => $name, 'Abteilung' => $abt, 'Quartal' => $q . ' / ' . $jahr, 'Betrag' => tsvp_money(tsvp_alt_abrechnung_betrag($d)), 'Archiv-ID' => $neu],
        'ton'    => 'ok',
    ]);
    return $neu;
}

function tsvp_action_alt_freigeben($u)
{
    $id = preg_replace('/[^a-z0-9]/', '', strtolower((string) tsvp_post('id')));
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $r = tsvp_alt_vorstand_freigeben($u, $id);
    if ($r === 'schon') {
        tsvp_redirect(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => 'abrechnung', 'tsvp_msg' => 'alt_schon_frei']);
    }
    if (!$r) {
        tsvp_redirect(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => 'abrechnung', 'alt' => $id, 'tsvp_msg' => 'alt_fehler']);
    }
    tsvp_redirect(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => 'abrechnung', 'alt' => $r, 'tsvp_msg' => 'alt_freigegeben']);
}

function tsvp_action_alt_status($u)
{
    $art = sanitize_key(tsvp_post('art'));
    $id  = preg_replace('/[^a-z0-9]/', '', strtolower((string) tsvp_post('id')));
    $neu = tsvp_post('status') === 'ueberwiesen' ? 'ueberwiesen' : 'offen';
    $zurueck = ['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => $art, 'alt' => $id];
    if (!tsvp_is_vorstand($u) || !tsvp_alt_ordner($art)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    if (!tsvp_alt_status_setzen($u, $art, $id, $neu)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'alt_fehler']);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => $neu === 'ueberwiesen' ? ($art === 'kurs' ? 'alt_verbucht' : 'alt_ueberwiesen') : 'alt_offen']);
}

/** Vorstand löscht einen Eintrag des alten Systems endgültig (Datei + Belegdatei/PDF daneben). */
function tsvp_action_alt_loeschen($u)
{
    $art = sanitize_key(tsvp_post('art'));
    if (!tsvp_is_vorstand($u) || !tsvp_alt_ordner($art)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $ids = tsvp_alt_ids(tsvp_post('ids', []) ?: [tsvp_post('id')]);
    $geloescht = 0;
    foreach ($ids as $id) {
        $f = tsvp_alt_finden($art, $id);
        if (!$f) {
            continue;
        }
        $pfad = $f[2];
        $dir  = dirname($pfad) . '/';
        $anhang = basename((string) ($f[1]['anhang_datei'] ?? ''));
        if ($anhang !== '' && is_file($dir . $anhang)) {
            @unlink($dir . $anhang);
        }
        $pdf = preg_replace('/\.json$/', '.pdf', $pfad);
        if ($pdf !== $pfad && is_file($pdf)) {
            @unlink($pdf);
        }
        if (@unlink($pfad)) {
            $geloescht++;
        }
        delete_transient('tsvp_alt_liste_' . $art);
    }
    $msg = !$geloescht ? 'alt_fehler' : ($geloescht === 1 ? 'alt_geloescht' : 'alt_geloescht_mehr');
    tsvp_redirect(['bereich' => tsvp_alt_bereich($art), 'tsvp_msg' => $msg]);
}

/** Bereinigte, eindeutige IDs (8 Zeichen) aus einem Array oder einer Kommaliste. */
function tsvp_alt_ids($roh)
{
    $roh = is_array($roh) ? $roh : explode(',', (string) $roh);
    $ids = [];
    foreach ($roh as $x) {
        $x = preg_replace('/[^a-z0-9]/', '', strtolower((string) $x));
        if (strlen($x) === 8) {
            $ids[$x] = true;
        }
    }
    return array_slice(array_keys($ids), 0, 500);
}

/* ------------------------------------------------------------------ */
/* Ansichten                                                           */
/* ------------------------------------------------------------------ */

function tsvp_view_altsystem($u)
{
    $art = isset($_GET['art'], tsvp_alt_arten()[$_GET['art']]) ? sanitize_key($_GET['art']) : 'abrechnung';
    $id  = preg_replace('/[^a-z0-9]/', '', strtolower((string) ($_GET['alt'] ?? '')));
    if (!tsvp_darf_altsystem($u) && !(strlen($id) === 8 && tsvp_alt_darf_oeffnen($u, $art, $id))) {
        tsvp_empty('Kein Zugriff');
        return;
    }
    if (strlen($id) === 8) {
        tsvp_view_altsystem_detail($u, $art, $id);
        return;
    }
    if (!empty($_GET['druck'])) {
        tsvp_view_altsystem_druck($u, $art, tsvp_alt_ids($_GET['ids'] ?? []));
        return;
    }
    $liste = tsvp_alt_liste($art, !empty($_GET['neu_laden']));
    $jahr  = isset($_GET['jahr']) ? preg_replace('/\D/', '', $_GET['jahr']) : '';
    $abt   = isset($_GET['abt']) ? sanitize_text_field(wp_unslash($_GET['abt'])) : '';
    $such  = isset($_GET['suche']) ? mb_strtolower(sanitize_text_field(wp_unslash($_GET['suche']))) : '';
    $stat  = isset($_GET['status']) ? sanitize_key($_GET['status']) : '';

    $sichtbar = array_values(array_filter((array) $liste, function ($e) use ($u) { return tsvp_alt_sichtbar($u, $e); }));
    $jahre = array_values(array_unique(array_filter(array_column($sichtbar, 'jahr'))));
    rsort($jahre);
    $abts = array_values(array_unique(array_filter(array_column($sichtbar, 'abteilung'))));
    sort($abts);
    $rows = array_values(array_filter($sichtbar, function ($e) use ($jahr, $abt, $such, $stat) {
        return (!$jahr || $e['jahr'] === $jahr) && (!$abt || $e['abteilung'] === $abt)
            && (!$stat || $e['status'] === $stat)
            && (!$such || strpos(mb_strtolower($e['name'] . ' ' . $e['was'] . ' ' . $e['abteilung']), $such) !== false);
    }));
    $link = function ($extra = []) use ($art) {
        return tsvp_link(array_merge(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => $art], $extra));
    };
    ?>
    <?php if ($liste === null) : ?>
        <div class="tsvp-empty"><strong>Keine Daten des alten Systems gefunden</strong><p>Die Ordner der bisherigen Formulare wurden im Hauptverzeichnis der Homepage nicht gefunden.</p>
            <a class="tsvp-btn" href="<?php echo $link(['neu_laden' => 1]); ?>">Erneut laden</a></div>
        <?php return;
    endif;

    if ($rows && function_exists('tsvp_abr_kacheln')) {
        $dj = wp_date('Y', time());
        $letzte = $rows[0];
        $warte = count(array_filter($rows, function ($e) { return $e['status'] === 'wartet_auf_al'; }));
        $offen = array_filter($rows, function ($e) { return $e['status'] === 'offen'; });
        tsvp_abr_kacheln([
            ['Einträge', (string) count($rows), 'in der Auswahl', 'blau'],
            ['Dieses Jahr', (string) count(array_filter($rows, function ($e) use ($dj) { return $e['jahr'] === $dj; })), $dj, 'gelb'],
            ['Wartet auf AL', (string) $warte, 'nicht freigegeben', 'orange'],
            [$art === 'kurs' ? 'Nicht verbucht' : 'Ausstehend', (string) count($offen), $art === 'kurs' ? 'nicht verbucht' : 'nicht überwiesen', 'rot'],
        ]);
    } ?>

    <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-card tsvp-abr-filter">
        <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
        <input type="hidden" name="bereich" value="abrechnungen"><input type="hidden" name="tab" value="alt">
        <select name="art" onchange="this.form.submit()" aria-label="Art" class="tsvp-abr-filter__art">
            <?php foreach (tsvp_alt_arten() as $k => $a) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($art, $k); ?>><?php echo esc_html($a[0]); ?></option><?php endforeach; ?></select>
        <input type="search" name="suche" value="<?php echo esc_attr($such); ?>" placeholder="Suchen …" aria-label="Suchen">
        <select name="jahr" onchange="this.form.submit()" aria-label="Jahr"><option value="">Alle Jahre</option>
            <?php foreach ($jahre as $j) : ?><option<?php selected($jahr, $j); ?>><?php echo esc_html($j); ?></option><?php endforeach; ?></select>
        <?php if (tsvp_is_vorstand($u)) : ?>
            <select name="abt" onchange="this.form.submit()" aria-label="Abteilung"><option value="">Alle Abteilungen</option>
                <?php foreach ($abts as $a) : ?><option<?php selected($abt, $a); ?>><?php echo esc_html($a); ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <select name="status" onchange="this.form.submit()" aria-label="Status"><option value="">Alle Status</option>
            <option value="offen"<?php selected($stat, 'offen'); ?>>Offen</option>
            <option value="ueberwiesen"<?php selected($stat, 'ueberwiesen'); ?>><?php echo $art === 'kurs' ? 'Verbucht' : 'Überwiesen'; ?></option>
            <option value="wartet_auf_al"<?php selected($stat, 'wartet_auf_al'); ?>>Wartet auf AL</option>
        </select>
        <noscript><button class="tsvp-btn tsvp-btn--sm">Filtern</button></noscript>
        <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo $link(['neu_laden' => 1]); ?>" title="Daten aus dem alten System neu einlesen" aria-label="Neu laden">↻</a>
    </form>

    <?php if ($rows && function_exists('tsvp_abr_balken')) {
        $pa = [];
        foreach ($rows as $e) {
            $pa[$e['abteilung'] ?: '–'] = ($pa[$e['abteilung'] ?: '–'] ?? 0) + (float) $e['betrag'];
        }
        tsvp_abr_balken($art === 'abrechnung' ? 'Vergütung pro Abteilung' : ($art === 'kurs' ? 'Einnahmen pro Abteilung' : 'Auszahlungen pro Abteilung'), $pa);
    }

    if (!$rows) : ?>
        <?php tsvp_empty('Keine Einträge', $sichtbar ? 'Keine Einträge für diese Filter.' : 'Im alten System gibt es hierzu keine Einträge' . (tsvp_is_vorstand($u) ? '.' : ' für deine Abteilung.')); ?>
        <?php return;
    endif;
    $summe = array_sum(array_map(function ($e) { return (float) $e['betrag']; }, $rows)); ?>
    <div class="tsvp-alt-auswahl" data-alt-auswahl>
        <span class="tsvp-small" data-alt-zahl>Keine ausgewählt</span>
        <span class="tsvp-small tsvp-muted tsvp-abr-anzahl"><?php echo count($rows); ?> Einträge<?php echo $summe ? ' · ' . esc_html(tsvp_money($summe)) : ''; ?></span>
        <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" target="_blank" class="tsvp-form tsvp-form--inline" data-alt-sammel>
            <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
            <input type="hidden" name="bereich" value="abrechnungen"><input type="hidden" name="tab" value="alt"><input type="hidden" name="art" value="<?php echo esc_attr($art); ?>"><input type="hidden" name="druck" value="1">
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit" disabled>Auswahl als PDF</button>
        </form>
        <?php if (tsvp_is_vorstand($u) && !tsvp_in_ansicht($u)) : ?>
            <form method="post" class="tsvp-form tsvp-form--inline" data-alt-sammel>
                <?php tsvp_form_fields('alt_loeschen'); ?><input type="hidden" name="art" value="<?php echo esc_attr($art); ?>">
                <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" type="submit" disabled data-confirm="Die ausgewählten Einträge endgültig löschen? Sie verschwinden auch aus dem alten System und lassen sich nicht wiederherstellen.">Löschen</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="tsvp-tablewrap"><table class="tsvp-table">
        <thead><tr><th class="tsvp-alt-cb"><input type="checkbox" data-alt-alle aria-label="Alle auswählen"></th><th>Name</th><th>Abteilung</th><th><?php echo $art === 'abrechnung' ? 'Zeitraum' : ($art === 'kurs' ? 'Kurs' : 'Art'); ?></th><th>Eingang</th><th class="num">Betrag</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $e) : $l = $link(['alt' => $e['id']]); ?>
            <tr class="is-klickbar" data-href="<?php echo $l; ?>">
                <td class="tsvp-alt-cb"><input type="checkbox" value="<?php echo esc_attr($e['id']); ?>" data-alt-id aria-label="<?php echo esc_attr(($e['name'] ?: 'Eintrag') . ' auswählen'); ?>"></td>
                <td><a href="<?php echo $l; ?>"><strong><?php echo esc_html($e['name'] ?: '–'); ?></strong></a><?php if ($art === 'abrechnung' && tsvp_is_vorstand($u) && tsvp_alt_person_im_portal($e['email'] ?? '', $e['name'])) : ?> <span class="tsvp-alt-importal" title="Bereits im Portal angelegt">✓ im Portal</span><?php endif; ?></td>
                <td><?php echo esc_html($e['abteilung'] ?: '–'); ?></td>
                <td><?php echo esc_html($e['was'] ?: '–'); ?></td>
                <td><?php echo $e['datum'] ? esc_html(wp_date('d.m.Y', strtotime($e['datum']))) : '–'; ?></td>
                <td class="num"><?php echo $e['betrag'] !== null ? esc_html(tsvp_money($e['betrag'])) : '–'; ?></td>
                <td><?php echo tsvp_alt_status_badge($art, $e['status']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

/** Personenbezogene Angaben einer alten Übungsleiter-Abrechnung (oder []). */
function tsvp_alt_personal($id)
{
    $f = tsvp_alt_finden('abrechnung', $id);
    if (!$f) {
        return [];
    }
    list($eintrag, $d) = $f;
    $p = $eintrag['status'] === 'wartet_auf_al' ? ($d['personal'] ?? []) : ($d['daten']['personal'] ?? []);
    return is_array($p) ? $p : [];
}

/** Gibt es die Person aus dem alten System schon im Portal? Abgleich über E-Mail, sonst über den Namen. */
function tsvp_alt_person_im_portal($email, $name)
{
    static $alle = null;
    if ($alle === null) {
        global $wpdb;
        $alle = (array) $wpdb->get_results('SELECT id, name, email FROM ' . tsvp_t('benutzer') . ' WHERE geloescht = 0');
    }
    $norm = function ($s) { return preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $s))); };
    $email = $norm($email);
    $name  = $norm($name);
    foreach ($alle as $b) {
        if ($email !== '' && $norm($b->email) === $email) {
            return $b;
        }
    }
    foreach ($alle as $b) {
        if ($name !== '' && $norm($b->name) === $name) {
            return $b;
        }
    }
    return null;
}

/** Vorbelegung für „Person anlegen“ aus einer alten Abrechnung. */
function tsvp_alt_person_vorlage($id)
{
    $p = tsvp_alt_personal($id);
    if (!$p) {
        return null;
    }
    $t = function ($k) use ($p) { return trim((string) ($p[$k] ?? '')); };
    $abt = 0;
    foreach (array_keys((array) tsvp_abteilungen()) as $aid) {
        if (tsvp_alt_abteilung_passt($t('abteilung'), $aid)) {
            $abt = (int) $aid;
            break;
        }
    }
    $geb = $t('geburtsdatum');
    if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $geb, $m)) {
        $geb = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    $satz = (float) str_replace(',', '.', $t('stundensatz'));
    return (object) array_filter([
        'name'         => trim($t('vorname') . ' ' . $t('name')),
        'email'        => strtolower($t('email')),
        'abteilung_id' => $abt,
        'stundensatz'  => $satz > 0 ? $satz : null,
        'strasse'      => $t('strasse'),
        'plz'          => $t('plz'),
        'ort'          => $t('ort'),
        'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $geb) ? $geb : '',
        'iban'         => tsvp_normalize_iban($t('iban')),
    ], function ($v) { return $v !== '' && $v !== null && $v !== 0; });
}

/** Box in der alten Abrechnung: angelegt ✓ oder „Als Übungsleiter anlegen“. */
function tsvp_alt_person_box($u, $id, $p)
{
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        return;
    }
    $name = trim(($p['vorname'] ?? '') . ' ' . ($p['name'] ?? ''));
    $b = tsvp_alt_person_im_portal($p['email'] ?? '', $name);
    if ($b) : ?>
        <div class="tsvp-card tsvp-alt-person is-da">
            <span class="tsvp-st tsvp-st--gruen">✓ Bereits im Portal angelegt</span>
            <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'person' => (int) $b->id]); ?>"><?php echo esc_html($b->name); ?> öffnen</a>
        </div>
    <?php else : ?>
        <div class="tsvp-card tsvp-alt-person">
            <div><strong>Noch nicht im Portal</strong>
                <p class="tsvp-small tsvp-muted">Legt die Person mit den Angaben aus dieser Abrechnung an. Du siehst alles vorher und kannst Lizenz und Rolle ergänzen.</p></div>
            <a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'person' => 'neu', 'aus_alt' => $id]); ?>">+ Als Übungsleiter anlegen</a>
        </div>
    <?php endif;
}

/** Alte Übungsleiter-Abrechnungen, die zu einer Person im Portal gehören (Abgleich über E-Mail, sonst Name). Nur Anzeige – nichts wird kopiert. */
function tsvp_alt_abrechnungen_der_person($p)
{
    $norm = function ($s) { return preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $s))); };
    $mail = $norm($p->email ?? '');
    $name = $norm($p->name ?? '');
    $out = [];
    foreach ((array) tsvp_alt_liste('abrechnung') as $e) {
        $em = $norm($e['email'] ?? '');
        if (($mail !== '' && $em === $mail) || ($name !== '' && $norm($e['name']) === $name)) {
            $out[] = $e;
        }
    }
    return $out;
}

/** Box auf der Personenseite (nur Vorstand): Abrechnungen aus dem alten System. */
function tsvp_alt_person_box_liste($u, $p)
{
    if (tsvp_in_ansicht($u) || !empty($p->geloescht)) {
        return;
    }
    $rows = tsvp_alt_abrechnungen_der_person($p);
    $summe = array_sum(array_map(function ($e) { return (float) $e['betrag']; }, $rows)); ?>
    <div class="tsvp-card tsvp-alt-personliste">
        <div class="tsvp-lizenzen__titel"><strong>Abrechnungen aus dem alten System</strong>
            <small class="tsvp-muted">Nur verknüpft, nicht kopiert – die Originale bleiben unverändert im alten System. Zugeordnet über E-Mail-Adresse oder Namen. Sieht derzeit nur der Vorstand.</small></div>
        <?php if (!$rows) : ?>
            <p class="tsvp-muted tsvp-small">Keine alten Abrechnungen gefunden.</p>
        <?php else : ?>
            <div class="tsvp-tablewrap"><table class="tsvp-table">
                <thead><tr><th>Zeitraum</th><th class="tsvp-hide-sm">Abteilung</th><th class="tsvp-hide-sm">Eingang</th><th class="num">Betrag</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $e) : $l = tsvp_link(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => 'abrechnung', 'alt' => $e['id']]); ?>
                    <tr class="is-klickbar" data-href="<?php echo $l; ?>">
                        <td><a href="<?php echo $l; ?>"><strong><?php echo esc_html($e['was'] ?: '–'); ?></strong></a></td>
                        <td class="tsvp-hide-sm"><?php echo esc_html($e['abteilung'] ?: '–'); ?></td>
                        <td class="tsvp-hide-sm"><?php echo $e['datum'] ? esc_html(wp_date('d.m.Y', strtotime($e['datum']))) : '–'; ?></td>
                        <td class="num"><?php echo $e['betrag'] !== null ? esc_html(tsvp_money($e['betrag'])) : '–'; ?></td>
                        <td><?php echo tsvp_alt_status_badge('abrechnung', $e['status']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p class="tsvp-small tsvp-muted"><?php echo count($rows); ?> <?php echo count($rows) === 1 ? 'Abrechnung' : 'Abrechnungen'; ?> · zusammen <?php echo esc_html(tsvp_money($summe)); ?></p>
        <?php endif; ?>
    </div>
    <?php
}

function tsvp_alt_sig($src, $label)
{
    if (!is_string($src) || strpos($src, 'data:image/') !== 0) {
        return '<div class="tsvp-alt-sig"><span>' . esc_html($label) . '</span><em>nicht unterschrieben</em></div>';
    }
    return '<div class="tsvp-alt-sig"><span>' . esc_html($label) . '</span><img src="' . esc_attr($src) . '" alt="Unterschrift ' . esc_attr($label) . '"></div>';
}

/** Mehrere Einträge untereinander, je Eintrag eine Seite – zum Drucken bzw. Speichern als PDF. */
function tsvp_view_altsystem_druck($u, $art, $ids)
{
    ?>
    <div class="tsvp-alt-druckleiste tsvp-noprint">
        <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => $art]); ?>">← Zur Liste</a>
        <span class="tsvp-small tsvp-muted"><?php echo count($ids); ?> Einträge · Im Druckfenster „Als PDF speichern“ wählen.</span>
        <button type="button" class="tsvp-btn tsvp-btn--sm" data-print>PDF / Drucken</button>
    </div>
    <?php
    if (!$ids) {
        tsvp_empty('Nichts ausgewählt', 'Bitte in der Liste Einträge auswählen.');
        return;
    }
    echo '<div data-autodruck></div>';
    foreach ($ids as $id) {
        echo '<section class="tsvp-alt-seite">';
        tsvp_view_altsystem_detail($u, $art, $id, true);
        echo '</section>';
    }
}

function tsvp_view_altsystem_detail($u, $art, $id, $druck = false)
{
    if (!$druck) {
        tsvp_back(tsvp_alt_arten()[$art][0], ['bereich' => tsvp_alt_bereich($art)]);
    }
    if (!$druck && $art === 'abrechnung' && !empty($_GET['bearbeiten']) && function_exists('tsvp_korrektur_darf') && tsvp_korrektur_darf($u)) {
        tsvp_alt_korr_form($u, $id);
        return;
    }
    $f = tsvp_alt_finden($art, $id);
    if ($f && !tsvp_alt_sichtbar($u, $f[0])) {
        $f = null;
    }
    if (!$f) {
        if (!$druck) {
            tsvp_empty('Nicht gefunden', 'Der Eintrag ist nicht (mehr) vorhanden oder du darfst ihn nicht sehen.');
        }
        return;
    }
    list($eintrag, $d) = $f;
    $wartet = $eintrag['status'] === 'wartet_auf_al';
    if ($wartet && $art === 'abrechnung') {
        // Eingereicht, noch nicht freigegeben: die Formulardaten liegen direkt in der Datei
        $d = ['daten' => $d + ['quartal_daten' => $d['quartal'] ?? [], 'unterschriftUL' => $d['sigUL'] ?? '']];
    }
    if ($wartet && $art === 'auszahlung') {
        $d['typ'] = 'ul';
    }
    $iban = function ($i) {
        $i = preg_replace('/\s+/', '', (string) $i);
        return $i === '' ? '–' : tsvp_iban_format($i);
    };
    ?>
    <div class="tsvp-pagehead"><div><h2><?php echo esc_html($eintrag['name'] ?: '–'); ?></h2>
        <p class="tsvp-muted"><?php echo esc_html($eintrag['was'] . ' · ' . $eintrag['abteilung']); ?> · altes System</p></div>
        <div class="tsvp-pagehead__actions"><?php echo tsvp_alt_status_badge($art, $eintrag['status']); ?><button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button>
            <?php if (!$druck && $art === 'abrechnung' && function_exists('tsvp_korrektur_darf') && tsvp_korrektur_darf($u)) : ?><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-noprint" href="<?php echo esc_url(tsvp_link(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => 'abrechnung', 'alt' => $id, 'bearbeiten' => 1])); ?>">✎ Bearbeiten</a><?php endif; ?>
            <?php if (!$druck && tsvp_is_vorstand($u) && !tsvp_in_ansicht($u)) : ?>
                <form method="post" class="tsvp-form tsvp-form--inline">
                    <?php tsvp_form_fields('alt_loeschen'); ?><input type="hidden" name="art" value="<?php echo esc_attr($art); ?>"><input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
                    <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" type="submit" data-confirm="Diesen Eintrag endgültig löschen? Er verschwindet auch aus dem alten System und lässt sich nicht wiederherstellen.">Löschen</button>
                </form>
            <?php endif; ?></div></div>

    <?php if (function_exists('tsvp_druck_kopf')) {
        tsvp_druck_kopf(['abrechnung' => 'Übungsleiter-Abrechnung', 'auszahlung' => 'Auszahlungsantrag', 'kurs' => 'Kursabrechnung'][$art], (string) ($eintrag['name'] ?: '–'), [
            'Zeitraum' => $art === 'abrechnung' ? (preg_match('/Q([1-4])\s*(\d{4})/', $eintrag['was'], $zq) ? tsvp_quartal_label($zq[2] . '-Q' . $zq[1]) : $eintrag['was']) : '', 'Abteilung' => $eintrag['abteilung'], 'Beleg-Nr.' => strtoupper($id),
            'Status' => ['wartet_auf_al' => 'Wartet auf Freigabe', 'offen' => 'Freigegeben', 'ueberwiesen' => $art === 'kurs' ? 'Verbucht' : 'Überwiesen'][$eintrag['status']] ?? '',
        ]);
    } ?>
    <?php if ($druck) :
        // keine Hinweise/Buttons im Druck
    elseif ($wartet && $art === 'abrechnung' && !tsvp_in_ansicht($u) && tsvp_darf_altsystem($u) && !tsvp_alt_ist_eigene($u, $eintrag)) :
        $freigabe = add_query_arg(['al' => 1, 'id' => $id], apply_filters('tsvp_alt_abrechnung_formular', 'https://tsv-much.de/UL_Abrechnung_TSV_Much.html')); ?>
        <div class="tsvp-card tsvp-alt-freigabe">
            <div><strong>Wartet auf die Unterschrift der Abteilungsleitung</strong>
                <p class="tsvp-small tsvp-muted">Öffnet die Freigabe-Seite des alten Systems – dieselbe wie aus der E-Mail an die Abteilungsleitung. Dort prüfen, unterschreiben und „Freigeben &amp; archivieren“ tippen. Danach bekommen Schatzmeister und Vorstand wie gewohnt eine Mail, und die Abrechnung steht hier als freigegeben.<?php echo tsvp_is_vorstand($u) ? ' Ist der Eintrag erledigt oder doppelt, kannst du ihn oben löschen.' : ''; ?></p></div>
            <div class="tsvp-alt-freigabe__knoepfe">
                <a class="tsvp-btn" href="<?php echo esc_url($freigabe); ?>" target="_blank" rel="noopener">Prüfen &amp; unterschreiben ↗</a>
                <?php if (tsvp_is_vorstand($u)) : ?>
                    <form method="post" class="tsvp-form tsvp-form--inline">
                        <?php tsvp_form_fields('alt_freigeben'); ?><input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
                        <button class="tsvp-btn tsvp-btn--primary" type="submit" data-confirm="Ohne Unterschrift als Vorstand freigeben? Die Abrechnung wird archiviert, der Schatzmeister und die Person bekommen eine E-Mail, und der Freigabe-Link der Abteilungsleitung funktioniert danach nicht mehr.">Ohne Unterschrift freigeben (Vorstand)</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif ($wartet) : ?>
        <div class="tsvp-notice tsvp-notice--warn">Wurde im alten System eingereicht, aber von der Abteilungsleitung noch nicht freigegeben. Die Freigabe läuft weiter über den Link aus der E-Mail an die Abteilungsleitung.<?php echo tsvp_is_vorstand($u) ? ' Ist der Eintrag erledigt oder doppelt, kannst du ihn oben löschen.' : ''; ?></div>
    <?php elseif (tsvp_is_vorstand($u) && !tsvp_in_ansicht($u)) :
        $ist = $eintrag['status'] === 'ueberwiesen'; ?>
        <form method="post" class="tsvp-card tsvp-alt-status">
            <?php tsvp_form_fields('alt_status'); ?>
            <input type="hidden" name="art" value="<?php echo esc_attr($art); ?>"><input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="status" value="<?php echo $ist ? 'offen' : 'ueberwiesen'; ?>">
            <div><strong><?php echo $ist ? ($art === 'kurs' ? 'Verbucht' : 'Überwiesen') . (!empty($d['ueberwiesen_am']) ? ' am ' . esc_html(wp_date('d.m.Y', strtotime($d['ueberwiesen_am']))) : '') : ($art === 'kurs' ? 'Noch nicht verbucht' : 'Noch nicht überwiesen'); ?></strong>
                <p class="tsvp-small tsvp-muted"><?php echo $ist ? 'Falls das ein Versehen war, kannst du es zurücksetzen.' : ($art === 'kurs' ? 'Markiere die Kursabrechnung, sobald sie verbucht ist.' : 'Nach dem Markieren bekommt die Person eine E-Mail, dass der Betrag überwiesen wurde.'); ?></p></div>
            <?php if ($ist) : ?>
                <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit">Zurück auf „offen“</button>
            <?php else : ?>
                <button class="tsvp-btn" type="submit"><?php echo $art === 'kurs' ? 'Als verbucht markieren' : 'Als überwiesen markieren'; ?></button>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <?php if ($art === 'abrechnung') :
        $daten = $d['daten'] ?? [];
        $p     = $daten['personal'] ?? [];
        if (!$druck) {
            tsvp_alt_person_box($u, $id, (array) $p);
        }
        $q     = $daten['quartal_daten'] ?? ($daten['quartal'] ?? []);
        $zeiten = (array) ($daten['zeiten'] ?? []);
        $fahr  = $daten['fahr'] ?? [];
        $satz  = (float) str_replace(',', '.', (string) ($p['stundensatz'] ?? 0));
        $std   = array_sum(array_map(function ($z) { return (float) str_replace(',', '.', (string) ($z['dauer'] ?? 0)); }, $zeiten));
        $fk    = !empty($fahr['abrechnen']) ? (float) ($fahr['tage'] ?? 0) * (float) ($fahr['km'] ?? 0) * 0.3 : 0;
        $monate = ['1' => ['Januar', 'Februar', 'März'], '2' => ['April', 'Mai', 'Juni'], '3' => ['Juli', 'August', 'September'], '4' => ['Oktober', 'November', 'Dezember']][(string) ($q['quartal'] ?? '')] ?? [];
        ?>
        <?php
        // Tage als Positionen wie im neuen System: Schlüssel „Oktober_5“ → Datum
        $mnr = [];
        foreach ($monate as $i => $m) {
            $mnr[$m] = ((int) ($q['quartal'] ?? 1) - 1) * 3 + $i + 1;
        }
        $jq = (int) ($q['jahr'] ?? 0);
        // Das alte Formular behielt Tage aus anderen Monaten, wenn das Quartal nachträglich gewechselt wurde
        // (Schlüssel „Januar_1_<Zeitstempel>“). Sie zählten dort in der Summe mit, wurden aber nicht gedruckt.
        $alle_monate = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        $pos = [];
        $aus_q = 0;
        foreach ($zeiten as $k => $z) {
            $teile = explode('_', (string) $k);
            $mn = $mnr[$teile[0]] ?? 0;
            $aus = false;
            if (!$mn && ($i = array_search($teile[0], $alle_monate, true)) !== false) {
                $mn = $i + 1;
                $aus = true;
                $aus_q++;
            }
            $tag = (int) ($z['tag'] ?? ($teile[1] ?? 0));
            $pos[] = [
                'aus'     => $aus,
                'sort'    => ($aus ? '1' : '0') . ($mn && $tag && $jq ? sprintf('%04d-%02d-%02d', $jq, $mn, $tag) : (string) $k),
                'datum'   => $mn && $tag && $jq ? sprintf('%02d.%02d.%04d', $tag, $mn, $jq) : (string) $k,
                'zeit'    => !empty($z['von']) ? $z['von'] . '–' . ($z['bis'] ?? '') : '–',
                'stunden' => (float) str_replace(',', '.', (string) ($z['dauer'] ?? 0)),
            ];
        }
        usort($pos, function ($a, $b) { return strcmp($a['sort'], $b['sort']); });
        $pname = trim(($p['vorname'] ?? '') . ' ' . ($p['name'] ?? '')) ?: $eintrag['name'];
        $mail  = trim((string) ($p['email'] ?? ''));
        $ul_am = $wartet ? $eintrag['datum'] : ($daten['_eingereicht_am'] ?? '');
        ?>
        <?php if (function_exists('tsvp_alt_korr_hinweis')) { tsvp_alt_korr_hinweis($f[1]); } ?>
        <div class="tsvp-card">
            <dl class="tsvp-meta">
                <div><dt>Person</dt><dd><?php echo esc_html($pname); ?></dd></div>
                <?php if (is_email($mail)) : ?><div class="tsvp-meta__mail"><dt>E-Mail</dt><dd><a href="mailto:<?php echo esc_attr($mail); ?>"><?php echo esc_html($mail); ?></a></dd></div><?php endif; ?>
                <div><dt>Abteilung</dt><dd><?php echo esc_html($p['abteilung'] ?? $eintrag['abteilung']); ?></dd></div>
                <div><dt><?php echo $wartet ? 'Eingereicht' : 'Freigegeben'; ?></dt><dd><?php echo $eintrag['datum'] ? esc_html(wp_date('d.m.Y, H:i', strtotime($eintrag['datum']))) . ' Uhr' : '–'; ?></dd></div>
                <div><dt>Stundensatz</dt><dd><?php echo esc_html(tsvp_money($satz)); ?></dd></div>
                <div><dt>Stunden</dt><dd><?php echo esc_html(tsvp_num($std)); ?></dd></div>
                <div><dt>Vergütung Stunden</dt><dd><?php echo esc_html(tsvp_money($std * $satz)); ?></dd></div>
                <div><dt>Fahrtkosten</dt><dd><?php echo $fk ? esc_html(tsvp_money($fk)) : '–'; ?></dd></div>
                <div><dt>Gesamt</dt><dd><strong><?php echo esc_html(tsvp_money($std * $satz + $fk)); ?></strong></dd></div>
                <?php if (tsvp_is_vorstand($u) || tsvp_alt_ist_eigene($u, $eintrag)) : ?>
                    <?php if (!empty($p['kontoinhaber'])) : ?><div><dt>Kontoinhaber/in</dt><dd><?php echo esc_html($p['kontoinhaber']); ?></dd></div><?php endif; ?>
                    <div class="tsvp-meta__iban"><dt>IBAN</dt><dd><?php echo esc_html($iban($p['iban'] ?? ($daten['iban'] ?? ''))); ?></dd></div>
                <?php endif; ?>
                <?php if (!empty($d['ueberwiesen_am'])) : ?><div><dt>Überwiesen am</dt><dd><?php echo esc_html(wp_date('d.m.Y', strtotime($d['ueberwiesen_am']))); ?></dd></div><?php endif; ?>
            </dl>

            <?php if ($aus_q) : ?>
                <div class="tsvp-note tsvp-note--warn"><strong><?php echo $aus_q === 1 ? '1 Tag liegt' : $aus_q . ' Tage liegen'; ?> außerhalb des abgerechneten Quartals.</strong>
                    <p>Im alten Formular wurde das Quartal nachträglich gewechselt; diese Tage blieben gespeichert und sind im damaligen Betrag enthalten. Bitte prüfen.</p></div>
            <?php endif; ?>
            <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-table--plain tsvp-postabelle">
                <thead><tr><th>Datum</th><th>Zeit</th><th class="num">Abgerechnete Stunden</th></tr></thead>
                <tbody>
                <?php foreach ($pos as $z) : ?>
                    <tr<?php echo $z['aus'] ? ' class="tsvp-aus-q"' : ''; ?>><td><?php echo esc_html($z['datum']); ?><?php if ($z['aus']) : ?> <span class="tsvp-badge tsvp-badge--warn">nicht im Quartal</span><?php endif; ?></td><td><?php echo esc_html($z['zeit']); ?></td><td class="num"><?php echo esc_html(tsvp_num($z['stunden'])); ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$pos) : ?><tr><td colspan="3" class="tsvp-muted">Keine Einträge.</td></tr><?php endif; ?>
                </tbody>
                <tfoot>
                    <tr><td colspan="2"><?php echo esc_html(tsvp_num($std)); ?> Std. × <?php echo esc_html(tsvp_money($satz)); ?></td><td class="num"><?php echo esc_html(tsvp_money($std * $satz)); ?></td></tr>
                    <?php if ($fk) : ?><tr><td colspan="2">Fahrtkosten: <?php echo esc_html(($fahr['tage'] ?? 0) . ' Tage × ' . ($fahr['km'] ?? 0) . ' km × 0,30 €'); ?></td><td class="num"><?php echo esc_html(tsvp_money($fk)); ?></td></tr><?php endif; ?>
                    <tr class="tsvp-table__total"><td colspan="2">Auszahlungsbetrag</td><td class="num"><?php echo esc_html(tsvp_money($std * $satz + $fk)); ?></td></tr>
                </tfoot>
            </table></div>

            <h3 class="tsvp-sec">Unterschriften</h3>
            <div class="tsvp-sigs">
                <?php
                $sig_ul = (string) ($daten['unterschriftUL'] ?? '');
                tsvp_sig_anzeige($sig_ul, 'Übungsleitung', $pname . ($ul_am ? ', ' . wp_date('d.m.Y, H:i', strtotime($ul_am)) : ''));
                if (!empty($daten['freigabe_vorstand']['name'])) {
                    tsvp_sig_anzeige(TSVP_SIG_VORSTAND, 'Freigabe', $daten['freigabe_vorstand']['name'] . ', ' . wp_date('d.m.Y, H:i', strtotime($daten['freigabe_vorstand']['am'])));
                } else {
                    $sig_al = (string) ($daten['unterschriftAL'] ?? '');
                    tsvp_sig_anzeige($sig_al, 'Freigabe', $wartet ? 'noch offen' : 'Abteilungsleitung' . ($eintrag['datum'] ? ', ' . wp_date('d.m.Y, H:i', strtotime($eintrag['datum'])) : ''));
                }
                ?>
            </div>
        </div>

    <?php elseif ($art === 'auszahlung') :
        $belege = array_filter((array) ($d['belege'] ?? []), function ($b) { return !empty($b['datum']) || !empty($b['verwendung']) || !empty($b['betrag']); }); ?>
        <div class="tsvp-card">
            <dl class="tsvp-meta">
                <div><dt>Antragsteller/in</dt><dd><?php echo esc_html($eintrag['name'] ?: '–'); ?></dd></div>
                <?php $mail = trim((string) ((($d['typ'] ?? '') === 'ul') ? ($d['email_ul'] ?? '') : ($d['email_al'] ?? ''))); if (is_email($mail)) : ?><div class="tsvp-meta__mail"><dt>E-Mail</dt><dd><a href="mailto:<?php echo esc_attr($mail); ?>"><?php echo esc_html($mail); ?></a></dd></div><?php endif; ?>
                <div><dt>Abteilung</dt><dd><?php echo esc_html($eintrag['abteilung']); ?></dd></div>
                <div><dt>Gesamtbetrag</dt><dd><strong><?php echo $eintrag['betrag'] !== null ? esc_html(tsvp_money($eintrag['betrag'])) : esc_html((string) ($d['gesamtbetrag'] ?? '–')); ?></strong></dd></div>
                <div><dt>Eingereicht am</dt><dd><?php echo $eintrag['datum'] ? esc_html(wp_date('d.m.Y, H:i', strtotime($eintrag['datum']))) : '–'; ?></dd></div>
                <div><dt>Kontoinhaber/in</dt><dd><?php echo esc_html($d['kontoinhaber'] ?? '–'); ?></dd></div>
                <div class="tsvp-meta__iban"><dt>IBAN</dt><dd><?php echo esc_html($iban($d['iban'] ?? '')); ?></dd></div>
                <?php if (!empty($d['ueberwiesen_am'])) : ?><div><dt>Überwiesen am</dt><dd><?php echo esc_html(wp_date('d.m.Y', strtotime($d['ueberwiesen_am']))); ?></dd></div><?php endif; ?>
            </dl>
        </div>
        <?php if ($belege) : ?>
            <h3 class="tsvp-anl-verlauf-titel">Belege</h3>
            <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-table--plain">
                <thead><tr><th>Datum</th><th>Verwendung</th><th class="num">Betrag</th></tr></thead>
                <tbody><?php foreach ($belege as $b) : ?><tr><td><?php echo esc_html($b['datum'] ?? ''); ?></td><td><?php echo esc_html($b['verwendung'] ?? ''); ?></td><td class="num"><?php echo esc_html($b['betrag'] ?? ''); ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
        <?php if (!empty($d['anhang_datei'])) : ?>
            <p><a class="tsvp-btn" href="<?php echo esc_url(add_query_arg(['tsvp_datei' => 'altanhang', 'id' => $id], tsvp_page_url())); ?>" target="_blank" rel="noopener">📎 Beleg-Datei öffnen</a></p>
        <?php endif; ?>
        <div class="tsvp-card tsvp-alt-sigs"><?php
            if (($d['typ'] ?? '') === 'ul') {
                echo tsvp_alt_sig($d['unterschrift_ul'] ?? ($d['unterschrift'] ?? ''), 'Übungsleitung') . tsvp_alt_sig($d['unterschrift_al'] ?? '', 'Abteilungsleitung');
            } else {
                echo tsvp_alt_sig($d['unterschrift'] ?? '', 'Antragsteller/in');
            } ?></div>

    <?php else :
        $ein = $d['einnahmen'] ?? []; ?>
        <div class="tsvp-card">
            <dl class="tsvp-meta">
                <div><dt>Kurs</dt><dd><?php echo esc_html($d['kursbezeichnung'] ?? '–'); ?></dd></div>
                <div><dt>Kursleitung</dt><dd><?php echo esc_html($d['name_kursleiter'] ?? '–'); ?></dd></div>
                <div><dt>Abteilung</dt><dd><?php echo esc_html($eintrag['abteilung']); ?></dd></div>
                <div><dt>Zeitraum</dt><dd><?php echo esc_html(trim(($d['kursbeginn'] ?? '') . ' – ' . ($d['kursende'] ?? ''), ' –')); ?></dd></div>
                <div><dt>Termine</dt><dd><?php echo esc_html(trim(($d['anzahl_termine'] ?? '') . ' × ' . ($d['wochentag'] ?? '') . ' ' . ($d['uhrzeit_von'] ?? '') . '–' . ($d['uhrzeit_bis'] ?? ''), ' ×–')); ?></dd></div>
                <div><dt>Mitglieder</dt><dd><?php echo esc_html(($ein['mitglieder_anz'] ?? '0') . ' × ' . ($ein['mitglieder_betrag'] ?? '0') . ' €'); ?></dd></div>
                <div><dt>Nicht-Mitglieder</dt><dd><?php echo esc_html(($ein['nichtmitglieder_anz'] ?? '0') . ' × ' . ($ein['nichtmitglieder_betrag'] ?? '0') . ' €'); ?></dd></div>
                <div><dt>Einnahmen gesamt</dt><dd><strong><?php echo $eintrag['betrag'] !== null ? esc_html(tsvp_money($eintrag['betrag'])) : '–'; ?></strong></dd></div>
            </dl>
        </div>
        <div class="tsvp-card tsvp-alt-sigs"><?php echo tsvp_alt_sig($d['sig_kursleiter'] ?? ($d['unterschrift'] ?? ''), 'Kursleitung') . tsvp_alt_sig($d['sig_al'] ?? '', 'Abteilungsleitung'); ?></div>
    <?php endif;
}
