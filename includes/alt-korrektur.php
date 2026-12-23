<?php
/**
 * Korrekturen durch den Vorstand an Übungsleiterabrechnungen des alten Systems
 * (wartend oder archiviert). Die JSON-Datei wird unter Dateisperre geändert, Aufbau wie im alten Formular:
 * zeiten = { "<Monat>_<Tag>[_<Zeitstempel>]": {tag, von, bis, dauer} }, personal.stundensatz, fahr {abrechnen, tage, km}.
 * Jede Korrektur steht in „portal_korrekturen“ und sichtbar (auch im Ausdruck) an der Abrechnung.
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_alt_korr_monate()
{
    return ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
}

/** Formulardaten der Abrechnung (wartend: direkt in der Datei, archiviert: unter „daten“). */
function &tsvp_alt_korr_daten(array &$json, $wartet)
{
    if ($wartet) {
        return $json;
    }
    if (!isset($json['daten']) || !is_array($json['daten'])) {
        $json['daten'] = [];
    }
    return $json['daten'];
}

/** Abteilungen wie im alten Formular. */
function tsvp_alt_korr_abteilungen()
{
    return ['Badminton', 'Bogensport', 'Fußball', 'Leichtathletik', 'Reha- Koronarsport', 'Schwimmen', 'Turnen', 'Volleyball', 'Vorstand'];
}

/** Persönliche Felder des alten Formulars: Schlüssel => [Bezeichnung, Typ]. */
function tsvp_alt_korr_personal_felder()
{
    return [
        'vorname'      => ['Vorname', 'text'],
        'name'         => ['Nachname', 'text'],
        'geburtsdatum' => ['Geburtsdatum (TT.MM.JJJJ)', 'text'],
        'strasse'      => ['Straße', 'text'],
        'plz'          => ['PLZ', 'text'],
        'ort'          => ['Ort', 'text'],
        'email'        => ['E-Mail', 'email'],
        'abteilung'    => ['Abteilung', 'abteilung'],
        'rolle'        => ['Funktion', 'rolle'],
        'kontoinhaber' => ['Kontoinhaber', 'text'],
        'iban'         => ['IBAN', 'iban'],
    ];
}

function tsvp_alt_korr_zahl($v)
{
    return (float) str_replace(',', '.', (string) $v);
}

/** Hinweis an der Abrechnung (Bildschirm und Ausdruck). */
function tsvp_alt_korr_hinweis($json)
{
    $log = (array) ($json['portal_korrekturen'] ?? []);
    if (!$log) {
        return;
    }
    ?>
    <div class="tsvp-note tsvp-note--warn tsvp-korrektur">
        <strong>Nach der Einreichung durch den Vorstand korrigiert</strong>
        <?php foreach ($log as $l) : ?>
            <p><span class="tsvp-korrektur__wer"><?php echo esc_html(wp_date('d.m.Y, H:i', strtotime((string) ($l['am'] ?? ''))) . ' Uhr · ' . ($l['von'] ?? '')); ?></span>
                <?php echo esc_html(implode(' · ', (array) ($l['felder'] ?? []))); ?><?php if (!empty($l['grund'])) : ?><br><em>Grund: <?php echo esc_html($l['grund']); ?></em><?php endif; ?></p>
        <?php endforeach; ?>
    </div>
    <?php
}

