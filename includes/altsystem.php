<?php
/**
 * Archiv „altes System“: zeigt die Abrechnungen, Auszahlungsanträge und Kursabrechnungen aus den bisherigen
 * Online-Formularen (abrechnung-relay.php, auszahlung-relay.php, kursabrechnung-relay.php im Hauptverzeichnis
 * der Homepage) im Portal an – nur lesend.
 *
 * Die Daten werden über die bestehenden Schnittstellen der Relays geholt (action=liste / detail / anhang).
 * So bleibt das Portal unabhängig davon, wie die Relays ihre Dateien ablegen.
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

function tsvp_darf_altsystem($u)
{
    return $u && (tsvp_is_vorstand($u) || tsvp_is_al($u));
}

/** GET an ein Relay; liefert dekodiertes JSON oder null. */
function tsvp_alt_holen($art, $query, $roh = false)
{
    $arten = tsvp_alt_arten();
    if (!isset($arten[$art])) {
        return null;
    }
    $basis = apply_filters('tsvp_alt_basis_url', home_url('/'));
    $url   = add_query_arg($query, trailingslashit($basis) . $arten[$art][1]);
    $res   = wp_remote_get($url, ['timeout' => 20, 'redirection' => 2, 'headers' => ['Accept' => $roh ? '*/*' : 'application/json']]);
    if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) {
        return null;
    }
    if ($roh) {
        return $res;
    }
    $json = json_decode(wp_remote_retrieve_body($res), true);
    return is_array($json) ? $json : null;
}

