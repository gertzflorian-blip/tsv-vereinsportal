<?php
/**
 * Mitgliederlisten für die Abteilungsleitungen – aus der hochgeladenen MeinVerein-Liste
 * („Ebene 1“), je Abteilung als PDF, per E-Mail an die Abteilungsleitung.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Diese Einträge in „Ebene 1“ sind keine Abteilung. */
function tsvp_abtl_keine_abteilung($name)
{
    $n = mb_strtolower(trim($name));
    return $n === '' || $n === '-' || strpos($n, 'vereinsrat') !== false;
}

function tsvp_abtl_norm($s)
{
    $s = mb_strtolower(trim($s));
    return strtr($s, ['ß' => 'ss', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', ' ' => '', '-' => '']);
}

/**
 * Mitglieder je Portal-Abteilung.
 * Liefert ['abt' => [id => ['name', 'mitglieder' => [...], 'al' => [benutzer]]], 'fehlt' => [name => anzahl]].
 */
/** Listenarten: aktive Mitglieder (ohne „Mitglied bis“) und gekündigte (mit „Mitglied bis“). */
function tsvp_abtl_arten()
{
    return [
        'aktiv'      => ['label' => 'Aktive Mitglieder', 'titel' => 'Mitgliederliste', 'datei' => 'Mitglieder'],
        'gekuendigt' => ['label' => 'Gekündigte (mit „Mitglied bis“)', 'titel' => 'Gekündigte Mitglieder', 'datei' => 'Gekuendigte'],
    ];
}

function tsvp_abtl_art($v)
{
    return $v === 'gekuendigt' ? 'gekuendigt' : 'aktiv';
}

function tsvp_abtl_daten($art = 'aktiv')
{
    global $wpdb;
    $abteilungen = $wpdb->get_results('SELECT id, name FROM ' . tsvp_t('abteilungen') . ' ORDER BY name');
    $zu = [];
    $abt = [];
    foreach ($abteilungen as $a) {
        $zu[tsvp_abtl_norm($a->name)] = (int) $a->id;
        $abt[(int) $a->id] = ['name' => $a->name, 'mitglieder' => [], 'al' => []];
    }
    // Abweichende Namen aus MeinVerein: gespeicherte Zuordnung, sonst bekannte Gleichsetzungen
    foreach (['koronarsport' => 'rehasport'] as $mv => $portal) {
        if (!isset($zu[$mv]) && isset($zu[$portal])) {
            $zu[$mv] = $zu[$portal];
        }
    }
    foreach ((array) get_option('tsvp_abtl_zuordnung', []) as $mv => $id) {
        if (isset($abt[(int) $id])) {
            $zu[$mv] = (int) $id;
        } elseif ((int) $id === -1) {
            unset($zu[$mv]);
        }
    }
    $fehlt = [];
    $zugeordnet = [];
    $ohne = [];
    $rows = $wpdb->get_results('SELECT * FROM ' . tsvp_t('mitglieder') . ' ORDER BY vorname, nachname');
    $rows = array_values(array_filter($rows, function ($m) use ($art) {
        return $art === 'gekuendigt' ? !empty($m->mitglied_bis) : empty($m->mitglied_bis);
    }));
    foreach ($rows as $m) {
        $namen = array_unique(array_map('trim', explode(',', (string) $m->abteilung)));
        if (!array_filter($namen, function ($n) { return !tsvp_abtl_keine_abteilung($n); })) {
            $ohne[$m->id] = $m;
            continue;
        }
        foreach ($namen as $n) {
            if (tsvp_abtl_keine_abteilung($n)) {
                continue;
            }
            $id = $zu[tsvp_abtl_norm($n)] ?? 0;
            if ($id && tsvp_abtl_norm($n) !== tsvp_abtl_norm($abt[$id]['name'])) {
                $zugeordnet[$n] = $id;
            }
            if ($id) {
                $abt[$id]['mitglieder'][$m->id] = $m;
            } else {
                $fehlt[$n] = ($fehlt[$n] ?? 0) + 1;
            }
        }
    }
    $rollen = "'" . implode("','", array_map('esc_sql', tsvp_al_rollen())) . "'";
    foreach ($wpdb->get_results('SELECT id, name, email, abteilung_id FROM ' . tsvp_t('benutzer') . " WHERE aktiv = 1 AND funktionskonto = 0 AND rolle IN ($rollen) ORDER BY name") as $b) {
        if (isset($abt[(int) $b->abteilung_id])) {
            $abt[(int) $b->abteilung_id]['al'][] = $b;
        }
    }
    $alle = wp_list_pluck($abteilungen, 'name', 'id');
    $abt = array_filter($abt, function ($a) { return $a['mitglieder'] || $a['al']; });
    $proPerson = [];
    foreach ($abt as $a) {
        foreach ($a['mitglieder'] as $mid => $m) {
            $proPerson[$mid] = ($proPerson[$mid] ?? 0) + 1;
        }
    }
    $zahlen = [
        'gesamt'   => count($rows),
        'listen'   => array_sum($proPerson),
        'mehrfach' => count(array_filter($proPerson, function ($n) { return $n > 1; })),
        'verteilung' => array_count_values($proPerson),
        'nicht'    => count($rows) - count($ohne) - count($proPerson),
    ];
    return ['abt' => $abt, 'fehlt' => $fehlt, 'zugeordnet' => $zugeordnet, 'alle' => $alle, 'ohne' => $ohne, 'zahlen' => $zahlen];
}

/** Alter am heutigen Tag. */
function tsvp_abtl_alter($geb)
{
    if (!$geb) {
        return '';
    }
    $heute = wp_date('Y-m-d', time());
    return (string) ((int) substr($heute, 0, 4) - (int) substr($geb, 0, 4) - (substr($heute, 5) < substr($geb, 5) ? 1 : 0));
}

/** PDF der Mitglieder einer Abteilung (Querformat), Mitglieder ohne Abteilung am Ende zur Klärung; liefert den Pfad. */
function tsvp_abtl_pdf($name, $mitglieder, $ohne = [], $art = 'aktiv')
{
    $titel = tsvp_abtl_arten()[$art]['titel'] . ' ' . $name;
    $gek = $art === 'gekuendigt';
    require_once TSVP_DIR . 'lib/fpdf/fpdf.php';
    $stand = get_option('tsvp_mitglieder_stand');
    $standtxt = wp_date('d.m.Y', $stand ? strtotime($stand['am']) : time());
    $pdf = new class('L', 'mm', 'A4') extends FPDF {
        public $kopf = '';
        function Footer()
        {
            $this->SetY(-11);
            $this->SetFont('Helvetica', '', 7.5);
            $this->SetTextColor(110, 110, 110);
            $this->Cell(0, 4, $this->kopf, 0, 0, 'L');
            $this->SetX(10);
            $this->Cell(0, 4, tsvp_pdf_t('Seite ' . $this->PageNo() . ' von {nb}'), 0, 0, 'R');
        }
    };
    $pdf->kopf = tsvp_pdf_t('TSV Much 1913 e.V. · ' . $titel . ' · Stand ' . $standtxt . ' · Vertraulich – nur für die Abteilungsarbeit');
    $pdf->AliasNbPages();
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->AddPage();
    $pdf->Image(TSVP_DIR . 'assets/bescheinigung/logo.png', 268, 8, 19);
    $pdf->SetFont('Helvetica', 'B', 16);
    $pdf->SetTextColor(29, 63, 124);
    $pdf->Cell(0, 8, tsvp_pdf_t($titel), 0, 1);
    $pdf->SetFont('Helvetica', '', 9.5);
    $pdf->SetTextColor(90, 90, 90);
    $pdf->Cell(0, 5, tsvp_pdf_t('Stand ' . $standtxt . ' · ' . count($mitglieder) . ($gek ? ' gekündigte' : '') . ' Mitglieder' . ($ohne ? ' · zusätzlich ' . count($ohne) . ' ohne Abteilung zur Klärung' : '') . ' · sortiert nach Vorname'), 0, 1);
    $pdf->SetY(36);

    $mitSeit = (bool) array_filter(array_merge($mitglieder, $ohne), function ($m) { return !empty($m->eintritt); });
    $sp = [['Nr.', 13], ['Vorname', 30], ['Nachname', 32], ['Geburtstag', 20], ['Alter', 11], ['E-Mail', 56], ['Straße', 42], ['PLZ / Ort', 35]];
    if ($mitSeit) {
        $sp[] = ['Mitglied seit', 19];
    }
    if ($gek) {
        $sp[] = ['Mitglied bis', 19];
    }
    // Restbreite (277 mm) auf E-Mail und Straße verteilen
    $rest = 277 - array_sum(array_column($sp, 1));
    $sp[5][1] += $rest / 2;
    $sp[6][1] += $rest / 2;
    $kopfzeile = function () use ($pdf, $sp) {
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->SetFillColor(29, 63, 124);
        $pdf->SetTextColor(255, 255, 255);
        foreach ($sp as $s) {
            $pdf->Cell($s[1], 6.5, tsvp_pdf_t($s[0]), 0, 0, 'L', true);
        }
        $pdf->Ln();
        $pdf->SetTextColor(0, 0, 0);
    };
    $d = function ($v) {
        return $v ? wp_date('d.m.Y', strtotime($v . ' 12:00:00')) : '';
    };
    $zeilen = function ($liste, $fuellung) use ($pdf, $sp, $kopfzeile, $d, $mitSeit, $gek) {
        $kopfzeile();
        $i = 0;
        foreach ($liste as $m) {
            if ($pdf->GetY() > 190) {
                $pdf->AddPage();
                $kopfzeile();
            }
            $pdf->SetFont('Helvetica', '', 8);
            $pdf->SetFillColor($fuellung[0], $fuellung[1], $fuellung[2]);
            $werte = [$m->nr ?: '', $m->vorname, $m->nachname, $d($m->geburtstag), tsvp_abtl_alter($m->geburtstag), $m->email, $m->strasse, trim($m->plz . ' ' . $m->ort)];
            if ($mitSeit) {
                $werte[] = $d($m->eintritt ?? '');
            }
            if ($gek) {
                $werte[] = $d($m->mitglied_bis);
            }
            foreach ($sp as $k => $s) {
                $t = tsvp_pdf_t((string) $werte[$k]);
                while ($t !== '' && $pdf->GetStringWidth($t) > $s[1] - 2) {
                    $t = substr($t, 0, -1);
                }
                $pdf->Cell($s[1], 5.6, $t, 0, 0, 'L', $i % 2 === 1);
            }
            $pdf->Ln();
            $i++;
        }
    };
    $zeilen($mitglieder, [238, 243, 250]);

    if ($ohne) {
        if ($pdf->GetY() > 160) {
            $pdf->AddPage();
        } else {
            $pdf->Ln(8);
        }
        $pdf->SetFillColor(255, 244, 229);
        $pdf->SetDrawColor(232, 140, 30);
        $pdf->SetLineWidth(1.2);
        $y = $pdf->GetY();
        $pdf->SetX(12);
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->SetTextColor(150, 80, 0);
        $pdf->Cell(0, 6, tsvp_pdf_t('Ohne Abteilung – bitte klären (' . count($ohne) . ')'), 0, 1, 'L', true);
        $pdf->SetX(12);
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->SetTextColor(60, 60, 60);
        $pdf->MultiCell(0, 4.4, tsvp_pdf_t('Diese Mitglieder sind in MeinVerein keiner Abteilung zugeordnet. Sie stehen in der Liste jeder Abteilung. Wenn jemand zu deiner Abteilung gehört, gib bitte der Geschäftsstelle Bescheid, damit die Abteilung in MeinVerein nachgetragen wird.'), 0, 'L', true);
        $pdf->Line(10.6, $y, 10.6, $pdf->GetY());
        $pdf->SetLineWidth(0.2);
        $pdf->Ln(2);
        $zeilen($ohne, [255, 248, 238]);
    }
    $pfad = trailingslashit(get_temp_dir()) . tsvp_abtl_dateiname($name, $art);
    file_put_contents($pfad, $pdf->Output('S'));
    return $pfad;
}

function tsvp_abtl_dateiname($name, $art = 'aktiv')
{
    $stand = get_option('tsvp_mitglieder_stand');
    $datum = $stand ? wp_date('Y-m-d', strtotime($stand['am'])) : wp_date('Y-m-d', time());
    return sanitize_file_name(tsvp_abtl_arten()[$art]['datei'] . '_' . remove_accents(str_replace(['ß', ' '], ['ss', '_'], $name)) . '_' . $datum . '.pdf');
}

/** Herunterladen (eine Abteilung) bzw. an die Abteilungsleitungen senden (ausgewählte). */
function tsvp_action_abtl_listen($u)
{
    $art = tsvp_abtl_art(tsvp_post('art'));
    $zurueck = ['bereich' => 'bestandsdaten', 'art' => $art];
    if (!tsvp_darf_bescheinigungen($u) || !get_option('tsvp_mitglieder_stand')) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    if (in_array(tsvp_post('was'), ['jubi_pdf', 'jubi_senden', 'jubi_brief'], true)) {
        tsvp_jubi_aktion($u);
    }
    if (tsvp_post('was') === 'zuordnung') {
        $z = (array) get_option('tsvp_abtl_zuordnung', []);
        foreach ((array) ($_POST['zu'] ?? []) as $mv => $id) {
            $mv = tsvp_abtl_norm(sanitize_text_field(wp_unslash($mv)));
            $id = (int) $id;
            if ($mv === '') {
                continue;
            }
            $z[$mv] = $id === 0 ? -1 : $id;
        }
        update_option('tsvp_abtl_zuordnung', $z, false);
        tsvp_redirect($zurueck + ['tsvp_msg' => 'gespeichert']);
    }
    $alles = tsvp_abtl_daten($art);
    $titel = tsvp_abtl_arten()[$art]['titel'];
    $d = $alles['abt'];
    if (tsvp_post('was') === 'download') {
        $id = absint(tsvp_post('abt'));
        if (empty($d[$id]['mitglieder'])) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'abtl_leer']);
        }
        $pfad = tsvp_abtl_pdf($d[$id]['name'], $d[$id]['mitglieder'], $alles['ohne'], $art);
        $inhalt = file_get_contents($pfad);
        @unlink($pfad);
        tsvp_besch_senden($inhalt, tsvp_abtl_dateiname($d[$id]['name'], $art), 'application/pdf', false, true);
    }
    $ids = array_map('absint', (array) ($_POST['abt'] ?? []));
    $stand = get_option('tsvp_mitglieder_stand');
    $gesendet = (array) get_option('tsvp_abtl_gesendet', []);
    $n = 0;
    $fehler = 0;
    foreach ($ids as $id) {
        if (empty($d[$id]['mitglieder']) || empty($d[$id]['al'])) {
            continue;
        }
        $a = $d[$id];
        $pfad = tsvp_abtl_pdf($a['name'], $a['mitglieder'], $alles['ohne'], $art);
        $an = [];
        foreach ($a['al'] as $al) {
            if (!is_email($al->email)) {
                continue;
            }
            $ok = tsvp_mail($al->email, $titel . ' ' . $a['name'], [
                'titel'    => $titel . ' ' . $a['name'],
                'name'     => strtok($al->name, ' '),
                'text'     => array_filter([
                    $art === 'gekuendigt'
                        ? 'anbei bekommst du die Liste der Mitglieder deiner Abteilung, die gekündigt haben (mit dem Datum „Mitglied bis“), als PDF.'
                        : 'anbei bekommst du die aktuelle Liste der aktiven Mitglieder deiner Abteilung als PDF.',
                    $alles['ohne'] ? 'Am Ende der Liste stehen ' . count($alles['ohne']) . ' Mitglieder, die in MeinVerein noch keiner Abteilung zugeordnet sind. Wenn jemand davon zu deiner Abteilung gehört, gib bitte kurz Bescheid.' : '',
                    'Bitte behandle die Liste vertraulich: nur für die Arbeit in der Abteilung verwenden, nicht weitergeben und alte Fassungen löschen, sobald eine neue kommt.',
                ]),
                'fakten'   => ['Abteilung' => $a['name'], 'Mitglieder' => (string) count($a['mitglieder']), 'Stand' => wp_date('d.m.Y', strtotime($stand['am'])), 'Rückfragen an' => $u->name],
                'anhaenge' => [$pfad],
            ]);
            if ($ok) {
                $an[] = $al->name;
                $n++;
            } else {
                $fehler++;
            }
        }
        @unlink($pfad);
        if ($an) {
            $gesendet[($art === 'gekuendigt' ? 'g' : '') . $id] = ['am' => current_time('mysql', true), 'an' => implode(', ', $an), 'stand' => $stand['am']];
        }
    }
    update_option('tsvp_abtl_gesendet', $gesendet, false);
    tsvp_redirect($zurueck + ['tsvp_msg' => $fehler ? 'abtl_fehler' : 'abtl_gesendet', 'n' => $n]);
}

