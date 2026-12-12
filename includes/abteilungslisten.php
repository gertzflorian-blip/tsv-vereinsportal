<?php
/**
 * Mitgliederlisten für die Abteilungsleitungen – aus der hochgeladenen MeinVerein-Liste
 * („Ebene 1“), je Abteilung als Excel-Datei, per E-Mail an die Abteilungsleitung.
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
function tsvp_abtl_daten()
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
    $rows = $wpdb->get_results('SELECT * FROM ' . tsvp_t('mitglieder') . ' ORDER BY nachname, vorname');
    foreach ($rows as $m) {
        $namen = array_unique(array_map('trim', explode(',', (string) $m->abteilung)));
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
    return ['abt' => $abt, 'fehlt' => $fehlt, 'zugeordnet' => $zugeordnet, 'alle' => $alle];
}

/** Excel-Datei der Mitglieder einer Abteilung; liefert den Pfad (Dateiname = Anzeigename). */
function tsvp_abtl_xlsx($name, $mitglieder)
{
    $kopf = ['Nr.', 'Nachname', 'Vorname', 'Geburtstag', 'Alter', 'E-Mail', 'Straße', 'PLZ', 'Ort', 'Mitglied seit', 'Mitglied bis', 'Abteilungen'];
    $datum = [3, 9, 10];
    $x = function ($v) {
        return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    };
    $heute = wp_date('Y-m-d', time());
    $zeilen = [];
    foreach ($mitglieder as $m) {
        $alter = '';
        if ($m->geburtstag) {
            $alter = (int) substr($heute, 0, 4) - (int) substr($m->geburtstag, 0, 4) - (substr($heute, 5) < substr($m->geburtstag, 5) ? 1 : 0);
        }
        $abts = implode(', ', array_filter(array_unique(array_map('trim', explode(',', (string) $m->abteilung))), function ($n) { return !tsvp_abtl_keine_abteilung($n); }));
        $zeilen[] = [$m->nr ?: '', $m->nachname, $m->vorname, (string) $m->geburtstag, $alter, $m->email, $m->strasse, $m->plz, $m->ort, (string) ($m->eintritt ?? ''), (string) $m->mitglied_bis, $abts];
    }
    $rows = '';
    foreach (array_merge([$kopf], $zeilen) as $r => $z) {
        $rows .= '<row r="' . ($r + 1) . '">';
        foreach ($z as $i => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $ref = tsvp_mv_spalte($i) . ($r + 1);
            if ($r > 0 && in_array($i, $datum, true) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $mm)) {
                $serial = (int) round((gmmktime(0, 0, 0, (int) $mm[2], (int) $mm[3], (int) $mm[1]) - gmmktime(0, 0, 0, 12, 30, 1899)) / 86400);
                $rows .= '<c r="' . $ref . '" s="1"><v>' . $serial . '</v></c>';
            } elseif ($r > 0 && is_int($v)) {
                $rows .= '<c r="' . $ref . '"><v>' . $v . '</v></c>';
            } else {
                $rows .= '<c r="' . $ref . '" t="inlineStr"' . ($r === 0 ? ' s="2"' : '') . '><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
            }
        }
        $rows .= '</row>';
    }
    $breiten = [7, 18, 16, 12, 7, 30, 26, 8, 16, 13, 13, 30];
    $cols = '';
    foreach ($breiten as $i => $b) {
        $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $b . '" customWidth="1"/>';
    }
    $letzte = tsvp_mv_spalte(count($kopf) - 1) . (count($zeilen) + 1);
    $blatt = mb_substr(preg_replace('#[\\\\/?*\[\]:]#', '', $name), 0, 31) ?: 'Mitglieder';
    $dateien = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $x($blatt) . '" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . $x(str_replace("'", "''", $blatt)) . '\'!$A$1:$' . preg_replace('/\d+$/', '', $letzte) . '$' . (count($zeilen) + 1) . '</definedName></definedNames></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd.mm.yyyy"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf/><xf numFmtId="164" applyNumberFormat="1"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>' . $cols . '</cols><sheetData>' . $rows . '</sheetData><autoFilter ref="A1:' . $letzte . '"/></worksheet>',
    ];
    $pfad = trailingslashit(get_temp_dir()) . tsvp_abtl_dateiname($name);
    $zip = new ZipArchive();
    $zip->open($pfad, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($dateien as $n => $inhalt) {
        $zip->addFromString($n, $inhalt);
    }
    $zip->close();
    return $pfad;
}

function tsvp_abtl_dateiname($name)
{
    $stand = get_option('tsvp_mitglieder_stand');
    $datum = $stand ? wp_date('Y-m-d', strtotime($stand['am'])) : wp_date('Y-m-d', time());
    return sanitize_file_name('Mitglieder_' . remove_accents(str_replace(['ß', ' '], ['ss', '_'], $name)) . '_' . $datum . '.xlsx');
}

