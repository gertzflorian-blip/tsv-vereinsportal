<?php
/**
 * Korrekturen durch den Vorstand an Übungsleiterabrechnungen und Auszahlungsanträgen –
 * in jedem Status, auch nach der Freigabe. Unterschriften und Status bleiben;
 * jede Änderung steht sichtbar (auch im Ausdruck) mit Name und Datum am Beleg.
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_korrektur_darf($u)
{
    return tsvp_is_vorstand($u) && !tsvp_in_ansicht($u);
}

function tsvp_korrektur_log($row)
{
    $l = $row && !empty($row->korrekturen) ? json_decode((string) $row->korrekturen, true) : [];
    return is_array($l) ? $l : [];
}

/** Hinweis am Beleg (Bildschirm und Ausdruck). */
function tsvp_korrektur_hinweis($row)
{
    $log = tsvp_korrektur_log($row);
    if (!$log) {
        return;
    }
    ?>
    <div class="tsvp-note tsvp-note--warn tsvp-korrektur">
        <strong>Nach der Einreichung durch den Vorstand korrigiert</strong>
        <?php foreach ($log as $l) : ?>
            <p><span class="tsvp-korrektur__wer"><?php echo esc_html(tsvp_datum_utc($l['am'] ?? '', 'd.m.Y, H:i') . ' Uhr · ' . ($l['von'] ?? '')); ?></span>
                <?php echo esc_html(implode(' · ', (array) ($l['felder'] ?? []))); ?><?php if (!empty($l['grund'])) : ?><br><em>Grund: <?php echo esc_html($l['grund']); ?></em><?php endif; ?></p>
        <?php endforeach; ?>
    </div>
    <?php
}

function tsvp_korrektur_speichern_log($tabelle, $row, $felder, $grund, $u)
{
    $log = tsvp_korrektur_log($row);
    $log[] = ['am' => current_time('mysql', true), 'von' => $u->name, 'felder' => array_values($felder), 'grund' => $grund];
    return wp_json_encode($log);
}

function tsvp_korrektur_mail($row, $art, $link, $felder, $grund, $u)
{
    if (empty($row->person_email) || !tsvp_post('informieren')) {
        return;
    }
    tsvp_mail($row->person_email, $art . ' wurde korrigiert', [
        'titel'  => $art . ' wurde korrigiert',
        'name'   => strtok((string) $row->person, ' '),
        'text'   => array_merge(
            ['der Vorstand hat an deine' . ($art === 'Deine Abrechnung' ? 'r Abrechnung' : 'm Auszahlungsantrag') . ' etwas korrigiert. Das hat sich geändert:'],
            array_map(function ($f) { return '• ' . $f; }, $felder),
            $grund !== '' ? ['Grund: ' . $grund] : [],
            ['Bei Fragen melde dich gern beim Vorstand.']
        ),
        'fakten' => ['Korrigiert von' => $u->name],
        'button' => ['Ansehen', $link],
        'ton'    => 'info',
    ]);
}

/* ---------------------------- Abrechnung ---------------------------- */