/** Mitgliederlisten im Reiter „Bestandsdaten“. */
function tsvp_abtl_box($u)
{
    $stand = get_option('tsvp_mitglieder_stand');
    if (!$stand) {
        return;
    }
    $art = tsvp_abtl_art(sanitize_key($_GET['art'] ?? ''));
    $daten = tsvp_abtl_daten($art);
    $gesendet = (array) get_option('tsvp_abtl_gesendet', []);
    $gkey = $art === 'gekuendigt' ? 'g' : '';
    ?>
    <section class="tsvp-card tsvp-abtl">
        <h3>Mitgliederlisten für die Abteilungen</h3>
        <p class="tsvp-small tsvp-muted">Aus der Mitgliederliste vom <?php echo esc_html(wp_date('d.m.Y', strtotime($stand['am']))); ?>, aufgeteilt nach „Ebene 1“. Wer in mehreren Abteilungen ist, steht in jeder Liste. Jede Abteilungsleitung bekommt nur die Liste ihrer Abteilung als PDF, sortiert nach Vorname. Mitglieder ohne Abteilung stehen am Ende jeder Liste zur Klärung<?php echo $daten['ohne'] ? ' (zurzeit ' . (int) count($daten['ohne']) . ')' : ''; ?>.</p>
        <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>" class="tsvp-abtl__art">
            <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
            <input type="hidden" name="bereich" value="bestandsdaten">
            <label>Welche Mitglieder?<select name="art" onchange="this.form.submit()">
                <?php foreach (tsvp_abtl_arten() as $k => $a) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($art, $k); ?>><?php echo esc_html($a['label']); ?></option><?php endforeach; ?>
            </select></label>
            <noscript><button class="tsvp-btn tsvp-btn--sm">Anzeigen</button></noscript>
        </form>
        <form method="post" id="tsvp-abtl-senden">
            <?php tsvp_form_fields('abtl_listen'); ?><input type="hidden" name="was" value="senden"><input type="hidden" name="art" value="<?php echo esc_attr($art); ?>">
        </form>
        <div class="tsvp-tablewrap">
        <table class="tsvp-table tsvp-abtl__tab">
            <thead><tr><th class="tsvp-abtl__wahl"><input type="checkbox" data-abtl-alle aria-label="Alle auswählen" checked></th><th>Abteilung</th><th><?php echo $art === 'gekuendigt' ? 'Gekündigt' : 'Mitglieder'; ?></th><th>Abteilungsleitung</th><th>Zuletzt geschickt</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($daten['abt'] as $id => $a) :
                $kann = $a['mitglieder'] && $a['al'];
                $g = $gesendet[$gkey . $id] ?? null; ?>
                <tr>
                    <td class="tsvp-abtl__wahl"><?php if ($kann) : ?><input type="checkbox" name="abt[]" value="<?php echo (int) $id; ?>" form="tsvp-abtl-senden" data-abtl-wahl checked aria-label="<?php echo esc_attr($a['name']); ?> auswählen"><?php endif; ?></td>
                    <td data-label="Abteilung"><strong><?php echo esc_html($a['name']); ?></strong></td>
                    <td data-label="<?php echo $art === 'gekuendigt' ? 'Gekündigt' : 'Mitglieder'; ?>"><?php echo (int) count($a['mitglieder']); ?></td>
                    <td data-label="Abteilungsleitung"><?php echo $a['al'] ? esc_html(implode(', ', wp_list_pluck($a['al'], 'name'))) : '<span class="tsvp-muted">keine hinterlegt</span>'; ?></td>
                    <td data-label="Zuletzt geschickt"><?php echo $g ? esc_html(tsvp_datum_utc($g['am'], 'd.m.Y')) . ($g['stand'] !== $stand['am'] ? ' <span class="tsvp-muted">(ältere Liste)</span>' : '') : '<span class="tsvp-muted">–</span>'; ?></td>
                    <td class="tsvp-abtl__dl"><?php if ($a['mitglieder']) : ?><form method="post" target="_blank"><?php tsvp_form_fields('abtl_listen'); ?><input type="hidden" name="was" value="download"><input type="hidden" name="art" value="<?php echo esc_attr($art); ?>"><input type="hidden" name="abt" value="<?php echo (int) $id; ?>"><button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm">PDF</button></form><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr class="tsvp-abtl__summe"><td class="tsvp-abtl__wahl"></td><td data-label="Summe"><strong>Summe</strong></td><td data-label="Summe"><strong><?php echo (int) $daten['zahlen']['listen']; ?></strong></td><td colspan="3" class="tsvp-muted">Einträge in allen Listen zusammen</td></tr></tfoot>
        </table>
        </div>
        <?php $z = $daten['zahlen']; ?>
        <?php $vt = $z['verteilung'];
        ksort($vt); ?>
        <div class="tsvp-tablewrap tsvp-abtl__rechnung">
        <table class="tsvp-table">
            <thead><tr><th>Zusammensetzung</th><th class="tsvp-zahl">Personen</th><th class="tsvp-zahl">Einträge</th></tr></thead>
            <tbody>
            <?php foreach ($vt as $anz => $pers) : ?>
                <tr><td>In <?php echo (int) $anz; ?> Abteilung<?php echo $anz > 1 ? 'en' : ''; ?></td><td class="tsvp-zahl"><?php echo (int) $pers; ?></td><td class="tsvp-zahl"><?php echo $anz > 1 ? '<span class="tsvp-muted">' . (int) $pers . ' × ' . (int) $anz . ' =</span> ' : ''; ?><?php echo (int) ($pers * $anz); ?></td></tr>
            <?php endforeach; ?>
            <?php if ($daten['ohne']) : ?>
                <tr><td>Ohne Abteilung <small class="tsvp-muted">(stehen zur Klärung in jeder Liste, zählen nicht mit)</small></td><td class="tsvp-zahl"><?php echo (int) count($daten['ohne']); ?></td><td class="tsvp-zahl">0</td></tr>
            <?php endif; ?>
            <?php if ($z['nicht']) : ?>
                <tr><td>Nicht zugeordnet <small class="tsvp-muted">(Abteilung gibt es im Portal nicht)</small></td><td class="tsvp-zahl"><?php echo (int) $z['nicht']; ?></td><td class="tsvp-zahl">0</td></tr>
            <?php endif; ?>
            </tbody>
            <tfoot><tr><td><strong>Gesamt</strong></td><td class="tsvp-zahl"><strong><?php echo (int) $z['gesamt']; ?></strong></td><td class="tsvp-zahl"><strong><?php echo (int) $z['listen']; ?></strong></td></tr></tfoot>
        </table>
        </div>
        <p class="tsvp-small tsvp-muted">„Personen“ ergibt die Zahl der Mitglieder, „Einträge“ die Summe aller Listen. Der Unterschied kommt daher, dass jemand in zwei oder drei Abteilungen auch in zwei oder drei Listen steht.</p>
        <?php
        $namen = $daten['fehlt'] + array_fill_keys(array_keys($daten['zugeordnet']), 0);
        if ($namen) :
            ksort($namen); ?>
            <form method="post" class="tsvp-abtl__zu">
                <?php tsvp_form_fields('abtl_listen'); ?><input type="hidden" name="was" value="zuordnung">
                <p class="tsvp-small"><strong>Namen aus MeinVerein zuordnen</strong><br><span class="tsvp-muted">Heißt eine Abteilung in MeinVerein anders als im Portal, wähle hier die passende Abteilung aus.</span></p>
                <?php foreach ($namen as $n => $anz) :
                    $ist = $daten['zugeordnet'][$n] ?? 0; ?>
                    <label class="tsvp-abtl__zuzeile"><span><?php echo esc_html($n); ?><?php echo $anz ? ' <small class="tsvp-muted">(' . (int) $anz . ' nicht zugeordnet)</small>' : ''; ?></span>
                        <select name="zu[<?php echo esc_attr($n); ?>]">
                            <option value="0"<?php selected($ist, 0); ?>>– nicht zuordnen –</option>
                            <?php foreach ($daten['alle'] as $id => $name) : ?><option value="<?php echo (int) $id; ?>"<?php selected($ist, (int) $id); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
                        </select></label>
                <?php endforeach; ?>
                <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm">Zuordnung speichern</button></div>
            </form>
        <?php endif; ?>
        <div class="tsvp-actions">
            <button class="tsvp-btn tsvp-btn--primary" form="tsvp-abtl-senden" data-abtl-senden data-confirm="<?php echo esc_attr(($art === 'gekuendigt' ? 'Listen der gekündigten Mitglieder' : 'Listen der aktiven Mitglieder') . ' jetzt an die Abteilungsleitungen der ausgewählten Abteilungen schicken?'); ?>">An Abteilungsleitungen senden</button>
        </div>
    </section>
    <?php
}

