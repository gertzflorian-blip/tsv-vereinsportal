<?php
/**
 * Übungsleiterfreibetrag (§ 3 Nr. 26 EStG) im Blick behalten und Erinnerung zur Quartalsabrechnung.
 *
 * Gezählt wird die Vergütung für die Stunden (ohne Fahrtkosten) aus dem Portal und aus dem alten System,
 * nach dem Jahr des abgerechneten Quartals. Abgelehnte Abrechnungen zählen nicht.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Freibetrag je Kalenderjahr (bis 2025: 3.000 €, seit 2026: 3.300 €). */
function tsvp_fb_grenze($jahr)
{
    return (float) apply_filters('tsvp_ul_freibetrag', (int) $jahr >= 2026 ? 3300 : 3000, (int) $jahr);
}

function tsvp_fb_norm($name)
{
    $n = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $name)));
    return strtr($n, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
}

/**
 * Summen je Person für ein Jahr.
 * Liefert [schlüssel => ['name', 'benutzer_id', 'abteilungen' => [Name => true], 'ausgezahlt', 'offen', 'summe']].
 */
function tsvp_fb_daten($jahr)
{
    global $wpdb;
    $jahr = (string) (int) $jahr;
    $personen = [];
    $namen = [];
    foreach ($wpdb->get_results('SELECT id, name FROM ' . tsvp_t('benutzer')) as $b) {
        $namen[tsvp_fb_norm($b->name)] = (int) $b->id;
    }
    $add = function ($key, $name, $bid, $abt, $betrag, $erledigt) use (&$personen) {
        if (!isset($personen[$key])) {
            $personen[$key] = ['name' => $name, 'benutzer_id' => $bid, 'abteilungen' => [], 'ausgezahlt' => 0.0, 'offen' => 0.0, 'summe' => 0.0];
        }
        if ($abt !== '' && $abt !== '–') {
            $personen[$key]['abteilungen'][$abt] = true;
        }
        $personen[$key][$erledigt ? 'ausgezahlt' : 'offen'] += $betrag;
        $personen[$key]['summe'] += $betrag;
    };
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT x.benutzer_id, x.abteilung_id, x.betrag, x.fahrt_betrag, x.status, b.name FROM ' . tsvp_t('abrechnungen') . ' x
         LEFT JOIN ' . tsvp_t('benutzer') . " b ON b.id = x.benutzer_id
         WHERE x.status <> 'abgelehnt' AND x.monat LIKE %s",
        $jahr . '-%'
    ));
    foreach ($rows as $r) {
        $add('b' . (int) $r->benutzer_id, (string) $r->name, (int) $r->benutzer_id, (string) tsvp_abteilung_name($r->abteilung_id),
            max(0, (float) $r->betrag - (float) $r->fahrt_betrag), $r->status === 'ausgezahlt');
    }
    if (function_exists('tsvp_alt_liste')) {
        foreach ((array) tsvp_alt_liste('abrechnung') as $e) {
            if ((string) $e['jahr'] !== $jahr) {
                continue;
            }
            $n = tsvp_fb_norm($e['name']);
            $bid = $namen[$n] ?? 0;
            $add($bid ? 'b' . $bid : 'n' . $n, $e['name'], $bid, (string) (function_exists('tsvp_alt_abteilung_anzeige') ? tsvp_alt_abteilung_anzeige($e['abteilung']) : $e['abteilung']), (float) ($e['verguetung'] ?? $e['betrag']), $e['status'] === 'ueberwiesen');
        }
    }
    uasort($personen, function ($a, $b) { return $b['summe'] <=> $a['summe']; });
    return $personen;
}

/** Summe einer Person im Jahr (Portal + altes System). */
function tsvp_fb_summe($benutzer_id, $jahr)
{
    $d = tsvp_fb_daten($jahr);
    return $d['b' . (int) $benutzer_id]['summe'] ?? 0.0;
}

/** Ampel: ok | knapp (ab 80 %) | ueber (über dem Freibetrag) */
function tsvp_fb_stufe($summe, $grenze)
{
    return $summe > $grenze ? 'ueber' : ($summe >= 0.8 * $grenze ? 'knapp' : 'ok');
}