function tsvp_alt_korr_form($u, $id)
{
    $f = tsvp_alt_finden('abrechnung', $id);
    if (!$f) {
        tsvp_empty('Nicht gefunden', 'Der Eintrag ist nicht (mehr) vorhanden.');
        return;
    }
    list($eintrag, $json) = $f;
    $wartet = $eintrag['status'] === 'wartet_auf_al';
    $d = $wartet ? $json : (array) ($json['daten'] ?? []);
    $p = (array) ($d['personal'] ?? []);
    $fahr = (array) ($d['fahr'] ?? []);
    $monate = tsvp_alt_korr_monate();
    $zeilen = [];
    foreach ((array) ($d['zeiten'] ?? []) as $k => $z) {
        $teile = explode('_', (string) $k);
        $zeilen[] = ['key' => (string) $k, 'monat' => in_array($teile[0], $monate, true) ? $teile[0] : '', 'tag' => (int) ($z['tag'] ?? ($teile[1] ?? 0)),
            'von' => (string) ($z['von'] ?? ''), 'bis' => (string) ($z['bis'] ?? ''), 'dauer' => tsvp_alt_korr_zahl($z['dauer'] ?? 0)];
    }
    usort($zeilen, function ($a, $b) use ($monate) {
        return [array_search($a['monat'], $monate, true), $a['tag']] <=> [array_search($b['monat'], $monate, true), $b['tag']];
    });
    $qn = (int) $eintrag['quartal'];
    $q_monate = $qn >= 1 && $qn <= 4 ? array_slice($monate, ($qn - 1) * 3, 3) : $monate;
    for ($i = 0; $i < 3; $i++) {
        $zeilen[] = ['key' => '', 'monat' => $q_monate[0], 'tag' => '', 'von' => '', 'bis' => '', 'dauer' => ''];
    }
    $email = trim((string) ($p['email'] ?? ''));
    ?>
    <div class="tsvp-pagehead"><div><h2>Abrechnung bearbeiten</h2>
        <p class="tsvp-muted"><?php echo esc_html(($eintrag['name'] ?: '–') . ' · ' . $eintrag['was'] . ' · ' . $eintrag['abteilung']); ?> · altes System</p></div></div>
    <div class="tsvp-notice tsvp-notice--warn">Unterschriften und Status bleiben. Die Korrektur steht danach mit deinem Namen und Datum sichtbar auf der Abrechnung, auch im Ausdruck.<?php echo $wartet ? ' Die Abteilungsleitung sieht beim Freigeben schon die korrigierten Zahlen.' : ''; ?></div>
    <form method="post" class="tsvp-card tsvp-korr">
        <?php tsvp_form_fields('alt_korrigieren'); ?><input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
        <h3 class="tsvp-sec">Angaben</h3>
        <div class="tsvp-korr__grid">
            <?php foreach (tsvp_alt_korr_personal_felder() as $k => $fd) :
                $wert = (string) ($p[$k] ?? '');
                $breit = in_array($k, ['strasse', 'email', 'iban'], true); ?>
                <label class="tsvp-field<?php echo $breit ? ' is-zwei' : ''; ?>"><span><?php echo esc_html($fd[0]); ?></span>
                    <?php if ($fd[1] === 'abteilung') : $liste = tsvp_alt_korr_abteilungen(); if ($wert !== '' && !in_array($wert, $liste, true)) { $liste[] = $wert; } ?>
                        <select name="p[<?php echo esc_attr($k); ?>]"><?php foreach ($liste as $a) : ?><option<?php selected($wert, $a); ?>><?php echo esc_html($a); ?></option><?php endforeach; ?></select>
                    <?php elseif ($fd[1] === 'rolle') : ?>
                        <select name="p[rolle]"><option value="UL"<?php selected($wert === 'H' ? 'H' : 'UL', 'UL'); ?>>Übungsleiter/in</option><option value="H"<?php selected($wert, 'H'); ?>>Helfer/in</option></select>
                    <?php else : ?>
                        <input type="<?php echo $fd[1] === 'email' ? 'email' : 'text'; ?>" name="p[<?php echo esc_attr($k); ?>]" value="<?php echo esc_attr($k === 'iban' && $wert !== '' ? tsvp_iban_format(strtoupper(preg_replace('/\s+/', '', $wert))) : $wert); ?>"<?php echo $k === 'iban' ? ' autocomplete="off" spellcheck="false"' : ''; ?>>
                    <?php endif; ?>
                </label>
                <?php if ($k === 'rolle') : ?>
                    <div class="tsvp-field"><span>Zeitraum</span>
                        <div class="tsvp-korr__zeitraum">
                            <select name="quartal" aria-label="Quartal"><?php for ($i = 1; $i <= 4; $i++) : ?><option value="<?php echo $i; ?>"<?php selected($qn, $i); ?>>Q<?php echo $i; ?></option><?php endfor; ?></select>
                            <input type="number" min="2020" max="2100" name="jahr" value="<?php echo esc_attr((string) $eintrag['jahr']); ?>" aria-label="Jahr">
                        </div></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <h3 class="tsvp-sec">Tage</h3>
        <p class="tsvp-small tsvp-muted">Zeile löschen: Haken bei „Weg“. Neue Tage in die leeren Zeilen unten eintragen. Bleibt „Stunden“ leer, wird aus Von/Bis gerechnet.</p>
        <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-korr__tab">
            <thead><tr><th>Monat</th><th>Tag</th><th>Von</th><th>Bis</th><th>Stunden</th><th>Weg</th></tr></thead>
            <tbody>
            <?php foreach ($zeilen as $i => $z) : $neu = $z['key'] === ''; ?>
                <tr<?php echo $neu ? ' class="is-neu"' : ''; ?>>
                    <td><input type="hidden" name="k_key[<?php echo $i; ?>]" value="<?php echo esc_attr($z['key']); ?>">
                        <select name="k_monat[<?php echo $i; ?>]" aria-label="Monat"><?php foreach ($monate as $m) : ?><option<?php selected($z['monat'], $m); ?>><?php echo esc_html($m); ?></option><?php endforeach; ?></select></td>
                    <td><input type="number" min="1" max="31" name="k_tag[<?php echo $i; ?>]" value="<?php echo esc_attr((string) $z['tag']); ?>" aria-label="Tag" class="tsvp-korr__tag"></td>
                    <td><input type="time" name="k_von[<?php echo $i; ?>]" value="<?php echo esc_attr($z['von']); ?>" aria-label="Von"></td>
                    <td><input type="time" name="k_bis[<?php echo $i; ?>]" value="<?php echo esc_attr($z['bis']); ?>" aria-label="Bis"></td>
                    <td><input type="text" inputmode="decimal" name="k_std[<?php echo $i; ?>]" value="<?php echo $z['dauer'] !== '' ? esc_attr(tsvp_num($z['dauer'])) : ''; ?>" aria-label="Stunden" class="tsvp-korr__zahl"></td>
                    <td class="tsvp-korr__weg"><?php if (!$neu) : ?><input type="checkbox" name="k_weg[<?php echo $i; ?>]" value="1" aria-label="Zeile löschen"><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <div class="tsvp-korr__grid">
            <label class="tsvp-field"><span>Stundensatz €</span><input type="text" inputmode="decimal" name="stundensatz" value="<?php echo esc_attr(number_format(tsvp_alt_korr_zahl($p['stundensatz'] ?? 0), 2, ',', '')); ?>"></label>
            <label class="tsvp-field"><span>Fahrten (Tage)</span><input type="number" min="0" max="200" name="fahrt_tage" value="<?php echo !empty($fahr['abrechnen']) ? (int) ($fahr['tage'] ?? 0) : 0; ?>"></label>
            <label class="tsvp-field"><span>Einfache Strecke km</span><input type="text" inputmode="decimal" name="fahrt_km" value="<?php echo !empty($fahr['abrechnen']) ? esc_attr(tsvp_num(tsvp_alt_korr_zahl($fahr['km'] ?? 0))) : '0'; ?>"></label>
            <label class="tsvp-field is-breit"><span>Grund der Korrektur <small class="tsvp-muted">optional, steht auf der Abrechnung</small></span><input type="text" name="grund" maxlength="200" placeholder="z. B. Tage außerhalb des Quartals entfernt"></label>
        </div>
        <?php if (is_email($email)) : ?><label class="tsvp-check"><input type="checkbox" name="informieren" value="1" checked> <?php echo esc_html($eintrag['name'] ?: $email); ?> per E-Mail über die Korrektur informieren</label><?php endif; ?>
        <div class="tsvp-actions tsvp-korr__aktionen">
            <a class="tsvp-btn tsvp-btn--ghost" href="<?php echo esc_url(tsvp_link(['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => 'abrechnung', 'alt' => $id])); ?>">Abbrechen</a>
            <button class="tsvp-btn tsvp-btn--primary" type="submit">Korrektur speichern</button>
        </div>
    </form>
    <?php
}

