<?php
/**
 * Übersicht der Übungsleiter-Abrechnungen für Vorstand und Abteilungsleitungen:
 * Kennzahlen, Filter, Vergütung pro Abteilung, Tabelle mit Auswahl (PDF, als ausgezahlt markieren).
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Quartal (1–4) und Jahr aus dem Feld „monat“ (YYYY-Qn oder YYYY-MM). */
function tsvp_abr_quartal($monat)
{
    if (preg_match('/^(\d{4})-Q([1-4])$/', (string) $monat, $m)) {
        return [(int) $m[2], $m[1]];
    }
    if (preg_match('/^(\d{4})-(\d{2})(:\d{4}-\d{2})?$/', (string) $monat, $m)) {   // auch Bereich: Quartal des ersten Monats
        return [(int) ceil((int) $m[2] / 3), $m[1]];
    }
    return [0, ''];
}

/** Kennzahl-Kacheln: [[Titel, Wert, Unterzeile, Farbe], …] */
function tsvp_abr_kacheln($kacheln)
{
    echo '<div class="tsvp-abr-kpis">';
    foreach ($kacheln as $k) {
        echo '<div class="tsvp-abr-kpi tsvp-abr-kpi--' . esc_attr($k[3] ?? 'blau') . '"><span>' . esc_html($k[0]) . '</span><strong>' . esc_html($k[1]) . '</strong>' . (($k[2] ?? '') !== '' ? '<small>' . esc_html($k[2]) . '</small>' : '') . '</div>';
    }
    echo '</div>';
}

/** Waagerechte Balken (eine Farbe = ein Maß): [Name => Betrag] */
function tsvp_abr_balken($titel, $werte, $hinweis = '')
{
    $werte = array_filter($werte, function ($v) { return $v > 0; });
    if (!$werte) {
        return;
    }
    arsort($werte);
    $max = max($werte);
    $summe = array_sum($werte);
    ?>
    <div class="tsvp-card tsvp-abr-chart">
        <h3><?php echo esc_html($titel); ?></h3>
        <div class="tsvp-abr-balken" role="table" aria-label="<?php echo esc_attr($titel); ?>">
            <?php foreach ($werte as $name => $v) : ?>
                <div class="tsvp-abr-balken__zeile" role="row" title="<?php echo esc_attr($name . ': ' . tsvp_money($v) . ' (' . round($v / $summe * 100) . ' %)'); ?>">
                    <span class="tsvp-abr-balken__name" role="cell"><?php echo esc_html($name); ?></span>
                    <span class="tsvp-abr-balken__spur" role="cell"><i style="width:<?php echo esc_attr(max(1, round($v / $max * 100, 1))); ?>%"></i></span>
                    <span class="tsvp-abr-balken__wert" role="cell"><?php echo esc_html(tsvp_money($v)); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="tsvp-small tsvp-muted">Summe <?php echo esc_html(tsvp_money($summe) . ($hinweis !== '' ? ' · ' . $hinweis : '')); ?></p>
    </div>
    <?php
}

/**
 * Gestapelte Balken je Zeile: $werte = [Name => [Art => Betrag]], $arten = [Art => [Bezeichnung, CSS-Klasse]].
 * Sortiert nach Summe; Legende oben, Beträge je Teil im Tooltip und als Text darunter (nicht nur über die Farbe).
 */
function tsvp_abr_balken_gestapelt($titel, $werte, $arten, $hinweis = '')
{
    $werte = array_filter($werte, function ($v) { return array_sum($v) > 0; });
    if (!$werte) {
        return;
    }
    uasort($werte, function ($a, $b) { return array_sum($b) <=> array_sum($a); });
    $max = max(array_map('array_sum', $werte));
    ?>
    <div class="tsvp-card tsvp-abr-chart">
        <h3><?php echo esc_html($titel); ?></h3>
        <div class="tsvp-abr-legende">
            <?php foreach ($arten as $k => $a) : ?><span><i class="tsvp-abr-teil--<?php echo esc_attr($a[1]); ?>"></i><?php echo esc_html($a[0]); ?></span><?php endforeach; ?>
        </div>
        <div class="tsvp-abr-balken" role="table" aria-label="<?php echo esc_attr($titel); ?>">
            <?php foreach ($werte as $name => $teile) :
                $summe = array_sum($teile);
                $text = implode(' · ', array_filter(array_map(function ($k) use ($teile, $arten) {
                    return !empty($teile[$k]) ? $arten[$k][0] . ' ' . tsvp_money($teile[$k]) : '';
                }, array_keys($arten)))); ?>
                <div class="tsvp-abr-balken__zeile tsvp-abr-balken__zeile--stapel" role="row" title="<?php echo esc_attr($name . ': ' . $text); ?>">
                    <span class="tsvp-abr-balken__name" role="cell"><?php echo esc_html($name); ?></span>
                    <span class="tsvp-abr-balken__spur tsvp-abr-balken__spur--stapel" role="cell" aria-label="<?php echo esc_attr($text); ?>">
                        <?php foreach ($arten as $k => $a) : if (empty($teile[$k])) { continue; } ?>
                            <i class="tsvp-abr-teil--<?php echo esc_attr($a[1]); ?>" style="width:<?php echo esc_attr(max(0.5, round($teile[$k] / $max * 100, 2))); ?>%" title="<?php echo esc_attr($a[0] . ': ' . tsvp_money($teile[$k]) . ' (' . round($teile[$k] / $summe * 100) . ' %)'); ?>"></i>
                        <?php endforeach; ?>
                    </span>
                    <span class="tsvp-abr-balken__wert" role="cell"><?php echo esc_html(tsvp_money($summe)); ?></span>
                    <small class="tsvp-abr-balken__teile"><?php echo esc_html($text); ?></small>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($hinweis !== '') : ?><p class="tsvp-small tsvp-muted"><?php echo esc_html($hinweis); ?></p><?php endif; ?>
    </div>
    <?php
}