function tsvp_fb_balken($summe, $grenze)
{
    $st = tsvp_fb_stufe($summe, $grenze);
    $proz = $grenze > 0 ? min(100, round($summe / $grenze * 100, 1)) : 0;
    return '<span class="tsvp-fb-balken tsvp-fb-balken--' . $st . '" title="' . esc_attr(round($summe / max(1, $grenze) * 100) . ' % des Freibetrags') . '"><i style="width:' . esc_attr($proz) . '%"></i></span>';
}

function tsvp_fb_hinweis($st)
{
    return $st === 'ueber' ? '<span class="tsvp-fb-tag tsvp-fb-tag--ueber">⚠ über dem Freibetrag</span>'
        : ($st === 'knapp' ? '<span class="tsvp-fb-tag tsvp-fb-tag--knapp">ab 80 %</span>' : '');
}

/** Kleines Abteilungs-Dropdown (nur Vorstand) für die Kästen; behält die übrigen Parameter. */
function tsvp_fb_abt_filter($param, $wert, $behalten)
{
    $abts = tsvp_abteilungen(); ?>
    <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-fb__abt">
        <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
        <?php foreach ($behalten as $k => $v) : if ($v === '' || $v === null) continue; ?><input type="hidden" name="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr($v); ?>"><?php endforeach; ?>
        <select name="<?php echo esc_attr($param); ?>" onchange="this.form.submit()" aria-label="Abteilung">
            <option value="">Alle Abteilungen</option>
            <?php foreach ($abts as $id => $n) : ?><option value="<?php echo (int) $id; ?>"<?php selected((int) $wert, (int) $id); ?>><?php echo esc_html($n); ?></option><?php endforeach; ?>
        </select>
        <noscript><button class="tsvp-btn tsvp-btn--sm">Anzeigen</button></noscript>
    </form>
    <?php
}