/** Herunterladen (eine Abteilung) bzw. an die Abteilungsleitungen senden (ausgewählte). */
function tsvp_action_abtl_listen($u)
{
    $zurueck = ['bereich' => 'bescheinigungen', 'listen' => 1];
    if (!tsvp_darf_bescheinigungen($u) || !get_option('tsvp_mitglieder_stand')) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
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
    $d = tsvp_abtl_daten()['abt'];
    if (tsvp_post('was') === 'download') {
        $id = absint(tsvp_post('abt'));
        if (empty($d[$id]['mitglieder'])) {
            tsvp_redirect($zurueck + ['tsvp_msg' => 'abtl_leer']);
        }
        $pfad = tsvp_abtl_xlsx($d[$id]['name'], $d[$id]['mitglieder']);
        $inhalt = file_get_contents($pfad);
        @unlink($pfad);
        tsvp_besch_senden($inhalt, tsvp_abtl_dateiname($d[$id]['name']), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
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
        $pfad = tsvp_abtl_xlsx($a['name'], $a['mitglieder']);
        $an = [];
        foreach ($a['al'] as $al) {
            if (!is_email($al->email)) {
                continue;
            }
            $ok = tsvp_mail($al->email, 'Mitgliederliste ' . $a['name'], [
                'titel'    => 'Mitgliederliste ' . $a['name'],
                'name'     => strtok($al->name, ' '),
                'text'     => [
                    'anbei bekommst du die aktuelle Mitgliederliste deiner Abteilung als Excel-Datei.',
                    'Bitte behandle die Liste vertraulich: nur für die Arbeit in der Abteilung verwenden, nicht weitergeben und alte Fassungen löschen, sobald eine neue kommt.',
                ],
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
            $gesendet[$id] = ['am' => current_time('mysql', true), 'an' => implode(', ', $an), 'stand' => $stand['am']];
        }
    }
    update_option('tsvp_abtl_gesendet', $gesendet, false);
    tsvp_redirect($zurueck + ['tsvp_msg' => $fehler ? 'abtl_fehler' : 'abtl_gesendet', 'n' => $n]);
}

/** Bereich in den Bescheinigungen. */
function tsvp_abtl_box($u)
{
    $stand = get_option('tsvp_mitglieder_stand');
    if (!$stand) {
        return;
    }
    $daten = tsvp_abtl_daten();
    $gesendet = (array) get_option('tsvp_abtl_gesendet', []);
    ?>
    <details class="tsvp-card tsvp-abtl"<?php echo isset($_GET['listen']) ? ' open' : ''; ?>>
        <summary><strong>Mitgliederlisten für die Abteilungen</strong></summary>
        <p class="tsvp-small tsvp-muted">Aus der Mitgliederliste vom <?php echo esc_html(wp_date('d.m.Y', strtotime($stand['am']))); ?>, aufgeteilt nach „Ebene 1“. Wer in mehreren Abteilungen ist, steht in jeder Liste. Jede Abteilungsleitung bekommt nur die Liste ihrer Abteilung als Excel-Datei.</p>
        <form method="post" id="tsvp-abtl-senden">
            <?php tsvp_form_fields('abtl_listen'); ?><input type="hidden" name="was" value="senden">
        </form>
        <div class="tsvp-tablewrap">
        <table class="tsvp-table tsvp-abtl__tab">
            <thead><tr><th class="tsvp-abtl__wahl"><input type="checkbox" data-abtl-alle aria-label="Alle auswählen" checked></th><th>Abteilung</th><th>Mitglieder</th><th>Abteilungsleitung</th><th>Zuletzt geschickt</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($daten['abt'] as $id => $a) :
                $kann = $a['mitglieder'] && $a['al'];
                $g = $gesendet[$id] ?? null; ?>
                <tr>
                    <td class="tsvp-abtl__wahl"><?php if ($kann) : ?><input type="checkbox" name="abt[]" value="<?php echo (int) $id; ?>" form="tsvp-abtl-senden" data-abtl-wahl checked aria-label="<?php echo esc_attr($a['name']); ?> auswählen"><?php endif; ?></td>
                    <td data-label="Abteilung"><strong><?php echo esc_html($a['name']); ?></strong></td>
                    <td data-label="Mitglieder"><?php echo (int) count($a['mitglieder']); ?></td>
                    <td data-label="Abteilungsleitung"><?php echo $a['al'] ? esc_html(implode(', ', wp_list_pluck($a['al'], 'name'))) : '<span class="tsvp-muted">keine hinterlegt</span>'; ?></td>
                    <td data-label="Zuletzt geschickt"><?php echo $g ? esc_html(tsvp_datum_utc($g['am'], 'd.m.Y')) . ($g['stand'] !== $stand['am'] ? ' <span class="tsvp-muted">(ältere Liste)</span>' : '') : '<span class="tsvp-muted">–</span>'; ?></td>
                    <td class="tsvp-abtl__dl"><?php if ($a['mitglieder']) : ?><form method="post" target="_blank"><?php tsvp_form_fields('abtl_listen'); ?><input type="hidden" name="was" value="download"><input type="hidden" name="abt" value="<?php echo (int) $id; ?>"><button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm">Excel</button></form><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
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
            <button class="tsvp-btn tsvp-btn--primary" form="tsvp-abtl-senden" data-abtl-senden data-confirm="Mitgliederlisten jetzt an die Abteilungsleitungen der ausgewählten Abteilungen schicken?">An Abteilungsleitungen senden</button>
        </div>
    </details>
    <?php
}