/** Die drei Abrechnungsarten: Portal-Tabelle, Bereich, Art im alten System, Texte. */
function tsvp_abr_typen()
{
    return [
        'abrechnung' => ['tabelle' => 'abrechnungen', 'bereich' => 'abrechnungen', 'alt' => 'abrechnung', 'neu_text' => '+ Neue Abrechnung',
            'titel' => 'Übungsleiter-Abrechnungen', 'was' => 'Zeitraum', 'chart' => 'Vergütung pro Abteilung', 'erledigt' => 'Ausgezahlt', 'erledigen' => 'Als ausgezahlt markieren'],
        'auszahlung' => ['tabelle' => 'antraege', 'bereich' => 'auszahlungen', 'alt' => 'auszahlung', 'neu_text' => '+ Neuer Antrag',
            'titel' => 'Auszahlungsanträge', 'was' => 'Zweck', 'chart' => 'Auszahlungen pro Abteilung', 'erledigt' => 'Ausgezahlt', 'erledigen' => 'Als ausgezahlt markieren'],
        'kurs'       => ['tabelle' => 'kurse', 'bereich' => 'kurse', 'alt' => 'kurs', 'neu_text' => '+ Neue Kursabrechnung',
            'titel' => 'Kursabrechnungen', 'was' => 'Kurs', 'chart' => 'Einnahmen pro Abteilung', 'erledigt' => 'Verbucht', 'erledigen' => 'Als verbucht markieren'],
    ];
}

/** Kennbuchstabe je Art für die Gesamtansicht (Auswahl-Schlüssel). */
function tsvp_abr_kuerzel()
{
    return ['r' => 'abrechnung', 'z' => 'auszahlung', 'k' => 'kurs'];
}

/** Schlüssel einer Auswahl zerlegen: [Art, Rest] – in der Gesamtansicht steht die Art vorne. */
function tsvp_abr_schluessel($k, $typ)
{
    $k = preg_replace('/[^a-z0-9]/', '', strtolower((string) $k));
    if ($typ === 'gesamt') {
        $art = tsvp_abr_kuerzel()[$k[0] ?? ''] ?? '';
        return [$art, substr($k, 1)];
    }
    return [$typ, $k];
}

/** Statusgruppe für Filter und Kennzahlen: freigabe | offen | erledigt | abgelehnt */
function tsvp_abr_gruppe($status)
{
    if (in_array($status, ['eingereicht', 'pruefung_al', 'wartet_auf_al'], true)) {
        return 'freigabe';
    }
    if (in_array($status, ['freigegeben', 'genehmigt', 'offen'], true)) {
        return 'offen';
    }
    if (in_array($status, ['ausgezahlt', 'verbucht', 'ueberwiesen'], true)) {
        return 'erledigt';
    }
    return 'abgelehnt';
}

