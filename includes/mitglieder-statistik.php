<?php
/**
 * Mitgliederbestand – Auswertung für die Startseite (Vorstand).
 *
 * Wird beim Hochladen der MeinVerein-Mitgliederliste berechnet und nur als Zahlen gespeichert
 * (Option tsvp_mitglieder_statistik, keine Namen o. Ä.). Bleibt deshalb auch erhalten, wenn die
 * Mitgliederliste nach einem Monat automatisch gelöscht wird.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Altersgruppen [bis einschließlich Alter => Beschriftung]. */
function tsvp_mst_altersgruppen()
{
    return [6 => '0–6', 13 => '7–13', 17 => '14–17', 26 => '18–26', 40 => '27–40', 60 => '41–60', 200 => '61+'];
}

/**
 * Zahlen aus den Zeilen der Mitgliederliste berechnen.
 * $zeilen: Datenzeilen, $c: Spaltenindizes (geb, ebene, bis, erstellt).
 */
function tsvp_mst_berechnen($zeilen, $c)
{
    $heute = current_time('Y-m-d');
    $jahr  = (int) substr($heute, 0, 4);
    $s = [
        'stand' => current_time('mysql'), 'gesamt' => 0, 'kuendigungen' => 0, 'neu_jahr' => 0,
        'alter_summe' => 0, 'alter_n' => 0, 'eintritte' => [], 'austritte' => [], 'alter' => [],
        'abteilungen' => [], 'kuend_abt' => [], 'eintritt_spalte' => $c['erstellt'] !== null,
        'alter_abt' => [], 'alter_abt_summe' => [], 'alter_abt_n' => [],
    ];
    foreach (tsvp_mst_altersgruppen() as $l) {
        $s['alter'][$l] = 0;
    }
    $g = function ($z, $k) use ($c) { return $c[$k] === null ? '' : trim((string) ($z[$c[$k]] ?? '')); };
    foreach ($zeilen as $z) {
        if ($g($z, 'nachname') === '' && $g($z, 'vorname') === '') {
            continue;
        }
        $s['gesamt']++;
        // Abteilungen (Ebene 1, mehrere durch Komma getrennt)
        $abts = array_filter(array_map('trim', explode(',', $g($z, 'ebene'))), function ($a) {
            return $a !== '' && $a !== '-' && stripos($a, 'vereinsrat') === false;
        });
        if (!$abts) {
            $abts = ['Ohne Abteilung'];
        }
        foreach (array_unique($abts) as $a) {
            $s['abteilungen'][$a] = ($s['abteilungen'][$a] ?? 0) + 1;
        }
        // Alter am Stichtag
        $geb = tsvp_besch_datum($g($z, 'geb'));
        if ($geb) {
            $alter = (int) ((new DateTime($geb))->diff(new DateTime($heute))->y);
            $s['alter_summe'] += $alter;
            $s['alter_n']++;
            foreach (tsvp_mst_altersgruppen() as $bis => $l) {
                if ($alter <= $bis) {
                    $s['alter'][$l]++;
                    // dieselbe Altersgruppe je Abteilung (für die Auswahl „Altersstruktur nach Abteilung“)
                    foreach (array_unique($abts) as $a) {
                        if (!isset($s['alter_abt'][$a])) {
                            $s['alter_abt'][$a] = array_fill_keys(array_values(tsvp_mst_altersgruppen()), 0);
                        }
                        $s['alter_abt'][$a][$l]++;
                        $s['alter_abt_summe'][$a] = ($s['alter_abt_summe'][$a] ?? 0) + $alter;
                        $s['alter_abt_n'][$a] = ($s['alter_abt_n'][$a] ?? 0) + 1;
                    }
                    break;
                }
            }
        }
        // Eintritt (in MeinVerein: „Erstellt am“) pro Monat
        $ein = tsvp_besch_datum($g($z, 'erstellt'));
        if ($ein) {
            $ym = substr($ein, 0, 7);
            $s['eintritte'][$ym] = ($s['eintritte'][$ym] ?? 0) + 1;
            if ((int) substr($ein, 0, 4) === $jahr) {
                $s['neu_jahr']++;
            }
        }
        // Kündigung („Mitglied bis“) pro Austrittsmonat und Abteilung
        $bis = tsvp_besch_datum($g($z, 'bis'));
        if ($bis) {
            $s['kuendigungen']++;
            $ym = substr($bis, 0, 7);
            $s['austritte'][$ym] = ($s['austritte'][$ym] ?? 0) + 1;
            foreach (array_unique($abts) as $a) {
                $s['kuend_abt'][$a] = ($s['kuend_abt'][$a] ?? 0) + 1;
            }
        }
    }
    arsort($s['abteilungen']);
    arsort($s['kuend_abt']);
    ksort($s['eintritte']);
    ksort($s['austritte']);
    return $s;
}

