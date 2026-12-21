<?php
/**
 * Vereinsjubiläen und runde Geburtstage – aus der hochgeladenen MeinVerein-Liste,
 * je Abteilung als Liste/PDF, auf Wunsch an die Abteilungsleitungen.
 * Es wird nichts zusätzlich gespeichert: Die Liste verschwindet mit der Mitgliederliste.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Vereinsjubiläen (Jahre Mitgliedschaft). */
function tsvp_jubi_jahre()
{
    return [30, 40, 50, 60, 70];
}

/** Runde Geburtstage ab 40. */
function tsvp_jubi_geburtstag_rund($alter)
{
    return $alter >= 40 && $alter % 10 === 0;
}

function tsvp_jubi_was($v)
{
    return in_array($v, ['jub', 'geb'], true) ? $v : 'beide';
}

/** Tag im Jahr $jahr zum Monat/Tag von $datum (29.02. → 28.02. in Nicht-Schaltjahren). */
function tsvp_jubi_tag($jahr, $datum)
{
    $md = substr($datum, 5, 5);
    if ($md === '02-29' && !checkdate(2, 29, $jahr)) {
        $md = '02-28';
    }
    return sprintf('%04d-%s', $jahr, $md);
}

/**
 * Anlässe im Jahr $jahr.
 * Liefert ['abt' => [id => ['name', 'al', 'anlaesse' => [...]]], 'alle' => [...], 'ohne_eintritt' => n, 'ohne_abt' => [...]].
 * Ein Anlass: ['datum', 'm' (Mitglied), 'art' (jub|geb), 'zahl', 'abteilungen' (Namen)].
 */