/** Alle sichtbaren Einträge einer Art – aus dem Portal und aus dem alten System – in einheitlicher Form. */
function tsvp_abr_eintraege($u, $typ)
{
    global $wpdb;
    if ($typ === 'gesamt') {
        $alle = [];
        foreach (tsvp_abr_kuerzel() as $buchstabe => $art) {
            foreach (tsvp_abr_eintraege($u, $art) as $e) {
                $e->key = $buchstabe . $e->key;
                $alle[] = $e;
            }
        }
        usort($alle, function ($a, $b) { return strcmp($b->datum, $a->datum); });
        return $alle;
    }
    $t = tsvp_abr_typen()[$typ];
    $out = [];
    $labels = $typ === 'abrechnung' ? tsvp_status_abrechnung() : ($typ === 'auszahlung' ? tsvp_status_antrag() : tsvp_status_kurs());
    $rows = $wpdb->get_results(
        'SELECT x.*, b.name AS person FROM ' . tsvp_t($t['tabelle']) . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = x.benutzer_id
         WHERE ' . tsvp_scope_sql($u) . ' ORDER BY x.created_at DESC LIMIT 2000'
    );
    foreach ($rows as $r) {
        $q = 0;
        $jahr = substr((string) $r->created_at, 0, 4);
        if ($typ === 'abrechnung') {
            list($q, $jahr) = tsvp_abr_quartal($r->monat);
            $was = tsvp_ist_quartal($r->monat) ? tsvp_quartal_label($r->monat) : tsvp_monat($r->monat);
            $betrag = (float) $r->betrag;
            $name = $r->person;
        } elseif ($typ === 'auszahlung') {
            $was = (string) $r->zweck;
            $betrag = (float) $r->betrag;
            $name = $r->person;
        } else {
            $was = (string) $r->bezeichnung;
            $betrag = (float) $r->gesamt;
            $name = $r->kursleiter ?: $r->person;
        }
        $out[] = (object) [
            'key' => 'n' . $r->id, 'quelle' => 'neu', 'typ' => $typ, 'name' => (string) $name, 'benutzer_id' => (int) $r->benutzer_id,
            'abt' => tsvp_abteilung_name($r->abteilung_id) ?: '–', 'was' => $was, 'q' => $q, 'jahr' => (string) $jahr,
            'datum' => (string) $r->created_at, 'betrag' => $betrag, 'status' => $r->status,
            'badge' => tsvp_badge($r->status, $labels), 'link' => tsvp_link(['bereich' => $t['bereich'], 'id' => $r->id]),
        ];
    }
    if (tsvp_darf_altsystem($u) || ($t['alt'] === 'abrechnung' && function_exists('tsvp_alt_ist_eigene'))) {
        foreach ((array) tsvp_alt_liste($t['alt'], !empty($_GET['neu_laden'])) as $e) {
            if (!tsvp_alt_sichtbar($u, $e)) {
                continue;
            }
            $q = preg_match('/Q([1-4])/', $e['was'], $m) ? (int) $m[1] : 0;
            $out[] = (object) [
                'key' => 'a' . $e['id'], 'quelle' => 'alt', 'typ' => $typ, 'name' => $e['name'], 'benutzer_id' => 0,
                'abt' => (function_exists('tsvp_alt_abteilung_anzeige') ? tsvp_alt_abteilung_anzeige($e['abteilung']) : $e['abteilung']) ?: '–', 'was' => $e['was'], 'q' => $q, 'jahr' => (string) $e['jahr'],
                'datum' => $e['datum'] ? gmdate('Y-m-d H:i:s', strtotime($e['datum'])) : '', 'betrag' => (float) $e['betrag'], 'status' => $e['status'],
                'badge' => tsvp_alt_status_badge($t['alt'], $e['status']),
                'link' => tsvp_link(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => $t['alt'], 'alt' => $e['id']]),
                'im_portal' => $t['alt'] === 'abrechnung' && tsvp_is_vorstand($u) && function_exists('tsvp_alt_person_im_portal') && tsvp_alt_person_im_portal($e['email'] ?? '', $e['name']),
            ];
        }
    }
    usort($out, function ($a, $b) { return strcmp($b->datum, $a->datum); });
    return $out;
}