function tsvp_action_alt_korrigieren($u)
{
    $id = preg_replace('/[^a-z0-9]/', '', strtolower((string) tsvp_post('id')));
    $ziel = ['bereich' => 'abrechnungen', 'tab' => 'alt', 'art' => 'abrechnung', 'alt' => $id];
    if (!tsvp_korrektur_darf($u) || strlen($id) !== 8) {
        tsvp_redirect(['bereich' => 'abrechnungen', 'tsvp_msg' => 'keine_rechte']);
    }
    $f = tsvp_alt_finden('abrechnung', $id);
    if (!$f) {
        tsvp_redirect(['bereich' => 'abrechnungen', 'tsvp_msg' => 'keine_rechte']);
    }
    $wartet = $f[0]['status'] === 'wartet_auf_al';
    $zurueck = $ziel + ['bearbeiten' => 1];
    $monate = tsvp_alt_korr_monate();

    // Eingaben prüfen
    $satz = tsvp_parse_amount(tsvp_post('stundensatz'));
    if ($satz <= 0 || $satz > 200) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'korr_satz']);
    }
    $zeilen = [];
    $jetzt = (int) round(microtime(true) * 1000);
    foreach ((array) tsvp_post('k_monat', []) as $i => $m) {
        $i = (int) $i;
        $key = sanitize_text_field($_POST['k_key'][$i] ?? '');
        $tag = absint($_POST['k_tag'][$i] ?? 0);
        $von = sanitize_text_field($_POST['k_von'][$i] ?? '');
        $bis = sanitize_text_field($_POST['k_bis'][$i] ?? '');
        $st = trim((string) ($_POST['k_std'][$i] ?? ''));
        if ($key !== '' && !empty($_POST['k_weg'][$i])) {
            continue;
        }
        if ($key === '' && !$tag && $von === '' && $bis === '' && $st === '') {
            continue;   // leere neue Zeile
        }
        $m = sanitize_text_field($m);
        $h = $st !== '' ? round(tsvp_parse_amount($st), 2) : tsvp_stunden_aus_zeit($von, $bis);
        if (!in_array($m, $monate, true) || $tag < 1 || $tag > 31 || $h <= 0 || $h > 12) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen']);
        }
        $zeilen[] = ['key' => $key, 'monat' => $m, 'tag' => $tag, 'von' => $von, 'bis' => $bis, 'dauer' => $h];
    }
    if (!$zeilen) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen']);
    }
    $fahrt_tage = absint(tsvp_post('fahrt_tage'));
    $fahrt_km = tsvp_parse_amount(tsvp_post('fahrt_km'));
    if ($fahrt_tage > count($zeilen) || $fahrt_km < 0 || $fahrt_km > 300 || ($fahrt_tage > 0) !== ($fahrt_km > 0)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'fahrt']);
    }
    $grund = mb_substr(sanitize_text_field(tsvp_post('grund')), 0, 200);
    $p_neu = [];
    foreach (tsvp_alt_korr_personal_felder() as $k => $fd) {
        if (!isset($_POST['p'][$k])) {
            continue;
        }
        $v = trim(sanitize_text_field(wp_unslash((string) $_POST['p'][$k])));
        if ($fd[1] === 'iban') {
            $v = strtoupper(preg_replace('/\s+/', '', $v));
            if ($v !== '' && !tsvp_iban_valid($v)) {
                tsvp_redirect($zurueck + ['tsvp_msg' => 'iban']);
            }
        } elseif ($fd[1] === 'email') {
            $v = sanitize_email($v);
        } elseif ($fd[1] === 'rolle') {
            $v = $v === 'H' ? 'H' : 'UL';
        }
        $p_neu[$k] = $v;
    }
    if (($p_neu['vorname'] ?? 'x') === '' || ($p_neu['name'] ?? 'x') === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    $quartal = min(4, max(1, absint(tsvp_post('quartal'))));
    $jahr = absint(tsvp_post('jahr'));
    if ($jahr < 2020 || $jahr > 2100) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }

    // Datei unter Sperre ändern
    $pfad = $f[2];
    $h = fopen($pfad, 'c+');
    if (!$h || !flock($h, LOCK_EX)) {
        tsvp_redirect($ziel + ['tsvp_msg' => 'aufnahme_fehler']);
    }
    $json = json_decode(stream_get_contents($h), true);
    if (!is_array($json)) {
        flock($h, LOCK_UN);
        fclose($h);
        tsvp_redirect($ziel + ['tsvp_msg' => 'aufnahme_fehler']);
    }
    $d = &tsvp_alt_korr_daten($json, $wartet);
    $betrag_alt = tsvp_alt_abrechnung_betrag($d);
    $alt_zeiten = (array) ($d['zeiten'] ?? []);
    $text = function ($m, $t) { return sprintf('%02d. %s', $t, $m); };

    $neu_zeiten = [];
    $felder = [];
    $gesehen = [];
    foreach ($zeilen as $z) {
        $alt = $z['key'] !== '' && isset($alt_zeiten[$z['key']]) ? $alt_zeiten[$z['key']] : null;
        $teile = $z['key'] !== '' ? explode('_', $z['key']) : [];
        $gleicher_tag = $alt && ($teile[0] ?? '') === $z['monat'] && (int) ($alt['tag'] ?? ($teile[1] ?? 0)) === $z['tag'];
        $key = $gleicher_tag ? $z['key'] : $z['monat'] . '_' . $z['tag'] . '_' . ($jetzt++);
        $eintrag = ($alt ?: []);
        $eintrag['tag'] = $z['tag'];
        $eintrag['von'] = $z['von'];
        $eintrag['bis'] = $z['bis'];
        $eintrag['dauer'] = rtrim(rtrim(number_format($z['dauer'], 2, '.', ''), '0'), '.');
        $neu_zeiten[$key] = $eintrag;
        if ($alt) {
            $gesehen[$z['key']] = true;
            $alt_h = tsvp_alt_korr_zahl($alt['dauer'] ?? 0);
            $alt_monat = $teile[0] ?? '';
            $alt_tag = (int) ($alt['tag'] ?? ($teile[1] ?? 0));
            if (!$gleicher_tag) {
                $felder[] = $text($alt_monat, $alt_tag) . ' → ' . $text($z['monat'], $z['tag']);
            }
            if (abs($alt_h - $z['dauer']) > 0.001 || (string) ($alt['von'] ?? '') !== $z['von'] || (string) ($alt['bis'] ?? '') !== $z['bis']) {
                $felder[] = $text($z['monat'], $z['tag']) . ': ' . tsvp_num($alt_h) . ' → ' . tsvp_num($z['dauer']) . ' Std.';
            }
        } else {
            $felder[] = $text($z['monat'], $z['tag']) . ' ergänzt (' . tsvp_num($z['dauer']) . ' Std.)';
        }
    }
    foreach ($alt_zeiten as $k => $a) {
        if (!isset($gesehen[$k])) {
            $t = explode('_', (string) $k);
            $felder[] = $text($t[0] ?? '', (int) ($a['tag'] ?? ($t[1] ?? 0))) . ' entfernt (' . tsvp_num(tsvp_alt_korr_zahl($a['dauer'] ?? 0)) . ' Std.)';
        }
    }
    $satz_alt = tsvp_alt_korr_zahl($d['personal']['stundensatz'] ?? 0);
    if (abs($satz_alt - $satz) > 0.001) {
        $felder[] = 'Stundensatz ' . tsvp_money($satz_alt) . ' → ' . tsvp_money($satz);
    }
    $fahr_alt = (array) ($d['fahr'] ?? []);
    $fk_alt = !empty($fahr_alt['abrechnen']) ? (float) ($fahr_alt['tage'] ?? 0) * tsvp_alt_korr_zahl($fahr_alt['km'] ?? 0) * 0.30 : 0;
    $fk_neu = $fahrt_tage * $fahrt_km * 0.30;
    if (abs($fk_alt - $fk_neu) > 0.001) {
        $felder[] = 'Fahrtkosten ' . tsvp_money($fk_alt) . ' → ' . tsvp_money($fk_neu);
    }
    $labels = tsvp_alt_korr_personal_felder();
    foreach ($p_neu as $k => $v) {
        $vorher = (string) ($d['personal'][$k] ?? '');
        $vergleich = $k === 'iban' ? strtoupper(preg_replace('/\s+/', '', $vorher)) : $vorher;
        if ($vergleich === $v) {
            continue;
        }
        if ($k === 'iban') {
            $felder[] = 'IBAN …' . substr($vergleich, -4) . ' → …' . substr($v, -4);
            $v = tsvp_iban_format($v);   // im alten Formular mit Leerzeichen
        } elseif ($k === 'rolle') {
            $felder[] = 'Funktion ' . ($vorher === 'H' ? 'Helfer/in' : 'Übungsleiter/in') . ' → ' . ($v === 'H' ? 'Helfer/in' : 'Übungsleiter/in');
        } else {
            $felder[] = preg_replace('/ \(.*\)$/', '', $labels[$k][0]) . ' ' . ($vorher !== '' ? $vorher : '–') . ' → ' . ($v !== '' ? $v : '–');
        }
        $d['personal'][$k] = $v;
    }
    $q_alt = (array) ($d['quartal'] ?? []);
    if ((int) ($q_alt['quartal'] ?? 0) !== $quartal || (int) ($q_alt['jahr'] ?? 0) !== $jahr) {
        $felder[] = 'Zeitraum Q' . (int) ($q_alt['quartal'] ?? 0) . ' ' . (int) ($q_alt['jahr'] ?? 0) . ' → Q' . $quartal . ' ' . $jahr;
        $d['quartal'] = array_merge($q_alt, ['quartal' => (string) $quartal, 'jahr' => (string) $jahr]);
        if (isset($d['quartal_daten'])) {
            $d['quartal_daten'] = array_merge((array) $d['quartal_daten'], ['quartal' => (string) $quartal, 'jahr' => (string) $jahr]);
        }
    }
    if (!$felder) {
        flock($h, LOCK_UN);
        fclose($h);
        tsvp_redirect($ziel + ['tsvp_msg' => 'korr_nichts']);
    }
    $d['zeiten'] = $neu_zeiten;
    if (abs($satz_alt - $satz) > 0.001) {
        // Schreibweise wie im alten Formular beibehalten (Komma oder Punkt)
        $d['personal']['stundensatz'] = number_format($satz, 2, strpos((string) ($d['personal']['stundensatz'] ?? ''), ',') !== false ? ',' : '.', '');
    }
    $d['fahr'] = array_merge($fahr_alt, ['abrechnen' => $fahrt_tage > 0, 'tage' => $fahrt_tage, 'km' => $fahrt_km]);
    $betrag_neu = tsvp_alt_abrechnung_betrag($d);
    if (abs($betrag_alt - $betrag_neu) > 0.001) {
        $felder[] = 'Betrag ' . tsvp_money($betrag_alt) . ' → ' . tsvp_money($betrag_neu);
    }
    unset($d);
    if (!$wartet) {
        $pp = (array) ($json['daten']['personal'] ?? []);
        $json['name'] = trim(($pp['vorname'] ?? '') . ' ' . ($pp['name'] ?? '')) ?: ($json['name'] ?? '');
        $json['abteilung'] = (string) ($pp['abteilung'] ?? ($json['abteilung'] ?? ''));
        $json['quartal'] = 'Q' . $quartal;
        $json['jahr'] = (string) $jahr;
    }
    $json['portal_korrekturen'][] = ['am' => current_time('c'), 'von' => $u->name, 'felder' => $felder, 'grund' => $grund];
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    fflush($h);
    flock($h, LOCK_UN);
    fclose($h);
    delete_transient('tsvp_alt_liste_abrechnung');

    $p = $wartet ? (array) ($json['personal'] ?? []) : (array) ($json['daten']['personal'] ?? []);
    $an = trim((string) ($p['email'] ?? ''));
    if (tsvp_post('informieren') && is_email($an)) {
        tsvp_mail($an, 'Deine Abrechnung wurde korrigiert', [
            'titel'  => 'Deine Abrechnung wurde korrigiert',
            'name'   => (string) ($p['vorname'] ?? ''),
            'text'   => array_merge(
                ['der Vorstand hat an deiner Abrechnung ' . $f[0]['was'] . ' (' . $f[0]['abteilung'] . ') etwas korrigiert. Das hat sich geändert:'],
                array_map(function ($x) { return '• ' . $x; }, $felder),
                $grund !== '' ? ['Grund: ' . $grund] : [],
                ['Bei Fragen melde dich gern beim Vorstand.']
            ),
            'fakten' => ['Korrigiert von' => $u->name],
            'ton'    => 'info',
        ]);
    }
    tsvp_redirect($ziel + ['tsvp_msg' => 'korr_ok']);
}