function tsvp_abrechnung_korrektur_form($u, $row)
{
    $pos = json_decode((string) $row->positionen, true) ?: [];
    $je_satz = (bool) array_filter($pos, function ($p) { return isset($p['satz']); });
    $mit_zeit = (bool) array_filter($pos, function ($p) { return !empty($p['von']) || !empty($p['bis']); });
    $leer = ['datum' => '', 'von' => '', 'bis' => '', 'stunden' => '', 'taetigkeit' => ''];
    $zeilen = array_merge($pos, [$leer, $leer, $leer]);
    ?>
    <div class="tsvp-pagehead"><div><h2>Abrechnung bearbeiten</h2>
        <p class="tsvp-muted"><?php echo esc_html($row->person . ' · ' . tsvp_abteilung_name($row->abteilung_id) . ' · ' . (tsvp_status_abrechnung()[$row->status] ?? $row->status)); ?></p></div></div>
    <div class="tsvp-notice tsvp-notice--warn">Status und Unterschriften bleiben. Die Korrektur steht danach mit deinem Namen und Datum sichtbar auf der Abrechnung, auch im Ausdruck.</div>
    <form method="post" class="tsvp-card tsvp-korr">
        <?php tsvp_form_fields('abrechnung_korrigieren'); ?><input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
        <h3 class="tsvp-sec">Tage</h3>
        <p class="tsvp-small tsvp-muted">Zeile löschen: Haken bei „Weg“. Neue Tage in die leeren Zeilen unten eintragen.<?php echo $mit_zeit ? ' Bleibt „Stunden“ leer, wird aus Von/Bis gerechnet.' : ''; ?></p>
        <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-korr__tab">
            <thead><tr><th>Datum</th><?php if ($mit_zeit) : ?><th>Von</th><th>Bis</th><?php endif; ?><th>Stunden</th><th>Tätigkeit / Gruppe</th><?php if ($je_satz) : ?><th>Satz €</th><?php endif; ?><th>Weg</th></tr></thead>
            <tbody>
            <?php foreach ($zeilen as $i => $p) : $neu = $i >= count($pos); ?>
                <tr<?php echo $neu ? ' class="is-neu"' : ''; ?>>
                    <td><input type="date" name="k_datum[<?php echo $i; ?>]" value="<?php echo esc_attr($p['datum'] ?? ''); ?>" aria-label="Datum"></td>
                    <?php if ($mit_zeit) : ?>
                        <td><input type="time" name="k_von[<?php echo $i; ?>]" value="<?php echo esc_attr($p['von'] ?? ''); ?>" aria-label="Von"></td>
                        <td><input type="time" name="k_bis[<?php echo $i; ?>]" value="<?php echo esc_attr($p['bis'] ?? ''); ?>" aria-label="Bis"></td>
                    <?php endif; ?>
                    <td><input type="text" inputmode="decimal" name="k_std[<?php echo $i; ?>]" value="<?php echo $p['stunden'] !== '' ? esc_attr(tsvp_num($p['stunden'])) : ''; ?>" aria-label="Stunden" class="tsvp-korr__zahl"></td>
                    <td><input type="text" name="k_txt[<?php echo $i; ?>]" value="<?php echo esc_attr($p['taetigkeit'] ?? ''); ?>" aria-label="Tätigkeit"></td>
                    <?php if ($je_satz) : ?><td><input type="text" inputmode="decimal" name="k_satz[<?php echo $i; ?>]" value="<?php echo isset($p['satz']) ? esc_attr(number_format((float) $p['satz'], 2, ',', '')) : ''; ?>" aria-label="Satz" class="tsvp-korr__zahl"></td><?php endif; ?>
                    <td class="tsvp-korr__weg"><?php if (!$neu) : ?><input type="checkbox" name="k_weg[<?php echo $i; ?>]" value="1" aria-label="Zeile löschen"><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <div class="tsvp-korr__grid">
            <?php if (!$je_satz) : ?>
                <label class="tsvp-field"><span>Stundensatz €</span><input type="text" inputmode="decimal" name="stundensatz" value="<?php echo esc_attr(number_format((float) $row->stundensatz, 2, ',', '')); ?>"></label>
            <?php endif; ?>
            <label class="tsvp-field"><span>Fahrten (Tage)</span><input type="number" min="0" max="200" name="fahrt_tage" value="<?php echo (int) $row->fahrt_tage; ?>"></label>
            <label class="tsvp-field"><span>Einfache Strecke km</span><input type="text" inputmode="decimal" name="fahrt_km" value="<?php echo esc_attr(tsvp_num($row->fahrt_km)); ?>"></label>
            <label class="tsvp-field is-breit"><span>Bemerkung</span><textarea name="bemerkung" rows="2"><?php echo esc_textarea($row->bemerkung); ?></textarea></label>
            <label class="tsvp-field is-breit"><span>Grund der Korrektur <small class="tsvp-muted">optional, steht auf der Abrechnung</small></span><input type="text" name="grund" maxlength="200" placeholder="z. B. Stunden laut Hallenplan angepasst"></label>
        </div>
        <label class="tsvp-check"><input type="checkbox" name="informieren" value="1" checked> <?php echo esc_html($row->person); ?> per E-Mail über die Korrektur informieren</label>
        <div class="tsvp-actions tsvp-korr__aktionen">
            <a class="tsvp-btn tsvp-btn--ghost" href="<?php echo esc_url(tsvp_link(['bereich' => 'abrechnungen', 'id' => $row->id])); ?>">Abbrechen</a>
            <button class="tsvp-btn tsvp-btn--primary" type="submit">Korrektur speichern</button>
        </div>
    </form>
    <?php
}