/** Gemeinsame Übersicht einer Art für Vorstand und Abteilungsleitungen (Portal + altes System). */
function tsvp_abr_liste($u, $typ)
{
    $typen = tsvp_abr_typen();
    $gesamt = $typ === 'gesamt';
    $t = $gesamt ? ['bereich' => 'abrechnungen', 'was' => 'Zeitraum / Zweck', 'chart' => 'Ausgaben pro Abteilung', 'erledigt' => 'Erledigt', 'erledigen' => 'Als ausgezahlt / verbucht markieren'] : $typen[$typ];
    $alle = tsvp_abr_eintraege($u, $typ);
    $typNamen = ['abrechnung' => 'Abrechnung', 'auszahlung' => 'Auszahlung', 'kurs' => 'Kurs'];
    $f = [
        'suche'   => isset($_GET['suche']) ? mb_strtolower(sanitize_text_field(wp_unslash($_GET['suche']))) : '',
        'jahr'    => isset($_GET['jahr']) ? preg_replace('/\D/', '', $_GET['jahr']) : '',
        'abt'     => isset($_GET['abt']) ? sanitize_text_field(wp_unslash($_GET['abt'])) : '',
        'quartal' => isset($_GET['quartal']) ? absint($_GET['quartal']) : 0,
        'status'  => isset($_GET['status']) ? sanitize_key($_GET['status']) : '',
        'quelle'  => isset($_GET['quelle']) ? sanitize_key($_GET['quelle']) : '',
        'typ'     => isset($_GET['typ']) && isset($typen[$_GET['typ']]) ? sanitize_key($_GET['typ']) : '',
    ];
    $rows = array_values(array_filter($alle, function ($r) use ($f, $u) {
        if ($f['jahr'] && $r->jahr !== $f['jahr']) return false;
        if ($f['abt'] && $r->abt !== $f['abt']) return false;
        if ($f['quartal'] && $r->q !== $f['quartal']) return false;
        if ($f['quelle'] && $r->quelle !== $f['quelle']) return false;
        if ($f['typ'] && $r->typ !== $f['typ']) return false;
        if ($f['status'] === 'meine' && $r->benutzer_id !== (int) $u->id) return false;
        if ($f['status'] && $f['status'] !== 'meine' && tsvp_abr_gruppe($r->status) !== $f['status']) return false;
        if ($f['suche'] && strpos(mb_strtolower($r->name . ' ' . $r->abt . ' ' . $r->was), $f['suche']) === false) return false;
        return true;
    }));
    $jahre = array_values(array_unique(array_filter(array_column($alle, 'jahr'))));
    rsort($jahre);
    $abts = array_values(array_unique(array_filter(array_column($alle, 'abt'), function ($a) { return $a !== '–'; })));
    sort($abts);
    $hatAlt = (bool) array_filter($alle, function ($r) { return $r->quelle === 'alt'; });

    $dj = wp_date('Y', time());
    $fg = array_filter($rows, function ($r) { return tsvp_abr_gruppe($r->status) === 'freigabe'; });
    $offen = array_filter($rows, function ($r) { return tsvp_abr_gruppe($r->status) === 'offen'; });
    $offenSumme = array_sum(array_map(function ($r) { return $r->betrag; }, $offen));
    if ($gesamt) {
        $zaehl = function ($art) use ($rows) { return (string) count(array_filter($rows, function ($r) use ($art) { return $r->typ === $art; })); };
        tsvp_abr_kacheln([
            ['Abrechnungen', $zaehl('abrechnung'), 'Übungsleitung', 'blau'],
            ['Auszahlungen', $zaehl('auszahlung'), 'Auslagen & Co.', 'gelb'],
            ['Kurse', $zaehl('kurs'), 'Kursabrechnungen', 'lila'],
            ['Offen', (string) count($offen), $offen ? tsvp_money($offenSumme) . ' noch nicht ausgezahlt' : 'alles erledigt', 'rot'],
        ]);
    } else {
        tsvp_abr_kacheln([
            ['Einträge', (string) count($rows), 'in der Auswahl', 'blau'],
            ['Dieses Jahr', (string) count(array_filter($rows, function ($r) use ($dj) { return $r->jahr === $dj; })), $dj, 'gelb'],
            ['Zur Freigabe', (string) count($fg), 'warten auf Freigabe', 'orange'],
            ['Nicht ' . mb_strtolower($t['erledigt']), (string) count($offen), $offen ? tsvp_money($offenSumme) . ' offen' : 'alles erledigt', 'rot'],
        ]);
    }
    $hidden = function () use ($t) {
        if (!get_option('permalink_structure')) {
            echo '<input type="hidden" name="page_id" value="' . (int) get_option('tsvp_page_id') . '">';
        }
        echo '<input type="hidden" name="bereich" value="' . esc_attr($t['bereich']) . '">';
    };
    ?>
    <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-card tsvp-abr-filter">
        <?php $hidden(); ?>
        <input type="search" name="suche" value="<?php echo esc_attr($f['suche']); ?>" placeholder="Suchen …" aria-label="Suchen">
        <select name="jahr" onchange="this.form.submit()" aria-label="Jahr"><option value="">Alle Jahre</option>
            <?php foreach ($jahre as $j) : ?><option<?php selected($f['jahr'], $j); ?>><?php echo esc_html($j); ?></option><?php endforeach; ?></select>
        <?php if (tsvp_is_vorstand($u) && count($abts) > 1) : ?>
            <select name="abt" onchange="this.form.submit()" aria-label="Abteilung"><option value="">Alle Abteilungen</option>
                <?php foreach ($abts as $a) : ?><option<?php selected($f['abt'], $a); ?>><?php echo esc_html($a); ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <?php if ($gesamt) : ?>
            <input type="hidden" name="tab" value="gesamt">
            <select name="typ" onchange="this.form.submit()" aria-label="Art"><option value="">Alle Arten</option>
                <?php foreach ($typNamen as $k => $n) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($f['typ'], $k); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <?php if ($typ === 'abrechnung') : ?>
            <select name="quartal" onchange="this.form.submit()" aria-label="Quartal"><option value="">Alle Quartale</option>
                <?php for ($q = 1; $q <= 4; $q++) : ?><option value="<?php echo $q; ?>"<?php selected($f['quartal'], $q); ?>>Q<?php echo $q; ?></option><?php endfor; ?></select>
        <?php endif; ?>
        <select name="status" onchange="this.form.submit()" aria-label="Status"><option value="">Alle Status</option>
            <option value="meine"<?php selected($f['status'], 'meine'); ?>>Meine</option>
            <option value="freigabe"<?php selected($f['status'], 'freigabe'); ?>>Zur Freigabe</option>
            <option value="offen"<?php selected($f['status'], 'offen'); ?>><?php echo $gesamt ? 'Offen' : 'Nicht ' . esc_html(mb_strtolower($t['erledigt'])); ?></option>
            <option value="erledigt"<?php selected($f['status'], 'erledigt'); ?>><?php echo esc_html($t['erledigt']); ?></option>
            <option value="abgelehnt"<?php selected($f['status'], 'abgelehnt'); ?>>Abgelehnt</option></select>
        <?php if ($hatAlt) : ?>
            <select name="quelle" onchange="this.form.submit()" aria-label="Herkunft"><option value="">Alle Quellen</option>
                <option value="neu"<?php selected($f['quelle'], 'neu'); ?>>Nur Portal</option>
                <option value="alt"<?php selected($f['quelle'], 'alt'); ?>>Nur altes System</option></select>
        <?php endif; ?>
        <noscript><button class="tsvp-btn tsvp-btn--sm">Filtern</button></noscript>
        <?php if (array_filter($f)) : ?><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link($gesamt ? ['bereich' => 'abrechnungen', 'tab' => 'gesamt'] : ['bereich' => $t['bereich']]); ?>">Zurücksetzen</a><?php endif; ?>
    </form>

    <?php
    $proAbt = [];
    foreach ($rows as $r) {
        if (tsvp_abr_gruppe($r->status) !== 'abgelehnt' && (!$gesamt || $r->typ !== 'kurs')) {
            $proAbt[$r->abt] = ($proAbt[$r->abt] ?? 0) + $r->betrag;
        }
    }
    if (($typ === 'abrechnung' || $gesamt) && function_exists('tsvp_fb_box')) {
        echo '<div class="tsvp-fb-reihe">';
        tsvp_qe_box($u);   // der Übungsleiterfreibetrag hat jetzt einen eigenen Reiter
        echo '</div>';
    }
    tsvp_abr_balken($t['chart'], $proAbt, $gesamt ? 'Abrechnungen und Auszahlungen, ohne Kurseinnahmen und abgelehnte' : 'Portal und altes System zusammen, ohne abgelehnte');

    if (!$rows) {
        tsvp_empty('Keine Einträge', $alle ? 'Keine Einträge für diese Filter.' : 'Hier ist noch nichts.');
        return;
    }
    $summe = array_sum(array_map(function ($r) { return $r->betrag; }, $rows)); ?>
    <div class="tsvp-alt-auswahl" data-alt-auswahl>
        <span class="tsvp-small" data-alt-zahl>Keine ausgewählt</span>
        <span class="tsvp-small tsvp-muted tsvp-abr-anzahl"><?php echo count($rows); ?> Einträge · <?php echo esc_html(tsvp_money($summe)); ?></span>
        <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" target="_blank" class="tsvp-form tsvp-form--inline" data-alt-sammel>
            <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
            <input type="hidden" name="bereich" value="abrechnungen"><input type="hidden" name="druck" value="1"><input type="hidden" name="typ" value="<?php echo esc_attr($typ); ?>">
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit" disabled>Auswahl als PDF</button>
        </form>
        <?php if (tsvp_is_vorstand($u) && !tsvp_in_ansicht($u)) : ?>
            <form method="post" class="tsvp-form tsvp-form--inline" data-alt-sammel>
                <?php tsvp_form_fields('abrechnung_sammel'); ?><input type="hidden" name="typ" value="<?php echo esc_attr($typ); ?>">
                <button class="tsvp-btn tsvp-btn--sm" type="submit" disabled data-confirm="<?php echo esc_attr('Die ausgewählten freigegebenen Einträge ' . mb_strtolower(str_replace('Als ', 'als ', $t['erledigen'])) . '? Die Antragsteller bekommen dazu eine E-Mail.'); ?>"><?php echo esc_html($t['erledigen']); ?></button>
            </form>
        <?php endif; ?>
    </div>
    <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-abr-tab">
        <thead><tr><th class="tsvp-alt-cb"><input type="checkbox" data-alt-alle aria-label="Alle auswählen"></th><?php if ($gesamt) : ?><th>Art</th><?php endif; ?><th>Name</th><th>Abteilung</th><th><?php echo esc_html($t['was']); ?></th><th class="tsvp-hide-sm">Eingang</th><th class="num">Betrag</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r) : ?>
            <tr class="is-klickbar<?php echo $r->quelle === 'alt' ? ' is-alt' : ''; ?>" data-href="<?php echo $r->link; ?>">
                <td class="tsvp-alt-cb"><input type="checkbox" value="<?php echo esc_attr($r->key); ?>" data-alt-id aria-label="<?php echo esc_attr(($r->name ?: 'Eintrag') . ' auswählen'); ?>"></td>
                <?php if ($gesamt) : ?><td><span class="tsvp-abr-typ tsvp-abr-typ--<?php echo esc_attr($r->typ); ?>"><?php echo esc_html($typNamen[$r->typ]); ?></span></td><?php endif; ?>
                <td><a href="<?php echo $r->link; ?>"><strong><?php echo esc_html($r->name ?: '–'); ?></strong></a><?php if ($r->quelle === 'alt') : ?> <span class="tsvp-abr-alt" title="Aus dem alten Online-Formular">altes System</span><?php if (!empty($r->im_portal)) : ?> <span class="tsvp-alt-importal" title="Bereits im Portal angelegt">✓ im Portal</span><?php endif; ?><?php endif; ?></td>
                <td><span class="tsvp-abr-pill"><?php echo esc_html($r->abt); ?></span></td>
                <td><?php echo $r->typ === 'abrechnung' && $r->q ? '<span class="tsvp-abr-pill tsvp-abr-pill--q">' . esc_html('Q' . $r->q . ' / ' . $r->jahr) . '</span>' : esc_html($r->was ?: '–'); ?></td>
                <td class="tsvp-hide-sm"><?php echo $r->datum ? esc_html(wp_date('d.m.Y', strtotime($r->datum . ' UTC'))) : '–'; ?></td>
                <td class="num"><?php echo esc_html(tsvp_money($r->betrag)); ?></td>
                <td><?php echo $r->badge; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