/** Liste einer Art – 5 Minuten zwischengespeichert. */
function tsvp_alt_liste($art, $neu = false)
{
    $key = 'tsvp_alt_liste_' . $art;
    if (!$neu) {
        $c = get_transient($key);
        if (is_array($c)) {
            return $c;
        }
    }
    $liste = tsvp_alt_holen($art, ['action' => 'liste']);
    if ($liste === null) {
        return null;
    }
    // Einheitliche Felder für die Anzeige
    $out = [];
    foreach ($liste as $e) {
        if (!is_array($e) || empty($e['id'])) {
            continue;
        }
        if ($art === 'abrechnung') {
            $name = $e['name'] ?? '';
            $was  = trim(($e['quartal'] ?? '') . ' ' . ($e['jahr'] ?? ''));
            $datum = $e['archiviert_am'] ?? '';
            $betrag = null;
        } elseif ($art === 'auszahlung') {
            $name = ($e['typ'] ?? '') === 'ul' ? ($e['name_ul'] ?? '') : ($e['antragsteller'] ?? '');
            $name = $name !== '' ? $name : ($e['kontoinhaber'] ?? '');
            $was  = ($e['typ'] ?? '') === 'ul' ? 'Antrag Übungsleitung' : 'Antrag Abteilungsleitung';
            $datum = $e['eingereicht_am'] ?? '';
            $betrag = tsvp_alt_betrag($e['gesamtbetrag'] ?? '');
        } else {
            $name = $e['name_kursleiter'] ?? '';
            $was  = $e['kursbezeichnung'] ?? 'Kurs';
            $datum = $e['eingereicht_am'] ?? '';
            $betrag = tsvp_alt_betrag($e['gesamteinnahmen'] ?? '');
        }
        $out[] = [
            'id'        => preg_replace('/[^a-z0-9]/', '', strtolower((string) $e['id'])),
            'name'      => (string) $name,
            'abteilung' => (string) ($e['abteilung'] ?? ''),
            'was'       => (string) $was,
            'datum'     => (string) $datum,
            'jahr'      => $datum ? substr($datum, 0, 4) : (string) ($e['jahr'] ?? ''),
            'betrag'    => $betrag,
            'status'    => (string) ($e['status'] ?? 'offen'),
        ];
    }
    set_transient($key, $out, 5 * MINUTE_IN_SECONDS);
    return $out;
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
function tsvp_alt_abteilung_passt($alt, $abteilung_id)
{
    $norm = function ($s) {
        $s = mb_strtolower((string) $s);
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        return preg_replace('/[^a-z0-9]/', '', $s);
    };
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
    return tsvp_is_al($u) && $u->abteilung_id && tsvp_alt_abteilung_passt($e['abteilung'], $u->abteilung_id);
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

/** Anhang (Belegdatei) eines alten Auszahlungsantrags durchreichen – nur für Berechtigte. */
function tsvp_alt_anhang_ausliefern($u)
{
    $id = preg_replace('/[^a-z0-9]/', '', strtolower((string) ($_GET['id'] ?? '')));
    if (!tsvp_darf_altsystem($u) || strlen($id) !== 8) {
        wp_die('Kein Zugriff.', 'Vereinsportal', ['response' => 403]);
    }
    $eintrag = null;
    foreach ((array) tsvp_alt_liste('auszahlung') as $e) {
        if ($e['id'] === $id) {
            $eintrag = $e;
        }
    }
    if (!$eintrag || !tsvp_alt_sichtbar($u, $eintrag)) {
        wp_die('Kein Zugriff.', 'Vereinsportal', ['response' => 403]);
    }
    $res = tsvp_alt_holen('auszahlung', ['action' => 'anhang', 'id' => $id], true);
    if (!$res) {
        wp_die('Kein Anhang vorhanden.', 'Vereinsportal', ['response' => 404]);
    }
    $typ = wp_remote_retrieve_header($res, 'content-type');
    $typ = in_array($typ, ['application/pdf', 'image/png', 'image/jpeg'], true) ? $typ : 'application/octet-stream';
    nocache_headers();
    header('Content-Type: ' . $typ);
    header('Content-Disposition: inline; filename="beleg-' . $id . ($typ === 'application/pdf' ? '.pdf' : ($typ === 'image/png' ? '.png' : '.jpg')) . '"');
    header('X-Content-Type-Options: nosniff');
    echo wp_remote_retrieve_body($res);
    exit;
}

/* ------------------------------------------------------------------ */
/* Ansichten                                                           */
/* ------------------------------------------------------------------ */

function tsvp_view_altsystem($u)
{
    if (!tsvp_darf_altsystem($u)) {
        tsvp_empty('Kein Zugriff');
        return;
    }
    $art = isset($_GET['art'], tsvp_alt_arten()[$_GET['art']]) ? sanitize_key($_GET['art']) : 'abrechnung';
    $id  = preg_replace('/[^a-z0-9]/', '', strtolower((string) ($_GET['alt'] ?? '')));
    if (strlen($id) === 8) {
        tsvp_view_altsystem_detail($u, $art, $id);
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
    <p class="tsvp-muted tsvp-alt-intro">Abrechnungen und Anträge aus den bisherigen Online-Formularen – hier nur zum Ansehen. <?php echo tsvp_is_vorstand($u) ? 'Status „überwiesen“ setzt ihr weiter im alten Dashboard.' : 'Du siehst die Einträge deiner Abteilung.'; ?></p>
    <div class="tsvp-seg tsvp-alt-arten">
        <?php foreach (tsvp_alt_arten() as $k => $a) : ?>
            <a class="<?php echo $k === $art ? 'is-active' : ''; ?>" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => $k]); ?>"><?php echo esc_html($a[0]); ?></a>
        <?php endforeach; ?>
    </div>

    <?php if ($liste === null) : ?>
        <div class="tsvp-empty"><strong>Das alte System ist gerade nicht erreichbar</strong><p>Die Daten werden direkt aus den bisherigen Formularen geladen. Bitte später noch einmal versuchen.</p>
            <a class="tsvp-btn" href="<?php echo $link(['neu_laden' => 1]); ?>">Erneut laden</a></div>
        <?php return;
    endif; ?>

    <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-alt-filter">
        <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
        <input type="hidden" name="bereich" value="abrechnungen"><input type="hidden" name="tab" value="alt"><input type="hidden" name="art" value="<?php echo esc_attr($art); ?>">
        <input type="search" name="suche" value="<?php echo esc_attr($such); ?>" placeholder="Name, Kurs, Abteilung …" aria-label="Suchen">
        <select name="jahr" onchange="this.form.submit()" aria-label="Jahr"><option value="">Alle Jahre</option>
            <?php foreach ($jahre as $j) : ?><option<?php selected($jahr, $j); ?>><?php echo esc_html($j); ?></option><?php endforeach; ?></select>
        <?php if (tsvp_is_vorstand($u)) : ?>
            <select name="abt" onchange="this.form.submit()" aria-label="Abteilung"><option value="">Alle Abteilungen</option>
                <?php foreach ($abts as $a) : ?><option<?php selected($abt, $a); ?>><?php echo esc_html($a); ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <select name="status" onchange="this.form.submit()" aria-label="Status"><option value="">Alle Status</option>
            <option value="offen"<?php selected($stat, 'offen'); ?>>Offen</option>
            <option value="ueberwiesen"<?php selected($stat, 'ueberwiesen'); ?>><?php echo $art === 'kurs' ? 'Verbucht' : 'Überwiesen'; ?></option>
            <?php if ($art === 'kurs') : ?><option value="wartet_auf_al"<?php selected($stat, 'wartet_auf_al'); ?>>Wartet auf AL</option><?php endif; ?>
        </select>
        <a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo $link(['neu_laden' => 1]); ?>" title="Daten neu aus dem alten System laden">↻ Aktualisieren</a>
    </form>

    <?php if (!$rows) : ?>
        <?php tsvp_empty('Keine Einträge', $sichtbar ? 'Keine Einträge für diese Filter.' : 'Im alten System gibt es hierzu keine Einträge' . (tsvp_is_vorstand($u) ? '.' : ' für deine Abteilung.')); ?>
        <?php return;
    endif;
    $summe = array_sum(array_map(function ($e) { return (float) $e['betrag']; }, $rows)); ?>
    <p class="tsvp-small tsvp-muted"><?php echo count($rows); ?> Einträge<?php echo $art !== 'abrechnung' && $summe ? ' · Summe ' . esc_html(tsvp_money($summe)) : ''; ?></p>
    <div class="tsvp-tablewrap"><table class="tsvp-table">
        <thead><tr><th>Name</th><th>Abteilung</th><th><?php echo $art === 'abrechnung' ? 'Zeitraum' : ($art === 'kurs' ? 'Kurs' : 'Art'); ?></th><th>Eingang</th><?php if ($art !== 'abrechnung') : ?><th class="num">Betrag</th><?php endif; ?><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $e) : $l = $link(['alt' => $e['id']]); ?>
            <tr class="is-klickbar" data-href="<?php echo $l; ?>">
                <td><a href="<?php echo $l; ?>"><strong><?php echo esc_html($e['name'] ?: '–'); ?></strong></a></td>
                <td><?php echo esc_html($e['abteilung'] ?: '–'); ?></td>
                <td><?php echo esc_html($e['was'] ?: '–'); ?></td>
                <td><?php echo $e['datum'] ? esc_html(wp_date('d.m.Y', strtotime($e['datum']))) : '–'; ?></td>
                <?php if ($art !== 'abrechnung') : ?><td class="num"><?php echo $e['betrag'] !== null ? esc_html(tsvp_money($e['betrag'])) : '–'; ?></td><?php endif; ?>
                <td><?php echo tsvp_alt_status_badge($art, $e['status']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

function tsvp_alt_sig($src, $label)
{
    if (!is_string($src) || strpos($src, 'data:image/') !== 0) {
        return '<div class="tsvp-alt-sig"><span>' . esc_html($label) . '</span><em>nicht unterschrieben</em></div>';
    }
    return '<div class="tsvp-alt-sig"><span>' . esc_html($label) . '</span><img src="' . esc_attr($src) . '" alt="Unterschrift ' . esc_attr($label) . '"></div>';
}

function tsvp_view_altsystem_detail($u, $art, $id)
{
    tsvp_back(tsvp_alt_arten()[$art][0] . ' (altes System)', ['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => $art]);
    $eintrag = null;
    foreach ((array) tsvp_alt_liste($art) as $e) {
        if ($e['id'] === $id) {
            $eintrag = $e;
        }
    }
    $d = $eintrag && tsvp_alt_sichtbar($u, $eintrag) ? tsvp_alt_holen($art, ['action' => 'detail', 'id' => $id]) : null;
    if (!$d) {
        tsvp_empty('Nicht gefunden', 'Der Eintrag ist nicht (mehr) vorhanden oder du darfst ihn nicht sehen.');
        return;
    }
    $iban = function ($i) {
        $i = preg_replace('/\s+/', '', (string) $i);
        return $i === '' ? '–' : tsvp_iban_format($i);
    };
    ?>
    <div class="tsvp-pagehead"><div><h2><?php echo esc_html($eintrag['name'] ?: '–'); ?></h2>
        <p class="tsvp-muted"><?php echo esc_html($eintrag['was'] . ' · ' . $eintrag['abteilung']); ?> · altes System (nur Ansicht)</p></div>
        <div class="tsvp-pagehead__actions"><?php echo tsvp_alt_status_badge($art, $eintrag['status']); ?><button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button></div></div>

    <?php if ($art === 'abrechnung') :
        $daten = $d['daten'] ?? [];
        $p     = $daten['personal'] ?? [];
        $q     = $daten['quartal_daten'] ?? ($daten['quartal'] ?? []);
        $zeiten = (array) ($daten['zeiten'] ?? []);
        $fahr  = $daten['fahr'] ?? [];
        $satz  = (float) str_replace(',', '.', (string) ($p['stundensatz'] ?? 0));
        $std   = array_sum(array_map(function ($z) { return (float) str_replace(',', '.', (string) ($z['dauer'] ?? 0)); }, $zeiten));
        $fk    = !empty($fahr['abrechnen']) ? (float) ($fahr['tage'] ?? 0) * (float) ($fahr['km'] ?? 0) * 0.3 : 0;
        $monate = ['1' => ['Januar', 'Februar', 'März'], '2' => ['April', 'Mai', 'Juni'], '3' => ['Juli', 'August', 'September'], '4' => ['Oktober', 'November', 'Dezember']][(string) ($q['quartal'] ?? '')] ?? [];
        ?>
        <div class="tsvp-card">
            <dl class="tsvp-meta">
                <div><dt>Name</dt><dd><?php echo esc_html(trim(($p['vorname'] ?? '') . ' ' . ($p['name'] ?? '')) ?: $eintrag['name']); ?></dd></div>
                <div><dt>Abteilung</dt><dd><?php echo esc_html($p['abteilung'] ?? $eintrag['abteilung']); ?></dd></div>
                <div><dt>Zeitraum</dt><dd><?php echo esc_html($eintrag['was']); ?></dd></div>
                <div><dt>Stundensatz</dt><dd><?php echo esc_html(tsvp_money($satz)); ?></dd></div>
                <div><dt>Stunden</dt><dd><?php echo esc_html(tsvp_num($std)); ?></dd></div>
                <?php if ($fk) : ?><div><dt>Fahrtkosten</dt><dd><?php echo esc_html(tsvp_money($fk) . ' (' . ($fahr['tage'] ?? 0) . ' Tage × ' . ($fahr['km'] ?? 0) . ' km)'); ?></dd></div><?php endif; ?>
                <div><dt>Gesamt</dt><dd><strong><?php echo esc_html(tsvp_money($std * $satz + $fk)); ?></strong></dd></div>
                <div><dt>Archiviert am</dt><dd><?php echo $eintrag['datum'] ? esc_html(wp_date('d.m.Y, H:i', strtotime($eintrag['datum']))) : '–'; ?></dd></div>
            </dl>
        </div>
        <h3 class="tsvp-anl-verlauf-titel">Stundennachweis</h3>
        <?php $hat = false;
        foreach ($monate as $m) :
            $tage = array_filter($zeiten, function ($k) use ($m) { return strpos((string) $k, $m . '_') === 0; }, ARRAY_FILTER_USE_KEY);
            if (!$tage) { continue; }
            $hat = true;
            uksort($tage, function ($a, $b) { return (int) explode('_', $a)[1] - (int) explode('_', $b)[1]; }); ?>
            <div class="tsvp-tablewrap tsvp-alt-monat"><table class="tsvp-table tsvp-table--plain">
                <thead><tr><th><?php echo esc_html($m . ' ' . ($q['jahr'] ?? '')); ?></th><th>Beginn</th><th>Ende</th><th class="num">Stunden</th></tr></thead>
                <tbody><?php foreach ($tage as $z) : ?>
                    <tr><td><?php echo esc_html(($z['tag'] ?? '') . '. ' . $m); ?></td><td><?php echo esc_html($z['von'] ?? '–'); ?></td><td><?php echo esc_html($z['bis'] ?? '–'); ?></td><td class="num"><?php echo esc_html(tsvp_num((float) str_replace(',', '.', (string) ($z['dauer'] ?? 0)))); ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endforeach;
        if (!$hat) { echo '<p class="tsvp-muted">Keine Einträge.</p>'; } ?>
        <div class="tsvp-card tsvp-alt-sigs"><?php echo tsvp_alt_sig($daten['unterschriftUL'] ?? '', 'Übungsleitung') . tsvp_alt_sig($daten['unterschriftAL'] ?? '', 'Abteilungsleitung'); ?></div>

    <?php elseif ($art === 'auszahlung') :
        $belege = array_filter((array) ($d['belege'] ?? []), function ($b) { return !empty($b['datum']) || !empty($b['verwendung']) || !empty($b['betrag']); }); ?>
        <div class="tsvp-card">
            <dl class="tsvp-meta">
                <div><dt>Antragsteller/in</dt><dd><?php echo esc_html($eintrag['name'] ?: '–'); ?></dd></div>
                <div><dt>Abteilung</dt><dd><?php echo esc_html($eintrag['abteilung']); ?></dd></div>
                <div><dt>Gesamtbetrag</dt><dd><strong><?php echo $eintrag['betrag'] !== null ? esc_html(tsvp_money($eintrag['betrag'])) : esc_html((string) ($d['gesamtbetrag'] ?? '–')); ?></strong></dd></div>
                <div><dt>Eingereicht am</dt><dd><?php echo $eintrag['datum'] ? esc_html(wp_date('d.m.Y, H:i', strtotime($eintrag['datum']))) : '–'; ?></dd></div>
                <div><dt>Kontoinhaber/in</dt><dd><?php echo esc_html($d['kontoinhaber'] ?? '–'); ?></dd></div>
                <div><dt>IBAN</dt><dd><?php echo esc_html($iban($d['iban'] ?? '')); ?></dd></div>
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