/** Reiter „Bestandsdaten“: Mitgliederlisten aus der hochgeladenen MeinVerein-Liste. */
function tsvp_view_bestandsdaten($u)
{
    if (!tsvp_darf_bescheinigungen($u)) {
        tsvp_empty('Kein Zugriff', 'Die Bestandsdaten sieht nur der Vorstand.');
        return;
    }
    $stand = get_option('tsvp_mitglieder_stand');
    ?>
    <div class="tsvp-pagehead"><div><h2>Bestandsdaten</h2>
        <p class="tsvp-muted"><?php echo $stand ? (int) $stand['anzahl'] . ' Mitglieder · Stand ' . esc_html(wp_date('d.m.Y', strtotime($stand['am']))) : 'Noch keine Mitgliederliste hochgeladen'; ?></p></div></div>
    <?php if (!$stand) : ?>
        <div class="tsvp-card"><p class="tsvp-muted" style="margin:0">Bitte zuerst unter <a href="<?php echo esc_url(tsvp_link(['bereich' => 'bescheinigungen'])); ?>#tsvp-besch-einst">Bescheinigungen → Einstellungen</a> die aktuelle Mitgliederliste aus MeinVerein hochladen.</p></div>
    <?php else :
        tsvp_abtl_box($u);
        tsvp_jubi_box($u);
    endif;
}