/** Übersicht für Vorstand (alle) und Abteilungsleitung (eigene Abteilung). */
function tsvp_fb_box($u, $seite = false)
{
    if (!tsvp_darf_verwalten($u)) {
        return;
    }
    $dieses = (int) wp_date('Y', time());
    $jahr = isset($_GET['fb_jahr']) ? (int) $_GET['fb_jahr'] : $dieses;
    $jahr = in_array($jahr, [$dieses, $dieses - 1], true) ? $jahr : $dieses;
    $grenze = tsvp_fb_grenze($jahr);
    $alle = tsvp_fb_daten($jahr);
    $fbAbt = tsvp_is_vorstand($u) ? absint($_GET['fb_abt'] ?? 0) : (int) $u->abteilung_id;
    if ($fbAbt) {
        $meine = tsvp_abteilung_name($fbAbt);
        $alle = array_filter($alle, function ($p) use ($meine) { return isset($p['abteilungen'][$meine]); });
    }
    $kritisch = array_filter($alle, function ($p) use ($grenze) { return tsvp_fb_stufe($p['summe'], $grenze) !== 'ok'; });
    ?>
    <<?php echo $seite ? 'section' : 'details'; ?> class="tsvp-card tsvp-fb<?php echo $seite ? ' tsvp-fb--seite' : ''; ?>"<?php echo !$seite && (isset($_GET['fb_jahr']) || isset($_GET['fb_abt'])) ? ' open' : ''; ?>>
        <<?php echo $seite ? 'div class="tsvp-fb__summary"' : 'summary'; ?>>
            <span class="tsvp-fb__titel">Übungsleiterfreibetrag <?php echo (int) $jahr; ?></span>
            <span class="tsvp-small tsvp-muted"><?php echo esc_html(tsvp_money($grenze)); ?> je Person und Jahr · ohne Fahrtkosten</span>
            <?php if ($kritisch) : ?><span class="tsvp-fb-tag tsvp-fb-tag--<?php echo array_filter($kritisch, function ($p) use ($grenze) { return $p['summe'] > $grenze; }) ? 'ueber' : 'knapp'; ?>"><?php echo count($kritisch); ?> ab 80 %</span><?php endif; ?>
        </<?php echo $seite ? 'div' : 'summary'; ?>>
        <div class="tsvp-fb__kopf">
            <p class="tsvp-small tsvp-muted">Summe der abgerechneten Stunden aus Portal und altem System, nach dem Jahr des Quartals. Mehrere Tätigkeiten nach § 3 Nr. 26 EStG – auch bei anderen Vereinen – zählen zusammen; die sieht das Portal nicht.</p>
            <div class="tsvp-fb__jahre">
                <?php if (tsvp_is_vorstand($u)) {
                    tsvp_fb_abt_filter('fb_abt', $fbAbt, ['bereich' => 'abrechnungen', 'tab' => sanitize_key($_GET['tab'] ?? ''), 'fb_jahr' => $jahr]);
                } ?>
                <?php foreach ([$dieses, $dieses - 1] as $j) : ?>
                    <a class="tsvp-btn tsvp-btn--sm <?php echo $j === $jahr ? 'tsvp-btn--primary' : 'tsvp-btn--ghost'; ?>" href="<?php echo tsvp_link(array_filter(['bereich' => 'abrechnungen', 'tab' => sanitize_key($_GET['tab'] ?? ''), 'fb_jahr' => $j, 'fb_abt' => $fbAbt ?: ''])); ?>"><?php echo (int) $j; ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if (!$alle) : ?>
            <p class="tsvp-muted">Für <?php echo (int) $jahr; ?> gibt es noch keine Abrechnungen.</p>
        <?php else : ?>
        <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-fb__tab">
            <thead><tr><th>Person</th><th>Abteilung</th><th class="tsvp-fb__spalte">Ausgeschöpft</th><th class="num">Summe</th><th class="num tsvp-hide-sm">Noch frei</th></tr></thead>
            <tbody>
            <?php foreach ($alle as $p) :
                $st = tsvp_fb_stufe($p['summe'], $grenze); ?>
                <tr class="is-<?php echo esc_attr($st); ?>">
                    <td><strong><?php echo esc_html($p['name'] ?: '–'); ?></strong> <?php echo tsvp_fb_hinweis($st); ?></td>
                    <td><?php echo esc_html(implode(', ', array_keys($p['abteilungen'])) ?: '–'); ?></td>
                    <td class="tsvp-fb__spalte"><?php echo tsvp_fb_balken($p['summe'], $grenze); ?></td>
                    <td class="num"><?php echo esc_html(tsvp_money($p['summe'])); ?><?php if ($p['offen'] > 0) : ?><small class="tsvp-muted"> davon <?php echo esc_html(tsvp_money($p['offen'])); ?> noch nicht ausgezahlt</small><?php endif; ?></td>
                    <td class="num tsvp-hide-sm"><?php echo $p['summe'] > $grenze ? '<span class="tsvp-fb-tag tsvp-fb-tag--ueber">' . esc_html('+' . tsvp_money($p['summe'] - $grenze)) . '</span>' : esc_html(tsvp_money($grenze - $p['summe'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </<?php echo $seite ? 'section' : 'details'; ?>>
    <?php
}

/** Kurzanzeige für die eigene Person (Übungsleitung). */
function tsvp_fb_eigen($u)
{
    $jahr = (int) wp_date('Y', time());
    $grenze = tsvp_fb_grenze($jahr);
    $summe = tsvp_fb_summe($u->id, $jahr);
    if ($summe <= 0) {
        return;
    }
    $st = tsvp_fb_stufe($summe, $grenze); ?>
    <div class="tsvp-card tsvp-fb-eigen tsvp-fb-eigen--<?php echo esc_attr($st); ?>">
        <div><strong>Dein Übungsleiterfreibetrag <?php echo (int) $jahr; ?></strong>
            <span><?php echo esc_html(tsvp_money($summe) . ' von ' . tsvp_money($grenze)); ?> abgerechnet</span></div>
        <?php echo tsvp_fb_balken($summe, $grenze); ?>
        <?php if ($st !== 'ok') : ?><p class="tsvp-small"><?php echo $st === 'ueber'
            ? 'Du liegst über dem steuerfreien Betrag. Bitte sprich mit deiner Abteilungsleitung bzw. dem Vorstand.'
            : 'Du hast über 80 % des steuerfreien Betrags erreicht. Hast du noch weitere Übungsleitertätigkeiten (auch in anderen Vereinen), zählen die mit.'; ?></p><?php endif; ?>
    </div>
    <?php
}

/** Nach dem Einreichen: beim Überschreiten von 80 % bzw. 100 % Abteilungsleitung und Geschäftsführung informieren. */
function tsvp_fb_nach_einreichen($benutzer, $abrechnung_id, $quartal, $abteilung_id, $neu_betrag)
{
    if (!preg_match('/^(\d{4})-Q[1-4]$/', (string) $quartal, $m)) {
        return '';
    }
    $jahr = (int) $m[1];
    $grenze = tsvp_fb_grenze($jahr);
    $nachher = tsvp_fb_summe($benutzer->id, $jahr);
    $vorher = $nachher - $neu_betrag;
    $st_vor = tsvp_fb_stufe($vorher, $grenze);
    $st_nach = tsvp_fb_stufe($nachher, $grenze);
    if ($st_nach === 'ok' || $st_nach === $st_vor) {
        return $st_nach === 'ok' ? '' : 'fb_' . $st_nach;
    }
    $link = tsvp_page_url(['bereich' => 'abrechnungen', 'id' => $abrechnung_id]);
    $text = $st_nach === 'ueber'
        ? $benutzer->name . ' liegt mit dieser Abrechnung über dem Übungsleiterfreibetrag von ' . tsvp_money($grenze) . ' für ' . $jahr . '. Der Betrag darüber ist nicht mehr steuer- und sozialversicherungsfrei – bitte vor der Auszahlung klären.'
        : $benutzer->name . ' hat mit dieser Abrechnung 80 % des Übungsleiterfreibetrags für ' . $jahr . ' erreicht. Bitte im Blick behalten, damit der Freibetrag nicht überschritten wird.';
    $body = [
        'titel'  => $st_nach === 'ueber' ? 'Übungsleiterfreibetrag überschritten' : 'Übungsleiterfreibetrag zu 80 % erreicht',
        'text'   => [$text],
        'fakten' => ['Person' => $benutzer->name, 'Abteilung' => tsvp_abteilung_name($abteilung_id), 'Summe ' . $jahr => tsvp_money($nachher) . ' von ' . tsvp_money($grenze), 'Diese Abrechnung' => tsvp_money($neu_betrag)],
        'button' => ['Abrechnung öffnen', $link],
    ];
    $an = [];
    if ($abteilung_id) {
        global $wpdb;
        $rollen = tsvp_al_rollen();
        $an = $wpdb->get_col($wpdb->prepare(
            'SELECT email FROM ' . tsvp_t('benutzer') . ' WHERE aktiv = 1 AND abteilung_id = %d AND id <> %d AND rolle IN (' . implode(',', array_fill(0, count($rollen), '%s')) . ')',
            array_merge([(int) $abteilung_id, (int) $benutzer->id], $rollen)
        ));
    }
    foreach (tsvp_vorstand_personen() as $v) {
        if ($v->funktion === 'geschaeftsfuehrer') {
            $an[] = $v->email;
        }
    }
    foreach (array_unique(array_filter($an, 'is_email')) as $mail) {
        tsvp_mail($mail, $body['titel'] . ': ' . $benutzer->name, $body);
    }
    return 'fb_' . $st_nach;
}

/* ───────────── Erinnerung zur Quartalsabrechnung ───────────── */

/** Quartal (YYYY-Qn) eines Datums sowie erster und letzter Tag. */
function tsvp_qe_info(DateTimeImmutable $d)
{
    $q = (int) ceil((int) $d->format('n') / 3);
    $start = $d->setDate((int) $d->format('Y'), ($q - 1) * 3 + 1, 1)->setTime(0, 0);
    $ende = $start->modify('+3 months -1 day');
    return [$d->format('Y') . '-Q' . $q, $start, $ende];
}

/** Übungsleitungen (aktiv, mit Stundensatz) einer Abteilung bzw. aller – ohne Funktionskonten. */
function tsvp_qe_uebungsleitungen($abteilung_id = null)
{
    global $wpdb;
    $sql = 'SELECT id, name, email, abteilung_id, rolle FROM ' . tsvp_t('benutzer') . " WHERE aktiv = 1 AND funktionskonto = 0 AND rechnet_ab = 1 AND rolle IN ('uebungsleiter','al_ul') AND stundensatz > 0";
    if ($abteilung_id !== null) {
        $sql .= $wpdb->prepare(' AND abteilung_id = %d', (int) $abteilung_id);
    }
    return $wpdb->get_results($sql . ' ORDER BY name');
}

/** Wer hat für das Quartal noch nichts eingereicht (Portal oder altes System)? */
function tsvp_qe_fehlende($quartal, $abteilung_id = null)
{
    global $wpdb;
    // Quartal oder mindestens ein Monat daraus (auch in einer Abrechnung über mehrere Monate) gilt als eingereicht
    $q_monate = tsvp_zeitraum_monate($quartal);
    $da = [];
    $jahre = array_unique([substr($quartal, 0, 4), (string) ((int) substr($quartal, 0, 4) - 1)]);
    foreach ((array) $wpdb->get_results($wpdb->prepare(
        'SELECT benutzer_id, monat FROM ' . tsvp_t('abrechnungen') . " WHERE status <> 'abgelehnt' AND (monat LIKE %s OR monat LIKE %s)",
        $jahre[0] . '%',
        ($jahre[1] ?? $jahre[0]) . '%'
    )) as $r) {
        if (array_intersect($q_monate, tsvp_zeitraum_monate($r->monat))) {
            $da[] = (int) $r->benutzer_id;
        }
    }
    $da = array_values(array_unique($da));
    $altNamen = [];
    if (function_exists('tsvp_alt_liste') && preg_match('/^(\d{4})-Q(\d)$/', $quartal, $m)) {
        foreach ((array) tsvp_alt_liste('abrechnung') as $e) {
            if ((string) $e['jahr'] === $m[1] && (int) ($e['quartal'] ?? 0) === (int) $m[2]) {
                $altNamen[tsvp_fb_norm($e['name'])] = true;
            }
        }
    }
    return array_values(array_filter(tsvp_qe_uebungsleitungen($abteilung_id), function ($p) use ($da, $altNamen) {
        return !in_array((int) $p->id, $da, true) && !isset($altNamen[tsvp_fb_norm($p->name)]);
    }));
}

/** Täglich: 7 Tage vor Quartalsende und 10 Tage danach an fehlende Abrechnungen erinnern. */
function tsvp_qe_erinnerung()
{
    $heute = new DateTimeImmutable('today', wp_timezone());
    list($aktuell, , $ende) = tsvp_qe_info($heute);
    list($vorig, , $vorigEnde) = tsvp_qe_info($heute->modify('-10 days'));
    $runde = '';
    if ($heute->format('Y-m-d') === $ende->modify('-7 days')->format('Y-m-d')) {
        $runde = 'vorher';
        $quartal = $aktuell;
    } elseif ($heute->modify('-10 days')->format('Y-m-d') === $vorigEnde->format('Y-m-d')) {
        $runde = 'nachher';
        $quartal = $vorig;
    }
    if (!$runde) {
        return;
    }
    $gesendet = (array) get_option('tsvp_qe_gesendet', []);
    if (!empty($gesendet[$quartal . '-' . $runde])) {
        return;
    }
    $gesendet[$quartal . '-' . $runde] = current_time('mysql');
    update_option('tsvp_qe_gesendet', array_slice($gesendet, -12, null, true), false);
    $label = tsvp_quartal_label($quartal);
    $link = tsvp_page_url(['bereich' => 'abrechnungen', 'neu' => 1]);
    foreach (tsvp_qe_fehlende($quartal) as $p) {
        if (!is_email($p->email)) {
            continue;
        }
        tsvp_mail($p->email, 'Erinnerung: Übungsleiterabrechnung ' . $label, [
            'titel'  => 'Erinnerung an deine Abrechnung',
            'name'   => strtok($p->name, ' '),
            'text'   => [$runde === 'vorher'
                ? 'das ' . $label . ' endet in einer Woche. Denk bitte daran, deine Übungsleiterabrechnung im Portal einzureichen, sobald alle Termine drin sind.'
                : 'für das ' . $label . ' liegt von dir noch keine Übungsleiterabrechnung vor. Bitte reich sie zeitnah im Portal ein, damit sie geprüft und ausgezahlt werden kann.',
                'Falls du in diesem Quartal keine Stunden hattest, kannst du diese Mail ignorieren.'],
            'button' => ['Abrechnung erstellen', $link],
        ]);
    }
}
add_action('tsvp_todo_erinnerung', 'tsvp_qe_erinnerung');

/** „Wer fehlt noch?“ für Vorstand und Abteilungsleitung. */
function tsvp_qe_box($u)
{
    if (!tsvp_darf_verwalten($u)) {
        return;
    }
    $heute = new DateTimeImmutable('today', wp_timezone());
    list($aktuell, $start) = tsvp_qe_info($heute);
    list($vorher) = tsvp_qe_info($start->modify('-1 day'));
    $quartale = [$vorher, $aktuell];
    // In den ersten 6 Wochen eines Quartals zuerst das gerade beendete zeigen
    $standard = $heute < $start->modify('+42 days') ? $vorher : $aktuell;
    $qeAbt = tsvp_is_vorstand($u) ? absint($_GET['qe_abt'] ?? 0) : (int) $u->abteilung_id;
    $abt = $qeAbt ?: null;
    $q = isset($_GET['qe']) && in_array($_GET['qe'], $quartale, true) ? $_GET['qe'] : $standard;
    $fehlen = tsvp_qe_fehlende($q, $abt);
    $alle = count(tsvp_qe_uebungsleitungen($abt));
    ?>
    <details class="tsvp-card tsvp-fb tsvp-qe"<?php echo isset($_GET['qe']) || isset($_GET['qe_abt']) ? ' open' : ''; ?>>
        <summary>
            <span class="tsvp-fb__titel">Wer fehlt noch? <?php echo esc_html(tsvp_quartal_label($q)); ?></span>
            <span class="tsvp-small tsvp-muted"><?php echo (int) ($alle - count($fehlen)); ?> von <?php echo (int) $alle; ?> Übungsleitungen haben eingereicht</span>
            <?php if ($fehlen) : ?><span class="tsvp-fb-tag tsvp-fb-tag--knapp"><?php echo count($fehlen); ?> fehlen</span><?php endif; ?>
        </summary>
        <div class="tsvp-fb__kopf">
            <p class="tsvp-small tsvp-muted">Übungsleitungen mit Haken „Rechnet Stunden ab“, die für das Quartal weder im Portal noch im alten System etwas eingereicht haben. Eine Woche vor Quartalsende und 10 Tage danach bekommen sie automatisch eine Erinnerung per E-Mail.</p>
            <div class="tsvp-fb__jahre">
                <?php if (tsvp_is_vorstand($u)) {
                    tsvp_fb_abt_filter('qe_abt', $qeAbt, ['bereich' => 'abrechnungen', 'tab' => sanitize_key($_GET['tab'] ?? ''), 'qe' => $q]);
                } ?>
                <?php foreach ($quartale as $qq) : ?>
                    <a class="tsvp-btn tsvp-btn--sm <?php echo $qq === $q ? 'tsvp-btn--primary' : 'tsvp-btn--ghost'; ?>" href="<?php echo tsvp_link(array_filter(['bereich' => 'abrechnungen', 'tab' => sanitize_key($_GET['tab'] ?? ''), 'qe' => $qq, 'qe_abt' => $qeAbt ?: ''])); ?>"><?php echo esc_html(preg_replace('/^(\d)\. Quartal (\d{4}).*$/u', 'Q$1 $2', tsvp_quartal_label($qq))); ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if (!$fehlen) : ?>
            <p class="tsvp-muted">Alle haben eingereicht. 👍</p>
        <?php else : ?>
            <?php $gruppen = [];
            foreach ($fehlen as $p) {
                $gruppen[tsvp_abteilung_name($p->abteilung_id) ?: '–'][] = $p->name;
            }
            ksort($gruppen); ?>
            <dl class="tsvp-qe__liste">
                <?php foreach ($gruppen as $abtName => $namen) : ?>
                    <div><dt><?php echo esc_html($abtName); ?> <small class="tsvp-muted">(<?php echo count($namen); ?>)</small></dt>
                        <dd><?php foreach ($namen as $n) : ?><span><?php echo esc_html($n); ?></span><?php endforeach; ?></dd></div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </details>
    <?php
}