function tsvp_action_abrechnung_korrigieren($u)
{
    global $wpdb;
    $id  = absint(tsvp_post('id'));
    $row = tsvp_get_abrechnung($id);
    $zurueck = ['bereich' => 'abrechnungen', 'id' => $id, 'bearbeiten' => 1];
    if (!$row || !tsvp_korrektur_darf($u)) {
        tsvp_redirect(['bereich' => 'abrechnungen', 'tsvp_msg' => 'keine_rechte']);
    }
    $alt = json_decode((string) $row->positionen, true) ?: [];
    $je_satz = (bool) array_filter($alt, function ($p) { return isset($p['satz']); });
    $satz_alt = (float) $row->stundensatz;
    $satz = $je_satz ? $satz_alt : tsvp_parse_amount(tsvp_post('stundensatz'));
    if (!$je_satz && ($satz <= 0 || $satz > 200)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'korr_satz']);
    }
    $d_ = (array) tsvp_post('k_datum', []);
    $pos = [];
    $summe = 0.0;
    $verg = 0.0;
    foreach ($d_ as $i => $d) {
        $i = (int) $i;
        $d = sanitize_text_field($d);
        $v = sanitize_text_field($_POST['k_von'][$i] ?? '');
        $b = sanitize_text_field($_POST['k_bis'][$i] ?? '');
        $st = trim((string) ($_POST['k_std'][$i] ?? ''));
        $txt = sanitize_text_field(wp_unslash($_POST['k_txt'][$i] ?? ''));
        $basis = $alt[$i] ?? [];
        if (!empty($_POST['k_weg'][$i]) && $basis) {
            continue;
        }
        if ($d === '' && $st === '' && $v === '' && $b === '' && $txt === '') {
            continue;   // leere Zeile
        }
        $h = $st !== '' ? round(tsvp_parse_amount($st), 2) : tsvp_stunden_aus_zeit($v, $b);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $h <= 0 || $h > 12) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen']);
        }
        $e = array_merge($basis, ['datum' => $d, 'von' => $v, 'bis' => $b, 'stunden' => $h, 'taetigkeit' => mb_substr($txt, 0, 120)]);
        if ($je_satz) {
            $s = tsvp_parse_amount($_POST['k_satz'][$i] ?? '');
            if ($s <= 0 || $s > 200) {
                tsvp_redirect($zurueck + ['tsvp_msg' => 'korr_satz']);
            }
            $e['satz'] = $s;
        }
        $pos[] = $e;
        $summe += $h;
        $verg  += $h * ($je_satz ? $e['satz'] : $satz);
    }
    if (!$pos) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen']);
    }
    usort($pos, function ($a, $b) { return strcmp($a['datum'] . ($a['von'] ?? ''), $b['datum'] . ($b['von'] ?? '')); });
    $monate = array_values(array_unique(array_map(function ($p) { return substr($p['datum'], 0, 7); }, $pos)));
    $fahrt_tage = absint(tsvp_post('fahrt_tage'));
    $fahrt_km = tsvp_parse_amount(tsvp_post('fahrt_km'));
    if ($fahrt_tage > count($pos) || $fahrt_km < 0 || $fahrt_km > 300 || ($fahrt_tage > 0) !== ($fahrt_km > 0)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'fahrt']);
    }
    $fahrt_betrag = round($fahrt_tage * $fahrt_km * TSVP_KM_SATZ, 2);
    $verg = round($verg, 2);
    $betrag = round($verg + $fahrt_betrag, 2);
    $bemerkung = sanitize_textarea_field(tsvp_post('bemerkung'));
    if ($je_satz) {
        $saetze = array_unique(array_map(function ($p) { return (float) $p['satz']; }, $pos));
        $satz = count($saetze) === 1 ? reset($saetze) : 0;
    }

    // Was hat sich geändert? (Tage einzeln, dann Summen)
    $felder = [];
    $schluessel = function ($p) { return $p['datum'] . '|' . ($p['taetigkeit'] ?? ''); };
    $a_map = [];
    foreach ($alt as $p) { $a_map[$schluessel($p)] = $p; }
    $n_map = [];
    foreach ($pos as $p) { $n_map[$schluessel($p)] = $p; }
    foreach ($a_map as $k => $p) {
        if (!isset($n_map[$k])) {
            $felder[] = tsvp_datum($p['datum']) . ' entfernt (' . tsvp_num($p['stunden']) . ' Std.)';
        } elseif ((float) $n_map[$k]['stunden'] !== (float) $p['stunden'] || (($n_map[$k]['satz'] ?? null) != ($p['satz'] ?? null))) {
            $q = $n_map[$k];
            $felder[] = tsvp_datum($p['datum']) . ': ' . tsvp_num($p['stunden']) . ' → ' . tsvp_num($q['stunden']) . ' Std.'
                . (isset($p['satz']) && (float) $p['satz'] !== (float) $q['satz'] ? ', Satz ' . tsvp_money($p['satz']) . ' → ' . tsvp_money($q['satz']) : '');
        }
    }
    foreach ($n_map as $k => $p) {
        if (!isset($a_map[$k])) {
            $felder[] = tsvp_datum($p['datum']) . ' ergänzt (' . tsvp_num($p['stunden']) . ' Std.)';
        }
    }
    if (!$je_satz && abs($satz - $satz_alt) > 0.001) {
        $felder[] = 'Stundensatz ' . tsvp_money($satz_alt) . ' → ' . tsvp_money($satz);
    }
    if ((int) $row->fahrt_tage !== $fahrt_tage || abs((float) $row->fahrt_km - $fahrt_km) > 0.001) {
        $felder[] = 'Fahrtkosten ' . tsvp_money($row->fahrt_betrag) . ' → ' . tsvp_money($fahrt_betrag);
    }
    if ($bemerkung !== (string) $row->bemerkung) {
        $felder[] = 'Bemerkung geändert';
    }
    if (!$felder) {
        tsvp_redirect(['bereich' => 'abrechnungen', 'id' => $id, 'tsvp_msg' => 'korr_nichts']);
    }
    if (abs((float) $row->betrag - $betrag) > 0.001) {
        $felder[] = 'Betrag ' . tsvp_money($row->betrag) . ' → ' . tsvp_money($betrag);
    }
    $grund = mb_substr(sanitize_text_field(tsvp_post('grund')), 0, 200);
    $wpdb->update(tsvp_t('abrechnungen'), [
        'positionen'   => wp_json_encode($pos),
        'monat'        => tsvp_zeitraum_aus_monaten($monate),
        'stunden'      => $summe,
        'stundensatz'  => $satz,
        'fahrt_tage'   => $fahrt_tage,
        'fahrt_km'     => $fahrt_km,
        'fahrt_betrag' => $fahrt_betrag,
        'betrag'       => $betrag,
        'bemerkung'    => $bemerkung,
        'korrekturen'  => tsvp_korrektur_speichern_log('abrechnungen', $row, $felder, $grund, $u),
    ], ['id' => $id]);
    tsvp_korrektur_mail($row, 'Deine Abrechnung', tsvp_page_url(['bereich' => 'abrechnungen', 'id' => $id]), $felder, $grund, $u);
    tsvp_redirect(['bereich' => 'abrechnungen', 'id' => $id, 'tsvp_msg' => 'korr_ok']);
}