/** Nach dem Import speichern; Bestandsverlauf (Datum => Anzahl) für bis zu 36 Stände merken. */
function tsvp_mst_speichern($s)
{
    update_option('tsvp_mitglieder_statistik', $s, false);
    $verlauf = (array) get_option('tsvp_mitglieder_verlauf', []);
    $verlauf[substr($s['stand'], 0, 10)] = ['gesamt' => $s['gesamt'], 'kuendigungen' => $s['kuendigungen']];
    ksort($verlauf);
    update_option('tsvp_mitglieder_verlauf', array_slice($verlauf, -36, null, true), false);
}

/** Horizontale Balken (Label => Wert). */
function tsvp_mst_zeilen($werte, $farbe = null, $max_zeilen = 8, $format = null)
{
    $werte = array_slice($werte, 0, $max_zeilen, true);
    $max = max(1, $werte ? max($werte) : 1);
    foreach ($werte as $l => $n) {
        $f = $farbe ?: (function_exists('tsvp_aufnahme_sportfarbe') ? tsvp_aufnahme_sportfarbe($l) : '#257de0'); ?>
        <div class="tsvp-aufst__zeile"><span><i style="background:<?php echo esc_attr($f); ?>"></i><?php echo esc_html($l); ?></span><span class="tsvp-aufst__spur"><span style="width:<?php echo round($n / $max * 100); ?>%;background:<?php echo esc_attr($f); ?>"></span></span><strong><?php echo esc_html($format ? $format($n) : (string) (int) $n); ?></strong></div>
    <?php }
}

/** Monatsbalken (Y-m => Wert), gleiche Optik wie bei den Aufnahmeanträgen. */
function tsvp_mst_monate($werte, $einheit1, $einheit, $markiere = '')
{
    $mon_kurz = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
    $max = max(1, $werte ? max($werte) : 1);
    $i = 0; ?>
    <div class="tsvp-aufst__balken" style="grid-template-columns:repeat(<?php echo count($werte); ?>,minmax(0,1fr))">
        <?php foreach ($werte as $ym => $n) :
            $i++;
            $mn = $mon_kurz[(int) substr($ym, 5, 2) - 1];
            $jetzt = $ym === $markiere; ?>
            <div class="tsvp-aufst__spalte<?php echo $jetzt ? ' is-jetzt' : ''; ?>" tabindex="0" data-tipp="<?php echo esc_attr($mn . ' ' . substr($ym, 0, 4) . ': ' . $n . ' ' . ($n === 1 ? $einheit1 : $einheit)); ?>">
                <span class="tsvp-aufst__wert"><?php echo (int) $n; ?></span>
                <span class="tsvp-aufst__bar" style="height:<?php echo $n ? max(3, round($n / $max * 100)) : 0; ?>%"></span>
                <span class="tsvp-aufst__monat"><?php echo esc_html($mn); ?><?php if ($i === 1 || substr($ym, 5) === '01') : ?><small> ’<?php echo esc_html(substr($ym, 2, 2)); ?></small><?php endif; ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}

