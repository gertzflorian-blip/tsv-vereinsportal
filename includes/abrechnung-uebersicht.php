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
    if (preg_match('/^(\d{4})-(\d{2})$/', (string) $monat, $m)) {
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

/** Übersicht für Vorstand und Abteilungsleitungen. */
function tsvp_abr_uebersicht($u)
{
    global $wpdb;
    $labels = tsvp_status_abrechnung();
    $alle = $wpdb->get_results(
        'SELECT x.id, x.benutzer_id, x.abteilung_id, x.monat, x.stunden, x.betrag, x.status, x.created_at, b.name AS person FROM ' . tsvp_t('abrechnungen') . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . ' b ON b.id = x.benutzer_id
         WHERE ' . tsvp_scope_sql($u) . ' ORDER BY x.created_at DESC LIMIT 2000'
    );
    foreach ($alle as $r) {
        list($r->q, $r->jahr) = tsvp_abr_quartal($r->monat);
        $r->abt = tsvp_abteilung_name($r->abteilung_id) ?: '–';
    }
    $f = [
        'suche'   => isset($_GET['suche']) ? mb_strtolower(sanitize_text_field(wp_unslash($_GET['suche']))) : '',
        'jahr'    => isset($_GET['jahr']) ? preg_replace('/\D/', '', $_GET['jahr']) : '',
        'abt'     => isset($_GET['abt']) ? absint($_GET['abt']) : 0,
        'quartal' => isset($_GET['quartal']) ? absint($_GET['quartal']) : 0,
        'status'  => isset($_GET['status']) ? sanitize_key($_GET['status']) : (isset($_GET['filter']) ? sanitize_key($_GET['filter']) : ''),
    ];
    $rows = array_values(array_filter($alle, function ($r) use ($f, $u) {
        if ($f['jahr'] && $r->jahr !== $f['jahr']) return false;
        if ($f['abt'] && (int) $r->abteilung_id !== $f['abt']) return false;
        if ($f['quartal'] && $r->q !== $f['quartal']) return false;
        if ($f['status'] === 'meine' && (int) $r->benutzer_id !== (int) $u->id) return false;
        if ($f['status'] && $f['status'] !== 'meine' && $r->status !== $f['status']) return false;
        if ($f['suche'] && strpos(mb_strtolower($r->person . ' ' . $r->abt), $f['suche']) === false) return false;
        return true;
    }));
    $jahre = array_values(array_unique(array_filter(array_column($alle, 'jahr'))));
    rsort($jahre);
    $abts = [];
    foreach ($alle as $r) {
        $abts[(int) $r->abteilung_id] = $r->abt;
    }
    asort($abts);

    // Kennzahlen (für die gefilterte Auswahl)
    $diesesJahr = wp_date('Y', time());
    $letzte = $rows[0] ?? null;
    $zurFreigabe = array_filter($rows, function ($r) { return $r->status === 'eingereicht'; });
    $offen = array_filter($rows, function ($r) { return $r->status === 'freigegeben'; });
    $offenSumme = array_sum(array_map(function ($r) { return (float) $r->betrag; }, $offen));
    $proAbt = [];
    foreach ($rows as $r) {
        if ($r->status !== 'abgelehnt') {
            $proAbt[$r->abt] = ($proAbt[$r->abt] ?? 0) + (float) $r->betrag;
        }
    }
    $vorstand = tsvp_is_vorstand($u) && !tsvp_in_ansicht($u);
    $hidden = function () {
        if (!get_option('permalink_structure')) {
            echo '<input type="hidden" name="page_id" value="' . (int) get_option('tsvp_page_id') . '">';
        }
        echo '<input type="hidden" name="bereich" value="abrechnungen">';
    };

    tsvp_abr_kacheln([
        ['Abrechnungen', (string) count($rows), 'in der Auswahl', 'blau'],
        ['Dieses Jahr', (string) count(array_filter($rows, function ($r) use ($diesesJahr) { return $r->jahr === $diesesJahr; })), $diesesJahr, 'gelb'],
        ['Abteilungen', (string) count(array_unique(array_column($rows, 'abteilung_id'))), 'mit Abrechnungen', 'gruen'],
        ['Letzter Eintrag', $letzte ? wp_date('d.m.', strtotime($letzte->created_at)) : '–', $letzte ? $letzte->abt : '', 'lila'],
        ['Zur Freigabe', (string) count($zurFreigabe), 'warten auf die Abteilungsleitung', 'orange'],
        ['Noch nicht ausgezahlt', (string) count($offen), $offen ? tsvp_money($offenSumme) . ' freigegeben' : 'alles ausgezahlt', 'rot'],
    ]);
    ?>
    <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-card tsvp-abr-filter">
        <?php $hidden(); ?>
        <input type="search" name="suche" value="<?php echo esc_attr($f['suche']); ?>" placeholder="Suchen (Name, Abteilung …)" aria-label="Suchen">
        <select name="jahr" onchange="this.form.submit()" aria-label="Jahr"><option value="">Alle Jahre</option>
            <?php foreach ($jahre as $j) : ?><option<?php selected($f['jahr'], $j); ?>><?php echo esc_html($j); ?></option><?php endforeach; ?></select>
        <?php if (tsvp_is_vorstand($u) && count($abts) > 1) : ?>
            <select name="abt" onchange="this.form.submit()" aria-label="Abteilung"><option value="">Alle Abteilungen</option>
                <?php foreach ($abts as $id => $n) : ?><option value="<?php echo (int) $id; ?>"<?php selected($f['abt'], $id); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <select name="quartal" onchange="this.form.submit()" aria-label="Quartal"><option value="">Alle Quartale</option>
            <?php for ($q = 1; $q <= 4; $q++) : ?><option value="<?php echo $q; ?>"<?php selected($f['quartal'], $q); ?>>Q<?php echo $q; ?></option><?php endfor; ?></select>
        <select name="status" onchange="this.form.submit()" aria-label="Status"><option value="">Alle Status</option>
            <option value="meine"<?php selected($f['status'], 'meine'); ?>>Meine</option>
            <?php foreach ($labels as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($f['status'], $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select>
        <noscript><button class="tsvp-btn tsvp-btn--sm">Filtern</button></noscript>
        <?php if (array_filter($f)) : ?><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'abrechnungen']); ?>">Zurücksetzen</a><?php endif; ?>
    </form>

    <?php tsvp_abr_balken('Vergütung pro Abteilung', $proAbt, 'ohne abgelehnte Abrechnungen');

    if (!$rows) {
        tsvp_empty('Keine Abrechnungen', $alle ? 'Keine Abrechnungen für diese Filter.' : 'Hier ist noch nichts – leg mit „Neue Abrechnung“ los.');
        return;
    }
    $summe = array_sum(array_map(function ($r) { return (float) $r->betrag; }, $rows)); ?>
    <div class="tsvp-alt-auswahl" data-alt-auswahl>
        <span class="tsvp-small" data-alt-zahl>Keine ausgewählt</span>
        <span class="tsvp-small tsvp-muted tsvp-abr-anzahl"><?php echo count($rows); ?> Einträge · <?php echo esc_html(tsvp_money($summe)); ?></span>
        <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" target="_blank" class="tsvp-form tsvp-form--inline" data-alt-sammel>
            <?php $hidden(); ?><input type="hidden" name="druck" value="1">
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" type="submit" disabled>Auswahl als PDF</button>
        </form>
        <?php if ($vorstand) : ?>
            <form method="post" class="tsvp-form tsvp-form--inline" data-alt-sammel>
                <?php tsvp_form_fields('abrechnung_sammel'); ?>
                <button class="tsvp-btn tsvp-btn--sm" type="submit" disabled data-confirm="Die ausgewählten freigegebenen Abrechnungen als ausgezahlt markieren? Die Übungsleitungen bekommen dazu eine E-Mail.">Als ausgezahlt markieren</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-abr-tab">
        <thead><tr><th class="tsvp-alt-cb"><input type="checkbox" data-alt-alle aria-label="Alle auswählen"></th><th>Name</th><th>Abteilung</th><th>Quartal</th><th class="tsvp-hide-sm">Eingereicht</th><th class="num">Betrag</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r) : $l = tsvp_link(['bereich' => 'abrechnungen', 'id' => $r->id]); ?>
            <tr class="is-klickbar" data-href="<?php echo $l; ?>">
                <td class="tsvp-alt-cb"><input type="checkbox" value="<?php echo (int) $r->id; ?>" data-alt-id aria-label="<?php echo esc_attr($r->person . ' auswählen'); ?>"></td>
                <td><a href="<?php echo $l; ?>"><strong><?php echo esc_html($r->person ?: '–'); ?></strong></a></td>
                <td><span class="tsvp-abr-pill"><?php echo esc_html($r->abt); ?></span></td>
                <td><span class="tsvp-abr-pill tsvp-abr-pill--q"><?php echo esc_html(($r->q ? 'Q' . (int) $r->q . ' / ' : '') . $r->jahr); ?></span></td>
                <td class="tsvp-hide-sm"><?php echo esc_html(wp_date('d.m.Y', strtotime($r->created_at))); ?></td>
                <td class="num"><?php echo esc_html(tsvp_money($r->betrag)); ?></td>
                <td><?php echo tsvp_badge($r->status, $labels); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php
}