/* ----------------------------- Antrag ------------------------------ */

function tsvp_antrag_korrektur_form($u, $row)
{
    $pos = tsvp_antrag_positionen($row);
    $leer = ['datum' => '', 'text' => '', 'betrag' => ''];
    $zeilen = array_merge($pos, [$leer, $leer]);
    ?>
    <div class="tsvp-pagehead"><div><h2>Auszahlungsantrag bearbeiten</h2>
        <p class="tsvp-muted"><?php echo esc_html($row->person . ' · ' . tsvp_abteilung_name($row->abteilung_id) . ' · ' . (tsvp_status_antrag()[$row->status] ?? $row->status)); ?></p></div></div>
    <div class="tsvp-notice tsvp-notice--warn">Status und Unterschriften bleiben. Die Korrektur steht danach mit deinem Namen und Datum sichtbar auf dem Antrag, auch im Ausdruck.</div>
    <form method="post" enctype="multipart/form-data" class="tsvp-card tsvp-korr">
        <?php tsvp_form_fields('antrag_korrigieren'); ?><input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
        <div class="tsvp-korr__grid">
            <label class="tsvp-field is-breit"><span>Zweck</span><input type="text" name="zweck" maxlength="255" value="<?php echo esc_attr($row->zweck); ?>" required></label>
            <label class="tsvp-field"><span>Empfänger*in</span><input type="text" name="empfaenger" maxlength="190" value="<?php echo esc_attr($row->empfaenger); ?>" required></label>
            <label class="tsvp-field is-zwei"><span>IBAN</span><input type="text" name="iban" value="<?php echo esc_attr(tsvp_iban_format($row->iban)); ?>" autocomplete="off" spellcheck="false" required></label>
        </div>
        <h3 class="tsvp-sec">Positionen</h3>
        <p class="tsvp-small tsvp-muted">Zeile löschen: Haken bei „Weg“. Neue Positionen in die leeren Zeilen unten eintragen.</p>
        <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-korr__tab">
            <thead><tr><th>Belegdatum</th><th>Verwendungszweck</th><th>Betrag €</th><th>Weg</th></tr></thead>
            <tbody>
            <?php foreach ($zeilen as $i => $p) : $neu = $i >= count($pos); ?>
                <tr<?php echo $neu ? ' class="is-neu"' : ''; ?>>
                    <td><input type="date" name="k_datum[<?php echo $i; ?>]" value="<?php echo esc_attr($p['datum'] ?? ''); ?>" aria-label="Belegdatum"></td>
                    <td><input type="text" name="k_txt[<?php echo $i; ?>]" value="<?php echo esc_attr($p['text'] ?? ''); ?>" aria-label="Verwendungszweck"></td>
                    <td><input type="text" inputmode="decimal" name="k_betrag[<?php echo $i; ?>]" value="<?php echo $p['betrag'] !== '' ? esc_attr(number_format((float) $p['betrag'], 2, ',', '')) : ''; ?>" aria-label="Betrag" class="tsvp-korr__zahl"></td>
                    <td class="tsvp-korr__weg"><?php if (!$neu) : ?><input type="checkbox" name="k_weg[<?php echo $i; ?>]" value="1" aria-label="Zeile löschen"><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <h3 class="tsvp-sec">Belegdateien</h3>
        <?php $belege = tsvp_antrag_belege($row); if ($belege) : ?>
            <ul class="tsvp-korr__dateien">
                <?php foreach ($belege as $n => $b) : ?>
                    <li><a href="<?php echo esc_url(add_query_arg(['tsvp_datei' => 'beleg', 'id' => $row->id, 'n' => $n], tsvp_page_url())); ?>" target="_blank" rel="noopener"><?php echo esc_html($b['name']); ?></a>
                        <label class="tsvp-korr__dateiweg"><input type="checkbox" name="beleg_weg[<?php echo (int) $n; ?>]" value="1"> entfernen</label></li>
                <?php endforeach; ?>
            </ul>
        <?php else : ?>
            <p class="tsvp-small tsvp-muted">Noch keine Dateien angehängt.</p>
        <?php endif; ?>
        <label class="tsvp-field tsvp-korr__upload"><span>Dateien hinzufügen <small class="tsvp-muted">insgesamt bis zu 10 (PDF, Fotos, Office), je max. 20 MB</small></span>
            <input type="file" name="belege[]" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.odt,.ods"></label>
        <div class="tsvp-korr__grid">
            <label class="tsvp-field is-breit"><span>Beschreibung</span><textarea name="beschreibung" rows="2"><?php echo esc_textarea($row->beschreibung); ?></textarea></label>
            <label class="tsvp-field is-breit"><span>Grund der Korrektur <small class="tsvp-muted">optional, steht auf dem Antrag</small></span><input type="text" name="grund" maxlength="200" placeholder="z. B. Betrag laut Beleg angepasst"></label>
        </div>
        <label class="tsvp-check"><input type="checkbox" name="informieren" value="1" checked> <?php echo esc_html($row->person); ?> per E-Mail über die Korrektur informieren</label>
        <div class="tsvp-actions tsvp-korr__aktionen">
            <a class="tsvp-btn tsvp-btn--ghost" href="<?php echo esc_url(tsvp_link(['bereich' => 'auszahlungen', 'id' => $row->id])); ?>">Abbrechen</a>
            <button class="tsvp-btn tsvp-btn--primary" type="submit">Korrektur speichern</button>
        </div>
    </form>
    <?php
}