/** Startseite: Mitgliederbestand. */
function tsvp_mitglieder_statistik_start($u)
{
    if (!function_exists('tsvp_darf_bescheinigungen') || !tsvp_darf_bescheinigungen($u)) {
        return;
    }
    $s = get_option('tsvp_mitglieder_statistik');
    if ($s && !empty($s['gesamt']) && !isset($s['alter_abt'])) {
        // Stand von vor diesem Update: Altersstruktur je Abteilung einmalig aus der gespeicherten Liste ergänzen
        $t = tsvp_mst_aus_tabelle(false);
        if ($t && isset($t['alter_abt'])) {
            foreach (['alter_abt', 'alter_abt_summe', 'alter_abt_n'] as $k) {
                $s[$k] = $t[$k];
            }
            update_option('tsvp_mitglieder_statistik', $s, false);
        }
    }
    if (!$s || empty($s['gesamt'])) {
        // Liste wurde vor diesem Update hochgeladen: einmalig aus der gespeicherten Liste rechnen (ohne Eintritte)
        $s = tsvp_mst_aus_tabelle();
    }
    if (!$s || empty($s['gesamt'])) { ?>
        <section class="tsvp-section tsvp-mst">
            <div class="tsvp-section__head"><h3>Mitgliederbestand</h3></div>
            <div class="tsvp-card"><p class="tsvp-muted" style="margin:0">Für die Auswertung bitte unter <a href="<?php echo tsvp_link(['bereich' => 'bescheinigungen']); ?>">Bescheinigungen → Einstellungen</a> die Mitgliederliste aus MeinVerein hochladen.</p></div>
        </section>
        <?php
        return;
    }
    $tz = wp_timezone();
    $jetzt = new DateTimeImmutable('now', $tz);
    // Eintritte: letzte 12 Monate (bis zum Stand der Liste)
    $ein = [];
    for ($i = 11; $i >= 0; $i--) {
        $ym = $jetzt->modify('first day of this month')->modify("-$i months")->format('Y-m');
        $ein[$ym] = (int) ($s['eintritte'][$ym] ?? 0);
    }
    $ein12 = array_sum($ein);
    $alter_d = $s['alter_n'] ? $s['alter_summe'] / $s['alter_n'] : 0;
    $verlauf = (array) get_option('tsvp_mitglieder_verlauf', []);
    $stand = wp_date('d.m.Y', strtotime($s['stand']));
    ?>
    <div class="tsvp-klapp" data-klapp="mitglieder">
    <section class="tsvp-section tsvp-aufst tsvp-mst">
        <div class="tsvp-section__head"><h3>Mitgliederbestand <small class="tsvp-muted">Stand <?php echo esc_html($stand); ?></small></h3>
            <a href="<?php echo tsvp_link(['bereich' => 'bescheinigungen']); ?>">Neue Liste hochladen</a></div>
        <div class="tsvp-card">
            <div class="tsvp-aufst__zahlen tsvp-mst__zahlen">
                <div class="is-blau"><span>Mitglieder</span><strong><?php echo (int) $s['gesamt']; ?></strong><small><?php echo $s['eintritt_spalte'] ? (int) $s['neu_jahr'] . ' neu seit Jahresbeginn' : 'laut MeinVerein'; ?></small></div>
                <div class="is-orange"><span>Gekündigt</span><strong><?php echo (int) $s['kuendigungen']; ?></strong><small><?php
                    $aus_m = array_keys($s['austritte']);
                    echo count($aus_m) === 1 ? 'zum ' . esc_html(wp_date('t.m.Y', strtotime($aus_m[0] . '-01'))) . ' · ' : '';
                    echo $s['gesamt'] ? esc_html(number_format_i18n($s['kuendigungen'] / $s['gesamt'] * 100, 1)) . ' %' : ''; ?></small></div>
                <div class="is-gruen"><span>Durchschnittsalter</span><strong><?php echo esc_html(number_format_i18n($alter_d, 1)); ?></strong><small>Jahre</small></div>
                <div class="is-lila"><span>Minderjährig</span><strong><?php echo (int) (($s['alter']['0–6'] ?? 0) + ($s['alter']['7–13'] ?? 0) + ($s['alter']['14–17'] ?? 0)); ?></strong><small>unter 18 Jahren</small></div>
            </div>

            <?php if ($s['eintritt_spalte']) : ?>
            <div class="tsvp-aufst__grafik" data-klapp-teil>
                <h4>Eintritte pro Monat <small>(laut „Erstellt am“ in MeinVerein · letzte 12 Monate: <?php echo (int) $ein12; ?>)</small></h4>
                <?php tsvp_mst_monate($ein, 'Eintritt', 'Eintritte', $jetzt->format('Y-m')); ?>
            </div>
            <?php endif; ?>

            <div class="tsvp-mst__raster" data-klapp-teil>
                <div class="tsvp-aufst__sport tsvp-mst__alter" data-mst-alter>
                    <div class="tsvp-mst__alterkopf"><h4>Altersstruktur</h4>
                        <?php if (!empty($s['alter_abt'])) : $abt_l = $s['alter_abt']; uksort($abt_l, function ($a, $b) { return $a === 'Ohne Abteilung' ? 1 : ($b === 'Ohne Abteilung' ? -1 : strcoll($a, $b)); }); ?>
                            <select data-mst-alter-wahl aria-label="Abteilung für die Altersstruktur">
                                <option value="">Alle Abteilungen</option>
                                <?php $i = 0; foreach ($abt_l as $a => $x) : $i++; ?><option value="a<?php echo $i; ?>"><?php echo esc_html($a); ?></option><?php endforeach; ?>
                            </select>
                        <?php endif; ?></div>
                    <div data-mst-alter-teil=""><?php tsvp_mst_zeilen($s['alter'], '#257de0', 10); tsvp_mst_alter_fazit($s['alter'], $s['alter_n'] ? $s['alter_summe'] / $s['alter_n'] : 0); ?></div>
                    <?php if (!empty($abt_l)) : $i = 0; foreach ($abt_l as $a => $x) : $i++;
                        $n = (int) ($s['alter_abt_n'][$a] ?? 0); ?>
                        <div data-mst-alter-teil="a<?php echo $i; ?>" hidden><?php tsvp_mst_zeilen($x, '#257de0', 10); tsvp_mst_alter_fazit($x, $n ? $s['alter_abt_summe'][$a] / $n : 0); ?></div>
                    <?php endforeach; endif; ?>
                </div>
                <div class="tsvp-aufst__sport">
                    <h4>Nach Abteilung <small>(Mehrfachmitgliedschaften zählen je Abteilung)</small></h4>
                    <?php tsvp_mst_zeilen($s['abteilungen'], null, 8); ?>
                </div>
                <?php if ($s['kuendigungen']) : ?>
                <div class="tsvp-aufst__sport">
                    <h4>Kündigungen nach Abteilung</h4>
                    <?php tsvp_mst_zeilen($s['kuend_abt'], '#e0661f', 8); ?>
                </div>
                <div class="tsvp-aufst__sport">
                    <h4>Kündigungsquote je Abteilung <small>(Anteil gekündigt, ab 10 Mitgliedern)</small></h4>
                    <?php
                    $quote = [];
                    foreach ($s['abteilungen'] as $a => $n) {
                        if ($n >= 10 && $a !== 'Ohne Abteilung') {
                            $quote[$a] = round(($s['kuend_abt'][$a] ?? 0) / $n * 100, 1);
                        }
                    }
                    arsort($quote);
                    tsvp_mst_zeilen($quote, '#e0661f', 8, function ($v) { return number_format_i18n($v, 1) . ' %'; }); ?>
                </div>
                <?php if (count($s['austritte']) > 1) : ?>
                <div class="tsvp-aufst__sport">
                    <h4>Kündigungen nach Austrittsdatum</h4>
                    <?php
                    $aus = [];
                    foreach ($s['austritte'] as $ym => $n) {
                        $aus[wp_date('m/Y', strtotime($ym . '-01'))] = $n;
                    }
                    tsvp_mst_zeilen($aus, '#e0661f', 8); ?>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if (count($verlauf) > 1) : ?>
            <div class="tsvp-aufst__sport" data-klapp-teil>
                <h4>Bestand über die Zeit <small>(je hochgeladener Liste)</small></h4>
                <?php
                $v = [];
                foreach (array_slice($verlauf, -8, null, true) as $d => $x) {
                    $v[wp_date('d.m.Y', strtotime($d))] = (int) $x['gesamt'];
                }
                tsvp_mst_zeilen($v, '#1a8a3a', 8); ?>
            </div>
            <?php endif; ?>
        </div>
    </section>
    </div>
    <?php
}