/** Mehrere Abrechnungen hintereinander zum Drucken / als PDF. */
function tsvp_abr_druck($u)
{
    $ids = array_slice(array_unique(array_filter(array_map('absint', (array) ($_GET['ids'] ?? [])))), 0, 200);
    ?>
    <div class="tsvp-alt-druckleiste tsvp-noprint"><span><?php echo count($ids); ?> Abrechnungen</span>
        <button type="button" class="tsvp-btn tsvp-btn--sm" data-print>PDF / Drucken</button></div>
    <?php foreach ($ids as $id) :
        $row = tsvp_get_abrechnung($id);
        if (!tsvp_kann_sehen($u, $row)) {
            continue;
        } ?>
        <div class="tsvp-alt-seite tsvp-abr-seite"><?php tsvp_view_abrechnung_detail($u, $id); ?></div>
    <?php endforeach; ?>
    <span data-autodruck hidden></span>
    <?php
}

/** Vorstand: ausgewählte freigegebene Abrechnungen als ausgezahlt markieren. */
function tsvp_action_abrechnung_sammel($u)
{
    global $wpdb;
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        tsvp_redirect(['bereich' => 'abrechnungen', 'tsvp_msg' => 'keine_rechte']);
    }
    $n = 0;
    foreach (array_slice(array_unique(array_map('absint', (array) ($_POST['ids'] ?? []))), 0, 300) as $id) {
        $row = tsvp_get_abrechnung($id);
        if (!tsvp_kann_abrechnung_status($u, $row, 'ausgezahlt')) {
            continue;
        }
        $wpdb->update(tsvp_t('abrechnungen'), ['status' => 'ausgezahlt', 'bearbeitet_von' => $u->id, 'bearbeitet_am' => tsvp_now()], ['id' => $id]);
        $link = tsvp_page_url(['bereich' => 'abrechnungen', 'id' => $id]);
        tsvp_mail_status('abrechnung', $row, 'ausgezahlt', $u, '', $link, ['Zeitraum' => tsvp_monat($row->monat), 'Abteilung' => tsvp_abteilung_name($row->abteilung_id), 'Betrag' => tsvp_money($row->betrag)]);
        $n++;
    }
    tsvp_redirect(['bereich' => 'abrechnungen', 'tsvp_msg' => $n ? 'abr_sammel' : 'abr_sammel_keine', 'n' => $n]);
}