function tsvp_jubi_daten_jahr($jahr, $was = 'beide')
{
    $aktiv = tsvp_abtl_daten('aktiv');
    $gek   = tsvp_abtl_daten('gekuendigt');
    $abt = [];
    $namen_von = [];   // Mitglied-ID → Abteilungsnamen
    $mitglieder = [];
    foreach ([$aktiv, $gek] as $d) {
        foreach ($d['abt'] as $id => $a) {
            if (!isset($abt[$id])) {
                $abt[$id] = ['name' => $a['name'], 'al' => $a['al'], 'anlaesse' => []];
            }
            foreach ($a['mitglieder'] as $mid => $m) {
                $mitglieder[$mid] = $m;
                $namen_von[$mid][$a['name']] = $a['name'];
            }
        }
        foreach ($d['ohne'] as $mid => $m) {
            $mitglieder[$mid] = $m;
        }
    }
    $ohne_eintritt = 0;
    $anlaesse = [];   // Mitglied-ID → Anlässe
    foreach ($mitglieder as $mid => $m) {
        $liste = [];
        if ($was !== 'jub' && !empty($m->geburtstag)) {
            $alter = $jahr - (int) substr($m->geburtstag, 0, 4);
            if (tsvp_jubi_geburtstag_rund($alter)) {
                $liste[] = ['datum' => tsvp_jubi_tag($jahr, $m->geburtstag), 'art' => 'geb', 'zahl' => $alter];
            }
        }
        if ($was !== 'geb') {
            if (empty($m->eintritt)) {
                $ohne_eintritt++;
            } else {
                $jahre = $jahr - (int) substr($m->eintritt, 0, 4);
                if (in_array($jahre, tsvp_jubi_jahre(), true)) {
                    $liste[] = ['datum' => tsvp_jubi_tag($jahr, $m->eintritt), 'art' => 'jub', 'zahl' => $jahre];
                }
            }
        }
        foreach ($liste as $x) {
            // Wer vor dem Tag austritt, feiert nicht mehr bei uns
            if (!empty($m->mitglied_bis) && $m->mitglied_bis < $x['datum']) {
                continue;
            }
            $x['m'] = $m;
            $x['abteilungen'] = array_values($namen_von[$mid] ?? []);
            $anlaesse[$mid][] = $x;
        }
    }
    $sort = function ($a, $b) {
        return [$a['datum'], $a['m']->vorname, $a['m']->nachname] <=> [$b['datum'], $b['m']->vorname, $b['m']->nachname];
    };
    $alle = [];
    $ohne_abt = [];
    foreach ($anlaesse as $mid => $liste) {
        foreach ($liste as $x) {
            $alle[] = $x;
            if (!$x['abteilungen']) {
                $ohne_abt[] = $x;
            }
        }
    }
    foreach ([$aktiv, $gek] as $d) {
        foreach ($d['abt'] as $id => $a) {
            foreach ($a['mitglieder'] as $mid => $m) {
                foreach ($anlaesse[$mid] ?? [] as $x) {
                    $abt[$id]['anlaesse'][$mid . $x['art']] = $x;
                }
            }
        }
    }
    foreach ($abt as $id => $a) {
        $abt[$id]['anlaesse'] = array_values($a['anlaesse']);
        usort($abt[$id]['anlaesse'], $sort);
    }
    uasort($abt, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
    usort($alle, $sort);
    usort($ohne_abt, $sort);
    return ['abt' => $abt, 'alle' => $alle, 'ohne_abt' => $ohne_abt, 'ohne_eintritt' => $ohne_eintritt, 'mitglieder' => count($mitglieder)];
}

/** Zeitraum aus der Auswahl: 'heute' (nächste 12 Monate ab heute, Standard) oder ein ganzes Jahr (dieses/nächstes). */
function tsvp_jubi_zeitraum($v)
{
    $heute = (int) wp_date('Y', time());
    $v = is_string($v) ? trim($v) : $v;
    if ((string) $v === (string) $heute || (string) $v === (string) ($heute + 1)) {
        return (int) $v;
    }
    return 'heute';
}

function tsvp_jubi_zeitraum_text($z)
{
    return $z === 'heute' ? 'ab ' . wp_date('d.m.Y', time()) : (string) $z;
}

/** Anlässe im Zeitraum (siehe tsvp_jubi_daten_jahr). */
function tsvp_jubi_daten($z, $was = 'beide')
{
    if ($z !== 'heute') {
        return tsvp_jubi_daten_jahr((int) $z, $was);
    }
    $von = wp_date('Y-m-d', time());
    $bis = wp_date('Y-m-d', strtotime('+1 year -1 day', time()));
    $j = (int) substr($von, 0, 4);
    $a = tsvp_jubi_daten_jahr($j, $was);
    $b = tsvp_jubi_daten_jahr($j + 1, $was);
    $im = function ($x) use ($von, $bis) { return $x['datum'] >= $von && $x['datum'] <= $bis; };
    $d = $a;
    $d['alle'] = array_values(array_filter(array_merge($a['alle'], $b['alle']), $im));
    $d['ohne_abt'] = array_values(array_filter(array_merge($a['ohne_abt'], $b['ohne_abt']), $im));
    foreach ($d['abt'] as $id => $x) {
        $d['abt'][$id]['anlaesse'] = array_values(array_filter(array_merge($x['anlaesse'], $b['abt'][$id]['anlaesse'] ?? []), $im));
    }
    return $d;
}

function tsvp_jubi_anlass_text($x)
{
    return $x['art'] === 'geb' ? $x['zahl'] . '. Geburtstag' : $x['zahl'] . ' Jahre im Verein';
}

function tsvp_jubi_datum_text($datum)
{
    $wt = ['So.', 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.'][(int) date('w', strtotime($datum . ' 12:00:00'))];
    return $wt . ' ' . date('d.m.', strtotime($datum . ' 12:00:00'));
}

function tsvp_jubi_was_text($was)
{
    return ['beide' => 'Jubiläen & runde Geburtstage', 'jub' => 'Vereinsjubiläen', 'geb' => 'Runde Geburtstage'][$was];
}

function tsvp_jubi_dateiname($name, $jahr, $was)
{
    $jahr = $jahr === 'heute' ? 'ab_' . wp_date('Y-m-d', time()) : $jahr;
    $art = ['beide' => 'Jubilaeen_Geburtstage', 'jub' => 'Vereinsjubilaeen', 'geb' => 'Runde_Geburtstage'][$was];
    return sanitize_file_name($art . '_' . $jahr . '_' . remove_accents(str_replace(['ß', ' '], ['ss', '_'], $name)) . '.pdf');
}

/** PDF (Hochformat) der Anlässe; liefert den Pfad. */
function tsvp_jubi_pdf($name, $anlaesse, $jahr, $was, $mit_abt = false)
{
    require_once TSVP_DIR . 'lib/fpdf/fpdf.php';
    $stand = get_option('tsvp_mitglieder_stand');
    $standtxt = wp_date('d.m.Y', $stand ? strtotime($stand['am']) : time());
    $zt = tsvp_jubi_zeitraum_text($jahr);
    $titel = tsvp_jubi_was_text($was) . ' ' . $zt . ' · ' . $name;
    $pdf = new class('P', 'mm', 'A4') extends FPDF {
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
    $pdf->kopf = tsvp_pdf_t('TSV Much 1913 e.V. · ' . $titel . ' · Stand ' . $standtxt . ' · Vertraulich');
    $pdf->AliasNbPages();
    $pdf->SetMargins(12, 12, 12);
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->AddPage();
    $pdf->Image(TSVP_DIR . 'assets/bescheinigung/logo.png', 178, 10, 19);
    $pdf->SetFont('Helvetica', 'B', 15);
    $pdf->SetTextColor(29, 63, 124);
    $pdf->Cell(160, 8, tsvp_pdf_t(tsvp_jubi_was_text($was) . ' ' . $zt), 0, 1);
    $pdf->SetFont('Helvetica', '', 10.5);
    $pdf->SetTextColor(60, 60, 60);
    $pdf->Cell(160, 6, tsvp_pdf_t($name), 0, 1);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(110, 110, 110);
    $pdf->Cell(160, 5, tsvp_pdf_t('Aus der Mitgliederliste vom ' . $standtxt . ' · ' . count($anlaesse) . ' Anlässe · nach Datum sortiert'), 0, 1);
    $pdf->SetY(40);

    $sp = $mit_abt ? [['Datum', 24], ['Name', 58], ['Anlass', 40], ['Abteilung', 64]] : [['Datum', 26], ['Name', 70], ['Anlass', 46], ['Geboren / Mitglied seit', 44]];
    $kopfzeile = function () use ($pdf, $sp) {
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->SetFillColor(29, 63, 124);
        $pdf->SetTextColor(255, 255, 255);
        foreach ($sp as $s) {
            $pdf->Cell($s[1], 6.5, tsvp_pdf_t($s[0]), 0, 0, 'L', true);
        }
        $pdf->Ln();
        $pdf->SetTextColor(0, 0, 0);
    };
    if (!$anlaesse) {
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Cell(0, 8, tsvp_pdf_t('Keine Anlässe ' . ($jahr === 'heute' ? 'in den nächsten 12 Monaten' : 'in ' . $jahr) . '.'), 0, 1);
    }
    $monat = '';
    $monate = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    $i = 0;
    foreach ($anlaesse as $x) {
        $mn = substr($x['datum'], 0, 7);
        $kopf_noetig = $monat === '';
        if ($pdf->GetY() > ($monat !== $mn ? 255 : 268)) {
            $pdf->AddPage();
            $kopf_noetig = true;
        }
        if ($kopf_noetig) {
            $kopfzeile();
        }
        if ($monat !== $mn) {
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->SetFillColor(222, 231, 245);
            $pdf->SetTextColor(29, 63, 124);
            $pdf->Cell(array_sum(array_column($sp, 1)), 6, tsvp_pdf_t($monate[(int) substr($mn, 5, 2)] . ($jahr === 'heute' ? ' ' . substr($mn, 0, 4) : '')), 0, 1, 'L', true);
            $pdf->SetTextColor(0, 0, 0);
            $monat = $mn;
            $i = 0;
        }
        $pdf->SetFont('Helvetica', '', 8.8);
        $pdf->SetFillColor(238, 243, 250);
        $m = $x['m'];
        $herkunft = $x['art'] === 'geb'
            ? 'geb. ' . wp_date('d.m.Y', strtotime($m->geburtstag . ' 12:00:00'))
            : 'seit ' . wp_date('d.m.Y', strtotime($m->eintritt . ' 12:00:00'));
        $werte = [tsvp_jubi_datum_text($x['datum']), trim($m->vorname . ' ' . $m->nachname), tsvp_jubi_anlass_text($x), $mit_abt ? (implode(', ', $x['abteilungen']) ?: 'ohne Abteilung') : $herkunft];
        foreach ($sp as $k => $s) {
            $t = tsvp_pdf_t((string) $werte[$k]);
            while ($t !== '' && $pdf->GetStringWidth($t) > $s[1] - 2) {
                $t = substr($t, 0, -1);
            }
            $pdf->SetFont('Helvetica', $k === 2 ? 'B' : '', 8.8);
            $pdf->Cell($s[1], 6, $t, 0, 0, 'L', $i % 2 === 1);
        }
        $pdf->Ln();
        $i++;
    }
    $pfad = trailingslashit(get_temp_dir()) . tsvp_jubi_dateiname($name, $jahr, $was);
    file_put_contents($pfad, $pdf->Output('S'));
    return $pfad;
}

/** PDF herunterladen bzw. an die Abteilungsleitungen senden (über die Aktion abtl_listen). */
function tsvp_jubi_aktion($u)
{
    $jahr = tsvp_jubi_zeitraum(tsvp_post('jahr'));
    $was = tsvp_jubi_was(tsvp_post('jwas'));
    $zurueck = ['bereich' => 'bestandsdaten', 'jahr' => $jahr, 'jwas' => $was, 'jabt' => tsvp_post('jabt')];
    $d = tsvp_jubi_daten($jahr, $was);
    if (tsvp_post('was') === 'jubi_brief') {
        $anrede = isset(tsvp_jubi_anreden()[tsvp_post('anrede')]) ? tsvp_post('anrede') : 'hallo';
        $id = tsvp_post('jabt');
        $liste = ($id !== 'alle' && $id !== '' && isset($d['abt'][(int) $id])) ? $d['abt'][(int) $id]['anlaesse'] : $d['alle'];
        $schluessel = sanitize_text_field((string) tsvp_post('anlass'));   // „<Mitglied-ID>-<geb|jub>“ oder leer = alle
        $briefe = [];
        foreach ($liste as $x) {
            if ($schluessel === '' || $schluessel === $x['m']->id . '-' . $x['art']) {
                $briefe[] = [$x, $anrede];
            }
        }
        if (!$briefe) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'abtl_leer']);
        }
        $name = count($briefe) === 1
            ? 'Glueckwunsch_' . remove_accents(str_replace(['ß', ' '], ['ss', '_'], trim($briefe[0][0]['m']->vorname . ' ' . $briefe[0][0]['m']->nachname))) . '.pdf'
            : 'Glueckwunschbriefe_' . ($jahr === 'heute' ? 'ab_' . wp_date('Y-m-d', time()) : $jahr) . '.pdf';
        tsvp_besch_senden(tsvp_jubi_brief_pdf($briefe), sanitize_file_name($name), 'application/pdf', false, true);
    }
    if (tsvp_post('was') === 'jubi_pdf') {
        $id = tsvp_post('jabt');
        if ($id === 'alle' || $id === '') {
            $pfad = tsvp_jubi_pdf('Alle Abteilungen', $d['alle'], $jahr, $was, true);
            $datei = tsvp_jubi_dateiname('Alle', $jahr, $was);
        } elseif (isset($d['abt'][(int) $id])) {
            $a = $d['abt'][(int) $id];
            $pfad = tsvp_jubi_pdf($a['name'], $a['anlaesse'], $jahr, $was);
            $datei = tsvp_jubi_dateiname($a['name'], $jahr, $was);
        } else {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'abtl_leer']);
        }
        $inhalt = file_get_contents($pfad);
        @unlink($pfad);
        tsvp_besch_senden($inhalt, $datei, 'application/pdf', false, true);
    }
    // An die Abteilungsleitungen: jede bekommt nur die Anlässe ihrer Abteilung
    $stand = get_option('tsvp_mitglieder_stand');
    $gesendet = (array) get_option('tsvp_jubi_gesendet', []);
    $n = 0;
    $fehler = 0;
    $titel = tsvp_jubi_was_text($was) . ' ' . tsvp_jubi_zeitraum_text($jahr);
    foreach ($d['abt'] as $id => $a) {
        if (!$a['anlaesse'] || !$a['al']) {
            continue;
        }
        $pfad = tsvp_jubi_pdf($a['name'], $a['anlaesse'], $jahr, $was);
        $an = [];
        foreach ($a['al'] as $al) {
            if (!is_email($al->email)) {
                continue;
            }
            $ok = tsvp_mail($al->email, $titel . ' – ' . $a['name'], [
                'titel'    => $titel . ' – ' . $a['name'],
                'name'     => strtok($al->name, ' '),
                'text'     => [
                    'anbei bekommst du die Liste der ' . ($was === 'geb' ? 'runden Geburtstage' : ($was === 'jub' ? 'Vereinsjubiläen' : 'Vereinsjubiläen und runden Geburtstage')) . ' ' . ($jahr === 'heute' ? 'der nächsten 12 Monate' : $jahr) . ' in deiner Abteilung als PDF, nach Datum sortiert. So kannst du rechtzeitig gratulieren.',
                    'Bitte behandle die Liste vertraulich und gib sie nicht weiter.',
                ],
                'fakten'   => ['Abteilung' => $a['name'], 'Anlässe' => (string) count($a['anlaesse']), 'Stand' => wp_date('d.m.Y', strtotime($stand['am'])), 'Rückfragen an' => $u->name],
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
            $gesendet[$jahr . $was . $id] = ['am' => current_time('mysql', true), 'an' => implode(', ', $an)];
        }
    }
    update_option('tsvp_jubi_gesendet', $gesendet, false);
    tsvp_redirect($zurueck + ['tsvp_msg' => $fehler ? 'abtl_fehler' : ($n ? 'jubi_gesendet' : 'jubi_keine'), 'n' => $n]);
}

/** Karte im Reiter „Bestandsdaten“. */
function tsvp_jubi_box($u)
{
    $heute = (int) wp_date('Y', time());
    $jahr = tsvp_jubi_zeitraum(sanitize_text_field(wp_unslash($_GET['jahr'] ?? 'heute')));
    $was = tsvp_jubi_was(sanitize_key($_GET['jwas'] ?? ''));
    $d = tsvp_jubi_daten($jahr, $was);
    $jabt = sanitize_key($_GET['jabt'] ?? 'alle');
    $eine = $jabt !== 'alle' && isset($d['abt'][(int) $jabt]) ? (int) $jabt : 0;
    $liste = $eine ? $d['abt'][$eine]['anlaesse'] : $d['alle'];
    $gesendet = (array) get_option('tsvp_jubi_gesendet', []);
    $mit_al = array_filter($d['abt'], function ($a) { return $a['anlaesse'] && $a['al']; });
    $monate = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    $felder = function ($extra = '') use ($jahr, $was, $jabt) {
        tsvp_form_fields('abtl_listen');
        echo '<input type="hidden" name="jahr" value="' . esc_attr((string) $jahr) . '"><input type="hidden" name="jwas" value="' . esc_attr($was) . '"><input type="hidden" name="jabt" value="' . esc_attr($jabt) . '">' . $extra;
    };
    ?>
    <section class="tsvp-card tsvp-abtl tsvp-jubi" id="tsvp-jubi">
        <h3>Jubiläen &amp; runde Geburtstage</h3>
        <p class="tsvp-small tsvp-muted">Vereinsjubiläen nach <?php echo esc_html(implode(', ', tsvp_jubi_jahre())); ?> Jahren (aus dem Eintrittsdatum) und runde Geburtstage ab 40. Wer vorher austritt, steht nicht auf der Liste.</p>
        <form method="get" action="<?php echo esc_url(tsvp_page_url()); ?>#tsvp-jubi" class="tsvp-jubi__filter">
            <?php if (!get_option('permalink_structure')) : ?><input type="hidden" name="page_id" value="<?php echo (int) get_option('tsvp_page_id'); ?>"><?php endif; ?>
            <input type="hidden" name="bereich" value="bestandsdaten">
            <label>Zeitraum<select name="jahr" onchange="this.form.submit()">
                <option value="heute"<?php selected($jahr, 'heute'); ?>>Ab heute (12 Monate)</option>
                <?php foreach ([$heute, $heute + 1] as $j) : ?><option value="<?php echo (int) $j; ?>"<?php selected($jahr, $j); ?>>Ganzes Jahr <?php echo (int) $j; ?></option><?php endforeach; ?>
            </select></label>
            <label>Abteilung<select name="jabt" onchange="this.form.submit()">
                <option value="alle"<?php selected($eine, 0); ?>>Alle Abteilungen</option>
                <?php foreach ($d['abt'] as $id => $a) : ?><option value="<?php echo (int) $id; ?>"<?php selected($eine, (int) $id); ?>><?php echo esc_html($a['name'] . ' (' . count($a['anlaesse']) . ')'); ?></option><?php endforeach; ?>
            </select></label>
            <label>Was<select name="jwas" onchange="this.form.submit()">
                <?php foreach (['beide' => 'Beides', 'jub' => 'Nur Vereinsjubiläen', 'geb' => 'Nur runde Geburtstage'] as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"<?php selected($was, $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
            </select></label>
            <noscript><button class="tsvp-btn tsvp-btn--sm">Anzeigen</button></noscript>
        </form>
        <?php if ($was !== 'geb' && $d['ohne_eintritt']) : ?>
            <div class="tsvp-notice tsvp-notice--warn"><?php echo $d['ohne_eintritt'] === $d['mitglieder'] ? 'In der Mitgliederliste fehlt das Eintrittsdatum – Vereinsjubiläen können nicht berechnet werden. Bitte die Liste aus MeinVerein mit der Spalte „Eintritt“ neu hochladen.' : ($d['ohne_eintritt'] === 1 ? 'Bei 1 Mitglied fehlt das Eintrittsdatum – sein Vereinsjubiläum fehlt in der Liste.' : 'Bei ' . (int) $d['ohne_eintritt'] . ' Mitgliedern fehlt das Eintrittsdatum – deren Vereinsjubiläum fehlt in der Liste.'); ?></div>
        <?php endif; ?>
        <?php if (!$liste) : ?>
            <p class="tsvp-muted">Keine Anlässe <?php echo esc_html($jahr === 'heute' ? 'in den nächsten 12 Monaten' : 'in ' . $jahr); ?><?php echo $eine ? ' in dieser Abteilung' : ''; ?>.</p>
        <?php else : ?>
            <div class="tsvp-tablewrap">
            <table class="tsvp-table tsvp-jubi__tab">
                <thead><tr><th>Datum</th><th>Name</th><th>Anlass</th><th class="tsvp-jubi__briefkopf">Brief</th></tr></thead>
                <tbody>
                <?php $mon = '';
                foreach ($liste as $x) :
                    $mn = (int) substr($x['datum'], 5, 2);
                    $m = $x['m'];
                    if (substr($x['datum'], 0, 7) !== $mon) : $mon = substr($x['datum'], 0, 7); ?>
                        <tr class="tsvp-jubi__monat"><td colspan="4"><?php echo esc_html($monate[$mn] . ($jahr === 'heute' ? ' ' . substr($x['datum'], 0, 4) : '')); ?></td></tr>
                    <?php endif; ?>
                    <tr>
                        <td data-label="Datum"><?php echo esc_html(tsvp_jubi_datum_text($x['datum'])); ?></td>
                        <td data-label="Name"><?php echo esc_html(trim($m->vorname . ' ' . $m->nachname)); ?>
                            <span class="tsvp-jubi__zusatz"><?php
                            if ($eine) {
                                echo esc_html($x['art'] === 'geb' ? 'geb. ' . wp_date('d.m.Y', strtotime($m->geburtstag . ' 12:00:00')) : 'seit ' . wp_date('d.m.Y', strtotime($m->eintritt . ' 12:00:00')));
                            } else {
                                echo esc_html($x['abteilungen'] ? implode(', ', $x['abteilungen']) : 'ohne Abteilung');
                            } ?></span></td>
                        <td data-label="Anlass"><span class="tsvp-jubi__anlass tsvp-jubi__anlass--<?php echo esc_attr($x['art']); ?>"><?php echo esc_html(tsvp_jubi_anlass_text($x)); ?></span></td>
                        <td class="tsvp-jubi__brief" data-label="Brief"><form method="post" target="_blank" class="tsvp-jubi__briefform"><?php $felder('<input type="hidden" name="was" value="jubi_brief"><input type="hidden" name="anlass" value="' . esc_attr($m->id . '-' . $x['art']) . '">'); ?>
                            <select name="anrede" aria-label="Anrede für <?php echo esc_attr($m->vorname); ?>"><?php foreach (tsvp_jubi_anreden() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($l); ?></option><?php endforeach; ?></select>
                            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" title="<?php echo esc_attr(trim((string) ($m->strasse ?? '')) === '' ? 'Keine Anschrift in der Mitgliederliste' : 'Brief auf Geschäftspapier für den Fensterumschlag'); ?>">Brief</button></form></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="4"><strong><?php echo (int) count($liste); ?> Anlässe</strong>
                    <span class="tsvp-muted">· <?php echo (int) count(array_filter($liste, function ($x) { return $x['art'] === 'jub'; })); ?> Vereinsjubiläen · <?php echo (int) count(array_filter($liste, function ($x) { return $x['art'] === 'geb'; })); ?> runde Geburtstage</span></td></tr></tfoot>
            </table>
            </div>
        <?php endif; ?>
        <div class="tsvp-actions tsvp-jubi__aktionen">
            <?php if ($liste) : ?>
                <form method="post" target="_blank" class="tsvp-jubi__briefform"><?php $felder('<input type="hidden" name="was" value="jubi_brief">'); ?>
                    <select name="anrede" aria-label="Anrede für alle Briefe"><?php foreach (tsvp_jubi_anreden() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($l); ?></option><?php endforeach; ?></select>
                    <button class="tsvp-btn tsvp-btn--ghost">Alle <?php echo (int) count($liste); ?> Briefe</button></form>
                <form method="post" target="_blank"><?php $felder('<input type="hidden" name="was" value="jubi_pdf">'); ?><button class="tsvp-btn tsvp-btn--ghost">Liste <?php echo $eine ? esc_html($d['abt'][$eine]['name']) : 'alle Abteilungen'; ?> (PDF)</button></form>
            <?php endif; ?>
            <?php if ($mit_al) : ?>
                <form method="post"><?php $felder('<input type="hidden" name="was" value="jubi_senden">'); ?>
                    <button class="tsvp-btn tsvp-btn--primary" data-confirm="<?php echo esc_attr(tsvp_jubi_was_text($was) . ' ' . tsvp_jubi_zeitraum_text($jahr) . ' jetzt an ' . count($mit_al) . ' Abteilungsleitung' . (count($mit_al) > 1 ? 'en' : '') . ' schicken? Jede bekommt nur ihre Abteilung.'); ?>">An Abteilungsleitungen senden</button></form>
            <?php endif; ?>
        </div>
        <?php $zuletzt = array_filter(array_map(function ($id) use ($gesendet, $jahr, $was) { return $gesendet[$jahr . $was . $id] ?? null; }, array_keys($d['abt'])));
        if ($zuletzt) :
            $letzt = max(array_column($zuletzt, 'am')); ?>
            <p class="tsvp-small tsvp-muted">Zuletzt verschickt am <?php echo esc_html(tsvp_datum_utc($letzt, 'd.m.Y')); ?> an <?php echo (int) count($zuletzt); ?> Abteilung<?php echo count($zuletzt) > 1 ? 'en' : ''; ?>.</p>
        <?php endif; ?>
    </section>
    <?php
}

/* ------------------------------------------------------------------ */
/* Glückwunschbrief auf dem Vereins-Briefbogen (für den Fensterumschlag) */
/* ------------------------------------------------------------------ */

/** Anrede-Wahl für den Brief. */
function tsvp_jubi_anreden()
{
    return ['hallo' => 'Hallo', 'liebe' => 'Liebe', 'lieber' => 'Lieber'];
}

/** Brieftext zu einem Anlass. */
function tsvp_jubi_brief_text($x, $anrede = 'hallo')
{
    $m = $x['m'];
    $monate = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    $tag = (int) substr($x['datum'], 8, 2) . '. ' . $monate[(int) substr($x['datum'], 5, 2)] . ' ' . substr($x['datum'], 0, 4);
    $gruss = ['hallo' => 'Hallo', 'liebe' => 'Liebe', 'lieber' => 'Lieber'][$anrede] ?? 'Hallo';
    $abt = $x['abteilungen'] ? implode(', ', $x['abteilungen']) : '';
    if ($x['art'] === 'geb') {
        $betreff = 'Herzlichen Glückwunsch zum ' . $x['zahl'] . '. Geburtstag';
        $text = [
            'zu deinem ' . $x['zahl'] . '. Geburtstag am ' . $tag . ' gratulieren wir dir im Namen des gesamten TSV Much 1913 e.V. ganz herzlich!',
            'Wir wünschen dir Gesundheit, Glück und viele schöne Momente – im Verein und darüber hinaus.',
        ];
        if (!empty($m->eintritt)) {
            $jahre = (int) substr($x['datum'], 0, 4) - (int) substr($m->eintritt, 0, 4);
            $text[] = $jahre >= 2
                ? 'Seit ' . substr($m->eintritt, 0, 4) . ' bist du Mitglied in unserem Verein' . ($abt !== '' ? ' (' . $abt . ')' : '') . ' – danke für deine Treue! Wir freuen uns auf viele weitere gemeinsame Jahre.'
                : 'Schön, dass du bei uns bist! Wir freuen uns auf viele gemeinsame Jahre.';
        } else {
            $text[] = 'Schön, dass du bei uns bist! Wir freuen uns auf viele weitere gemeinsame Jahre.';
        }
    } else {
        $betreff = $x['zahl'] . ' Jahre Mitgliedschaft im TSV Much 1913 e.V.';
        $text = [
            'am ' . $tag . ' bist du ' . $x['zahl'] . ' Jahre Mitglied in unserem Verein' . ($abt !== '' ? ' – zurzeit in der Abteilung ' . $abt : '') . '. Zu diesem besonderen Jubiläum gratulieren wir dir ganz herzlich!',
            'Ein Verein lebt von Menschen, die ihm über so viele Jahre die Treue halten. Dafür möchten wir dir im Namen des gesamten Vorstands von Herzen danken.',
            'Wir wünschen dir alles Gute, vor allem Gesundheit, und freuen uns auf viele weitere gemeinsame Jahre im TSV Much.',
        ];
    }
    return ['betreff' => $betreff, 'anrede' => $gruss . ' ' . $m->vorname . ',', 'text' => $text];
}

/** PDF mit einem Brief je Anlass; $briefe = [[anlass, anrede], …]. */
function tsvp_jubi_brief_pdf($briefe)
{
    if (!class_exists('FPDF')) {
        if (!defined('FPDF_FONTPATH')) {
            define('FPDF_FONTPATH', TSVP_DIR . 'lib/fpdf/font/');
        }
        require_once TSVP_DIR . 'lib/fpdf/fpdf.php';
    }
    $fuss = tsvp_besch_fusszeile();
    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetAutoPageBreak(false);
    $pdf->SetTitle(tsvp_pdf_t('Glückwunsch TSV Much'), false);
    $pdf->SetAuthor('TSV Much 1913 e.V.');
    $pdf->SetCreator('Vereinsportal TSV Much');
    $L = 20;
    $B = 125;
    $zeile = 5.6;
    foreach ($briefe as $b) {
        list($x, $anrede) = $b;
        $m = $x['m'];
        $t = tsvp_jubi_brief_text($x, $anrede);
        $pdf->AddPage();
        tsvp_briefbogen_zeichnen($pdf, $fuss);
        // Falzmarken (DIN 5008) und Lochmarke
        $pdf->SetDrawColor(160, 160, 160);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(4, 105, 8, 105);
        $pdf->Line(4, 148.5, 9, 148.5);
        $pdf->Line(4, 210, 8, 210);
        // Anschriftfeld für Fensterumschlag DL/C6 (Form B): 20 mm links, ab 45 mm von oben
        $pdf->SetTextColor(110, 110, 110);
        $pdf->SetFont('Helvetica', '', 7);
        $pdf->SetXY($L, 47);
        $pdf->Cell(85, 4, tsvp_pdf_t('TSV Much 1913 e.V. · Oberheiden 1D · 53804 Much'));
        $pdf->SetDrawColor(180, 180, 180);
        $pdf->Line($L, 51, $L + 80, 51);
        $pdf->SetTextColor(27, 39, 51);
        $pdf->SetFont('Helvetica', '', 10.5);
        $pdf->SetXY($L, 55);
        foreach (array_filter([trim($m->vorname . ' ' . $m->nachname), (string) ($m->strasse ?? ''), trim(($m->plz ?? '') . ' ' . ($m->ort ?? ''))]) as $z) {
            $pdf->SetX($L);
            $pdf->Cell(85, 5, tsvp_pdf_t($z), 0, 1);
        }
        // Datum, Betreff, Text
        $pdf->SetXY($L, 98);
        $pdf->Cell($B, 5, tsvp_pdf_t('Much, ' . wp_date('d.m.Y', time())), 0, 1, 'R');
        $pdf->SetXY($L, 108);
        $pdf->SetFont('Helvetica', 'B', 12);
        $pdf->MultiCell($B, 6.5, tsvp_pdf_t($t['betreff']), 0, 'L');
        $pdf->Ln(7);
        $pdf->SetFont('Helvetica', '', 10.5);
        $pdf->SetX($L);
        $pdf->Cell($B, $zeile, tsvp_pdf_t($t['anrede']), 0, 1);
        $pdf->Ln(3);
        foreach ($t['text'] as $absatz) {
            $pdf->SetX($L);
            $pdf->MultiCell($B, $zeile, tsvp_pdf_t($absatz), 0, 'L');
            $pdf->Ln(3.2);
        }
        $pdf->Ln(3);
        $pdf->SetX($L);
        $pdf->Cell($B, $zeile, tsvp_pdf_t('Mit sportlichen Grüßen'), 0, 1);
        $pdf->Ln(16);   // Platz für die Unterschrift von Hand
        $pdf->SetX($L);
        $pdf->Cell($B, $zeile, 'Florian Gertz', 0, 1);
        $pdf->SetX($L);
        $pdf->Cell($B, $zeile, tsvp_pdf_t('Geschäftsführer TSV Much 1913 e.V.'), 0, 1);
    }
    return $pdf->Output('S');
}