/** Kurzfazit unter der Altersstruktur: Durchschnittsalter und Anteil jung / mittel / älter. */
function tsvp_mst_alter_fazit($gruppen, $schnitt)
{
    $n = array_sum($gruppen);
    if (!$n) {
        return;
    }
    $jung = ($gruppen['0–6'] ?? 0) + ($gruppen['7–13'] ?? 0) + ($gruppen['14–17'] ?? 0);
    $alt  = $gruppen['61+'] ?? 0;
    $mitte = $n - $jung - $alt;
    $p = function ($x) use ($n) { return round($x / $n * 100); };
    $teile = ['unter 18' => $p($jung), '18–60' => $p($mitte), '61+' => $p($alt)];
    $max = array_search(max($teile), $teile, true);
    $text = ['unter 18' => 'überwiegend Kinder und Jugendliche', '18–60' => 'überwiegend Erwachsene zwischen 18 und 60', '61+' => 'überwiegend Ältere ab 61'][$max];
    ?>
    <p class="tsvp-mst__fazit"><strong>Ø <?php echo esc_html(number_format_i18n($schnitt, 1)); ?> Jahre</strong> · <?php echo esc_html($text); ?>
        <span class="tsvp-mst__anteile"><?php foreach ($teile as $l => $v) : ?><span><?php echo esc_html($l); ?>: <strong><?php echo (int) $v; ?> %</strong></span><?php endforeach; ?></span></p>
    <?php
}

/** Fallback: Zahlen aus der gespeicherten Mitgliederliste (ohne „Erstellt am“) berechnen und speichern. */
function tsvp_mst_aus_tabelle($speichern = true)
{
    global $wpdb;
    $rows = $wpdb->get_results('SELECT nachname, vorname, geburtstag, abteilung, mitglied_bis FROM ' . tsvp_t('mitglieder'), ARRAY_N);
    if (!$rows) {
        return null;
    }
    $s = tsvp_mst_berechnen($rows, ['nachname' => 0, 'vorname' => 1, 'geb' => 2, 'ebene' => 3, 'bis' => 4, 'erstellt' => null]);
    $stand = get_option('tsvp_mitglieder_stand');
    if ($stand) {
        $s['stand'] = $stand['am'];
    }
    if ($speichern) {
        tsvp_mst_speichern($s);
    }
    return $s;
}