function tsvp_action_antrag_korrigieren($u)
{
    global $wpdb;
    $id  = absint(tsvp_post('id'));
    $row = tsvp_get_antrag($id);
    $zurueck = ['bereich' => 'auszahlungen', 'id' => $id, 'bearbeiten' => 1];
    if (!$row || !tsvp_korrektur_darf($u)) {
        tsvp_redirect(['bereich' => 'auszahlungen', 'tsvp_msg' => 'keine_rechte']);
    }
    $zweck = mb_substr(sanitize_text_field(tsvp_post('zweck')), 0, 255);
    $empf  = mb_substr(sanitize_text_field(tsvp_post('empfaenger')), 0, 190);
    $iban  = tsvp_normalize_iban(tsvp_post('iban'));
    if ($zweck === '' || $empf === '') {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'pflicht']);
    }
    if (!tsvp_iban_valid($iban)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'iban']);
    }
    $alt = tsvp_antrag_positionen($row);
    $pos = [];
    $betrag = 0.0;
    foreach ((array) tsvp_post('k_datum', []) as $i => $d) {
        $i = (int) $i;
        $d = sanitize_text_field($d);
        $t = sanitize_text_field(wp_unslash($_POST['k_txt'][$i] ?? ''));
        $braw = trim((string) ($_POST['k_betrag'][$i] ?? ''));
        if (!empty($_POST['k_weg'][$i]) && isset($alt[$i])) {
            continue;
        }
        if ($d === '' && $t === '' && $braw === '') {
            continue;
        }
        $b = tsvp_parse_amount($braw);
        if ($t === '' || $b <= 0 || ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen_antrag']);
        }
        $pos[] = ['datum' => $d, 'text' => mb_substr($t, 0, 190), 'betrag' => $b];
        $betrag += $b;
    }
    if (!$pos) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'positionen_antrag']);
    }
    $betrag = round($betrag, 2);
    $beschr = sanitize_textarea_field(tsvp_post('beschreibung'));

    // Belegdateien: entfernen und/oder hinzufügen (Index wie in tsvp_antrag_belege: alter Einzelbeleg zuerst)
    $belege_alt = tsvp_antrag_belege($row);
    $weg = array_map('intval', array_keys((array) ($_POST['beleg_weg'] ?? [])));
    $bleiben = [];
    $entfernt = [];
    foreach ($belege_alt as $n => $b) {
        if (in_array((int) $n, $weg, true)) {
            $entfernt[] = $b;
        } else {
            $bleiben[] = $b;
        }
    }
    $neu_belege = tsvp_store_uploads('belege', max(0, 10 - count($bleiben)));
    if ($neu_belege === null) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'upload']);
    }

    $felder = [];
    if ($zweck !== (string) $row->zweck) {
        $felder[] = 'Zweck „' . $row->zweck . '“ → „' . $zweck . '“';
    }
    if ($empf !== (string) $row->empfaenger) {
        $felder[] = 'Empfänger*in ' . $row->empfaenger . ' → ' . $empf;
    }
    if ($iban !== (string) $row->iban) {
        $felder[] = 'IBAN …' . substr((string) $row->iban, -4) . ' → …' . substr($iban, -4);
    }
    $fmt = function ($p) { return ($p['datum'] ? tsvp_datum($p['datum']) . ' ' : '') . $p['text'] . ' ' . tsvp_money($p['betrag']); };
    $a_txt = array_map($fmt, $alt);
    $n_txt = array_map($fmt, $pos);
    foreach (array_diff($a_txt, $n_txt) as $t) {
        $felder[] = 'Position entfernt/geändert: ' . $t;
    }
    foreach (array_diff($n_txt, $a_txt) as $t) {
        $felder[] = 'Position neu: ' . $t;
    }
    if ($beschr !== (string) $row->beschreibung) {
        $felder[] = 'Beschreibung geändert';
    }
    foreach ($entfernt as $b) {
        $felder[] = 'Datei entfernt: ' . $b['name'];
    }
    foreach ($neu_belege as $b) {
        $felder[] = 'Datei hinzugefügt: ' . $b['name'];
    }
    if (!$felder) {
        tsvp_redirect(['bereich' => 'auszahlungen', 'id' => $id, 'tsvp_msg' => 'korr_nichts']);
    }
    if (abs((float) $row->betrag - $betrag) > 0.001) {
        $felder[] = 'Betrag ' . tsvp_money($row->betrag) . ' → ' . tsvp_money($betrag);
    }
    $grund = mb_substr(sanitize_text_field(tsvp_post('grund')), 0, 200);
    $wpdb->update(tsvp_t('antraege'), [
        'zweck'        => $zweck,
        'empfaenger'   => $empf,
        'iban'         => $iban,
        'positionen'   => wp_json_encode($pos),
        'betrag'       => $betrag,
        'beschreibung' => $beschr,
        'belege'       => wp_json_encode(array_values(array_merge($bleiben, $neu_belege))),
        'beleg_datei'  => '',   // alter Einzelbeleg steckt jetzt in der Liste
        'beleg_name'   => '',
        'korrekturen'  => tsvp_korrektur_speichern_log('antraege', $row, $felder, $grund, $u),
    ], ['id' => $id]);
    foreach ($entfernt as $b) {
        tsvp_delete_file($b['datei']);
    }
    tsvp_korrektur_mail($row, 'Dein Auszahlungsantrag', tsvp_page_url(['bereich' => 'auszahlungen', 'id' => $id]), $felder, $grund, $u);
    tsvp_redirect(['bereich' => 'auszahlungen', 'id' => $id, 'tsvp_msg' => 'korr_ok']);
}