/** Mehrere Einträge (Portal und altes System) hintereinander zum Drucken / als PDF. */
function tsvp_abr_druck($u)
{
    $typ = sanitize_key($_GET['typ'] ?? 'abrechnung');
    $typ = $typ === 'gesamt' || isset(tsvp_abr_typen()[$typ]) ? $typ : 'abrechnung';
    $keys = array_slice(array_unique(array_map(function ($k) { return preg_replace('/[^a-z0-9]/', '', strtolower((string) $k)); }, (array) ($_GET['ids'] ?? []))), 0, 200);
    ?>
    <div class="tsvp-alt-druckleiste tsvp-noprint"><span><?php echo count($keys); ?> Einträge</span>
        <button type="button" class="tsvp-btn tsvp-btn--sm" data-print>PDF / Drucken</button></div>
    <?php foreach ($keys as $k) :
        list($art, $k) = tsvp_abr_schluessel($k, $typ);
        if (!isset(tsvp_abr_typen()[$art]) || $k === '') {
            continue;
        }
        echo '<div class="tsvp-alt-seite tsvp-abr-seite">';
        if ($k[0] === 'a' && strlen($k) === 9) {
            tsvp_view_altsystem_detail($u, tsvp_abr_typen()[$art]['alt'], substr($k, 1), true);
        } elseif ($k[0] === 'n') {
            $id = absint(substr($k, 1));
            if ($art === 'abrechnung') {
                tsvp_view_abrechnung_detail($u, $id);
            } elseif ($art === 'auszahlung') {
                tsvp_view_antrag_detail($u, $id);
            } else {
                tsvp_view_kurs_detail($u, $id);
            }
        }
        echo '</div>';
    endforeach; ?>
    <span data-autodruck hidden></span>
    <?php
}

/** Vorstand: ausgewählte freigegebene Einträge als ausgezahlt/verbucht/überwiesen markieren. */
function tsvp_action_abrechnung_sammel($u)
{
    global $wpdb;
    $typ = sanitize_key(tsvp_post('typ'));
    $typen = tsvp_abr_typen();
    $typ = $typ === 'gesamt' || isset($typen[$typ]) ? $typ : 'abrechnung';
    $zurueck = $typ === 'gesamt' ? ['bereich' => 'abrechnungen', 'tab' => 'gesamt'] : ['bereich' => $typen[$typ]['bereich']];
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $n = 0;
    $liste = $typ;
    foreach (array_slice(array_unique((array) ($_POST['ids'] ?? [])), 0, 300) as $k) {
        list($typ, $k) = tsvp_abr_schluessel($k, $liste);
        if ($k === '' || !isset($typen[$typ])) {
            continue;
        }
        $t = $typen[$typ];
        if ($k[0] === 'a') {
            $n += tsvp_alt_status_setzen($u, $t['alt'], substr($k, 1), 'ueberwiesen') ? 1 : 0;
            continue;
        }
        $id = absint(substr($k, 1));
        $link = tsvp_page_url(['bereich' => $t['bereich'], 'id' => $id]);
        if ($typ === 'abrechnung') {
            $row = tsvp_get_abrechnung($id);
            if (!tsvp_kann_abrechnung_status($u, $row, 'ausgezahlt')) continue;
            $wpdb->update(tsvp_t('abrechnungen'), ['status' => 'ausgezahlt', 'bearbeitet_von' => $u->id, 'bearbeitet_am' => tsvp_now()], ['id' => $id]);
            tsvp_mail_status('abrechnung', $row, 'ausgezahlt', $u, '', $link, ['Zeitraum' => tsvp_monat($row->monat), 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Betrag' => tsvp_money($row->betrag)]);
        } elseif ($typ === 'auszahlung') {
            $row = tsvp_get_antrag($id);
            if (!$row || $row->status !== 'genehmigt' || !tsvp_kann_antrag_status($u, $row, 'ausgezahlt')) continue;
            $wpdb->update(tsvp_t('antraege'), ['status' => 'ausgezahlt', 'bearbeitet_von' => $u->id, 'bearbeitet_am' => tsvp_now()], ['id' => $id]);
            tsvp_mail_status('antrag', $row, 'ausgezahlt', $u, '', $link, ['Zweck' => $row->zweck, 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Betrag' => tsvp_money($row->betrag)]);
        } else {
            $row = tsvp_get_kurs($id);
            if (!tsvp_kann_kurs_status($u, $row, 'verbucht')) continue;
            $wpdb->update(tsvp_t('kurse'), ['status' => 'verbucht', 'bearbeitet_von' => $u->id, 'bearbeitet_am' => tsvp_now()], ['id' => $id]);
            tsvp_mail_status('kurs', $row, 'verbucht', $u, '', $link, ['Kurs' => $row->bezeichnung, 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Einnahmen' => tsvp_money($row->gesamt)]);
        }
        $n++;
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => $n ? 'abr_sammel' : 'abr_sammel_keine']);
}

/** Briefkopf und Fußzeile nur für Druck/PDF: Vereinsfarben, Wappen, Geschäftspapier-Fußzeile. */
function tsvp_druck_kopf($dokument, $name, $nebenan = [])
{
    $fuss = function_exists('tsvp_besch_fusszeile') ? (array) tsvp_besch_fusszeile() : [];
    ?>
    <div class="tsvp-druckkopf" aria-hidden="true">
        <img src="<?php echo esc_url(TSVP_URL . 'assets/bescheinigung/logo.png'); ?>" alt="">
        <div class="tsvp-druckkopf__titel"><span>TSV Much 1913 e.V.</span><strong><?php echo esc_html($dokument); ?></strong><em><?php echo esc_html($name); ?></em></div>
        <dl class="tsvp-druckkopf__neben">
            <?php foreach ($nebenan as $k => $v) : if ($v === '' || $v === null) continue; ?><div><dt><?php echo esc_html($k); ?></dt><dd><?php echo esc_html($v); ?></dd></div><?php endforeach; ?>
            <div><dt>Ausdruck</dt><dd><?php echo esc_html(wp_date('d.m.Y', time())); ?></dd></div>
        </dl>
    </div>
    <?php
    // Fußzeile des Geschäftspapiers im unteren Seitenrand jeder gedruckten Seite
    $text = implode('\\A ', array_map(function ($z) { return str_replace(['\\', '"', '<', '>'], ['', "'", '', ''], $z); }, $fuss ?: ['TSV Much 1913 e.V.']));
    echo '<style>@media print{@page{@bottom-center{content:"' . $text . '";white-space:pre-wrap;font-family:Helvetica,Arial,sans-serif;font-size:7.5pt;line-height:1.35;color:#333;text-align:center;vertical-align:top;padding:2.5mm 14mm 0;border-top:.6mm solid #009fe3;margin:0 14mm}}}</style>';
}

/** Startseite „Abrechnungen“ (Vorstand/Abteilungsleitung): Grafik und was hinter den Unterpunkten steckt. */
function tsvp_abr_start($u)
{
    $alle = tsvp_abr_eintraege($u, 'gesamt');
    $dieses = wp_date('Y', time());
    $jahre = array_values(array_unique(array_filter(array_column($alle, 'jahr'))));
    rsort($jahre);
    $jahr = isset($_GET['ujahr']) && in_array((string) $_GET['ujahr'], $jahre, true) ? (string) $_GET['ujahr'] : (in_array($dieses, $jahre, true) || !$jahre ? $dieses : $jahre[0]);
    $rows = array_filter($alle, function ($r) use ($jahr) { return $r->jahr === $jahr && tsvp_abr_gruppe($r->status) !== 'abgelehnt'; });
    $proAbt = [];
    $proArt = ['Übungsleitung' => 0, 'Auszahlungen' => 0];
    $abtArt = [];
    foreach ($rows as $r) {
        if ($r->typ === 'kurs') {
            continue;
        }
        $proAbt[$r->abt] = ($proAbt[$r->abt] ?? 0) + $r->betrag;
        $abtArt[$r->abt][$r->typ] = ($abtArt[$r->abt][$r->typ] ?? 0) + $r->betrag;
        $proArt[$r->typ === 'abrechnung' ? 'Übungsleitung' : 'Auszahlungen'] += $r->betrag;
    }
    $offen = array_filter($alle, function ($r) { return tsvp_abr_gruppe($r->status) === 'offen'; });
    $freigabe = array_filter($alle, function ($r) { return tsvp_abr_gruppe($r->status) === 'freigabe'; });
    ?>
    <div class="tsvp-abr-start__jahr">
        <?php foreach (array_slice($jahre ?: [$dieses], 0, 4) as $j) : ?>
            <a class="tsvp-btn tsvp-btn--sm <?php echo $j === $jahr ? 'tsvp-btn--primary' : 'tsvp-btn--ghost'; ?>" href="<?php echo tsvp_link(['bereich' => 'abrechnungen', 'ujahr' => $j]); ?>"><?php echo esc_html($j); ?></a>
        <?php endforeach; ?>
    </div>
    <?php
    tsvp_abr_balken('Ausgaben pro Abteilung ' . $jahr, $proAbt, 'Abrechnungen und Auszahlungen, ohne Kurseinnahmen und abgelehnte');
    tsvp_abr_balken('Ausgaben nach Art ' . $jahr, $proArt, 'ohne abgelehnte');
    tsvp_abr_balken_gestapelt('Art der Ausgaben pro Abteilung ' . $jahr, $abtArt, [
        'abrechnung' => ['Übungsleitung', 'ul'],
        'auszahlung' => ['Auszahlungen', 'aus'],
    ], 'Abrechnungen und Auszahlungen je Abteilung, ohne Kurseinnahmen und abgelehnte');
    if (!array_filter($proAbt)) : ?>
        <div class="tsvp-card"><p class="tsvp-muted" style="margin:0">Für <?php echo esc_html($jahr); ?> gibt es noch keine Ausgaben.</p></div>
    <?php endif;

    $teile = tsvp_abrechnung_teile($u);
    $texte = [
        'gesamt'       => ['Alle Belege in einer Liste: Übungsleiter-Abrechnungen, Auszahlungsanträge und Kursabrechnungen, aus dem Portal und dem alten System. Mit Suche, Filtern nach Jahr, Abteilung, Art und Status und Sammel-Druck.', count($freigabe) ? count($freigabe) . ' warten auf Freigabe' : ''],
        'abrechnungen' => ['Die Stundenabrechnungen der Übungsleitungen je Quartal: prüfen, freigeben oder ablehnen, als ausgezahlt markieren und bei Bedarf korrigieren. Dazu „Wer fehlt noch?“ für das laufende Quartal.', ''],
        'auszahlungen' => ['Anträge auf Erstattung von Auslagen mit Belegen: erst befürwortet die Abteilungsleitung, dann genehmigt der Vorstand und die Überweisung wird vermerkt.', ''],
        'kurse'        => ['Abrechnungen von Kursen mit Einnahmen und Teilnehmenden, zum Verbuchen durch den Vorstand.', ''],
        'freibetrag'   => ['Wie viel vom Übungsleiterfreibetrag jede Person in diesem oder im letzten Jahr schon ausgeschöpft hat, mit Hinweis ab 80 %.', ''],
    ];
    ?>
    <h3 class="tsvp-sec">Was du in den Unterpunkten findest</h3>
    <div class="tsvp-abr-start__karten">
        <?php foreach ($teile as $k => $l) : if (!isset($texte[$k])) { continue; } ?>
            <a class="tsvp-card tsvp-abr-start__karte" href="<?php echo tsvp_link($l[2]); ?>">
                <strong><?php echo esc_html($l[0]); ?></strong>
                <span><?php echo esc_html($texte[$k][0]); ?></span>
                <?php if ($texte[$k][1] !== '') : ?><em class="tsvp-abr-start__tag"><?php echo esc_html($texte[$k][1]); ?></em><?php endif; ?>
                <span class="tsvp-abr-start__mehr">Öffnen →</span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if ($offen) : ?>
        <p class="tsvp-small tsvp-muted"><?php echo (int) count($offen); ?> Belege sind freigegeben, aber noch nicht ausgezahlt (<?php echo esc_html(tsvp_money(array_sum(array_map(function ($r) { return $r->betrag; }, $offen)))); ?>) – zu finden unter „Gesamt“ mit dem Status-Filter.</p>
    <?php endif;
}
