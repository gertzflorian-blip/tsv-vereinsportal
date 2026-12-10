<?php
/**
 * Export von Aufnahmeanträgen als Excel-Datei im Format der Importvorlage von WISO MeinVerein
 * („MV365-DatenImport-Neu-Vorlage.xlsx“, Listen → Mitglieder & Kontakte → + Hinzufügen → Mitglieder importieren).
 *
 * Spaltenüberschriften und Auswahlwerte genau wie in der Vorlage – nicht ändern, sonst erkennt MeinVerein sie nicht.
 * Die .xlsx-Datei wird ohne Zusatzbibliothek direkt zusammengesetzt (ZipArchive).
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_mv_spalten()
{
    return [
        'Mitgliedsnr.', 'Anrede', 'Titel', 'Vorname', 'Nachname', 'Telefon', 'Mobil', 'E-Mail', 'Strasse & Hausnr.', 'PLZ', 'Ort', 'Land',
        'Geburtstag', 'Mitglied seit', 'Ebene 1', 'Ebene 2', 'Ebene 3', 'Ehrenmitglied', 'Status', 'Mitglied bis',
        'Beitrag (Bezeichnung)', 'Beitrag (Typ)', 'Beitrag (Betrag)', 'Beitrag (Zeitraum)', 'Beitrag (Fälligkeit)', 'Notizen',
        'Geschlecht', 'Familienstand', 'Zahlungsart', 'IBAN', 'Kontoinhaber', 'SEPA-Mandat erteilt', 'Mandatsreferenz',
        'Art des Mandats', 'Art der nächsten Lastschrift', 'Mandat erteilt am', 'Letzte Verwendung',
        'Individuelles Feld 1', 'Individuelles Feld 2', 'Individuelles Feld 3', 'Individuelles Feld 4', 'Individuelles Feld 5',
    ];
}

/**
 * Sportart aus dem Aufnahmeformular → Abteilung (Ebene 1) in MeinVerein.
 * Namen genau wie unter MeinVerein → Vereinsstruktur.
 */
function tsvp_mv_ebene($sportart)
{
    $map = apply_filters('tsvp_mv_ebenen', [
        'Prävention + Reha'    => 'Koronarsport',
        'Reha- Koronarsport'   => 'Koronarsport',
        'Rehasport'            => 'Koronarsport',
        'Eltern / Kind Turnen' => ['Turnen', 'Eltern-Kind Turnen'],
    ]);
    $e = $map[$sportart] ?? $sportart;
    return is_array($e) ? $e[0] : $e;
}

/** Unterabteilung (Ebene 2) in MeinVerein, falls die Sportart eindeutig dazu gehört – sonst leer. */
function tsvp_mv_ebene2($sportart)
{
    $map = apply_filters('tsvp_mv_ebenen2', [
        'Eltern / Kind Turnen' => 'Eltern-Kind Turnen',
    ]);
    return $map[$sportart] ?? '';
}

/**
 * Bezeichnung des Beitrags in MeinVerein je Beitragsart – muss genau so heißen wie dort angelegt.
 * Vorerst die Namen aus der Beitragsordnung (§ 12 der Satzung).
 */
function tsvp_mv_beitrag_name($art)
{
    // Bezeichnungen wie unter „Beiträge & Spenden“ in MeinVerein
    $namen = apply_filters('tsvp_mv_beitrag_namen', [
        'jahr'      => '01. Jahresbeitrag',
        'ek_eltern' => '04. Eltern/Kind Turnen - Erwachsener',
        'ek_kind'   => '05. Eltern/Kind Turnen - Kind',
        'gebuehr'   => '03. Aufnahmegebühr',
        // unterjähriger Eintritt (anteiliger Erstbeitrag)
        'u_85'        => '08.1 Kind bis einschl. 14 Jahre',
        'u_95'        => '08.2 Kind bis einschl. 17 Jahre',
        'u_115'       => '08.3 Erwachsener',
        'u_ek_kind'   => '08.4 Eltern/Kind - Kind',
        'u_ek_eltern' => '08.5 Eltern/Kind - Eltern',
    ]);
    return $namen[$art] ?? '01. Jahresbeitrag';
}

/**
 * Beitragsspalten für eine Person: regelmäßiger Jahresbeitrag (ab dem Folgejahr, fällig 01.01.)
 * + Text zum anteiligen Erstbeitrag im Eintrittsjahr für die Notizen.
 * $art: 'ek_eltern' | 'ek_kind' | null (dann nach Alter); $gebuehr: Aufnahmegebühr mit abrechnen.
 */
function tsvp_mv_beitrag($art, $geb, $beginn, $gebuehr)
{
    if (!preg_match('/^(\d{4})-(\d{2})/', (string) $beginn, $m)) {
        return [[], ''];
    }
    $jahr  = (int) $m[1];
    $monat = (int) $m[2];
    if ($art === 'ek_eltern' || $art === 'ek_kind') {
        $jb = $folge = $art === 'ek_eltern' ? 60 : 48;
        $name = tsvp_mv_beitrag_name($art);
    } else {
        $jb    = $geb ? tsvp_aufnahme_grundbeitrag($geb, $jahr) : null;
        $folge = $geb ? tsvp_aufnahme_grundbeitrag($geb, $jahr + 1) : null;
        if ($jb === null || $folge === null) {
            return [[], 'Beitrag: Geburtsdatum fehlt – bitte von Hand zuordnen.'];
        }
        $name = tsvp_mv_beitrag_name('jahr');
    }
    $unter = tsvp_mv_beitrag_name('u_' . ($art === 'ek_eltern' || $art === 'ek_kind' ? $art : $jb));
    $anteil = round($jb / 12 * (12 - $monat + 1), 2);
    $erst   = $anteil + ($gebuehr ? 20 : 0);
    $geld   = function ($x) { return number_format($x, 2, ',', '.') . ' €'; };
    $notiz  = 'Erstbeitrag ' . $jahr . ': ' . $geld($erst) . ' – einmalig einziehen: „' . $unter . '“ ' . $geld($anteil)
        . ' (anteilig ab ' . sprintf('%02d', $monat) . '/' . $jahr . ')'
        . ($gebuehr ? ' + „' . tsvp_mv_beitrag_name('gebuehr') . '“ 20,00 €' : '') . '.';
    return [[
        'Beitrag (Bezeichnung)' => $name,
        'Beitrag (Typ)'         => 'Standardbeitrag',
        'Beitrag (Betrag)'      => $folge,
        'Beitrag (Zeitraum)'    => 'Jährlich',
        'Beitrag (Fälligkeit)'  => sprintf('%04d-01-01', $jahr + 1),
    ], $notiz];
}

/** YYYY-MM-DD → DateTime (oder null) */
function tsvp_mv_datum($s)
{
    $s = trim((string) $s);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
        return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    }
    if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $s, $m)) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    return null;
}

/** Zeilen (je Spaltenname => Wert) für einen Antrag: Antragsteller/in und ggf. das Kind (Eltern/Kind-Turnen). */
function tsvp_mv_zeilen($e)
{
    $d  = (array) ($e['daten'] ?? []);
    $p  = (array) ($d['person'] ?? []);
    $k  = (array) ($d['kind'] ?? []);
    $s  = (array) ($d['sepa'] ?? []);
    $c  = (array) ($d['consents'] ?? []);
    $sports = array_values((array) ($e['sportarten'] ?? []));
    $iban = strtoupper(preg_replace('/\s+/', '', (string) ($s['iban'] ?? '')));
    $eingang = !empty($e['eingegangen']) ? wp_date('d.m.Y', strtotime($e['eingegangen'])) : '';
    $notiz = trim('Online-Aufnahmeantrag' . ($eingang ? ' vom ' . $eingang : '')
        . (count($sports) > 1 || ($sports && tsvp_mv_ebene($sports[0]) !== $sports[0]) ? '. Sportart laut Antrag: ' . implode(', ', $sports) : '')
        . '. Fotos/Videos: ' . (!empty($c['fotos']) ? 'ja' : 'nein') . '.');

    $basis = [
        'Telefon'           => (string) ($p['telefon'] ?? ($e['telefon'] ?? '')),
        'E-Mail'            => (string) ($p['email'] ?? ($e['email'] ?? '')),
        'Strasse & Hausnr.' => (string) ($p['strasse'] ?? ''),
        'PLZ'               => (string) ($p['plz'] ?? ''),
        'Ort'               => (string) ($p['ort'] ?? ''),
        'Land'              => 'Deutschland',
        'Mitglied seit'     => tsvp_mv_datum($e['mitglied_beginn'] ?? ($d['mitgliedBeginn'] ?? '')),
        'Ebene 1'           => isset($sports[0]) ? tsvp_mv_ebene($sports[0]) : '',
        'Ebene 2'           => isset($sports[0]) ? tsvp_mv_ebene2($sports[0]) : '',
        'Ehrenmitglied'     => 'Nein',
        'Status'            => 'Aktiv',
        'Notizen'           => $notiz,
    ];
    if ($iban !== '') {
        $basis += [
            'Zahlungsart'                  => 'per Lastschrift',
            'IBAN'                         => $iban,          // BIC wird von MeinVerein selbst ergänzt
            'Kontoinhaber'                 => (string) ($s['inhaber'] ?? ''),
            'SEPA-Mandat erteilt'          => 'ja',
            'Art des Mandats'              => 'Bis auf Wideruf',   // Schreibweise wie in der Vorlage
            'Art der nächsten Lastschrift' => 'Erste Lastschrift',
            'Mandat erteilt am'            => tsvp_mv_datum($s['datum'] ?? '') ?: tsvp_mv_datum(substr((string) ($e['eingegangen'] ?? ''), 0, 10)),
        ];
    }
    $ek      = $sports && !array_diff($sports, ['Eltern / Kind Turnen']);
    $beginn  = tsvp_mv_datum($e['mitglied_beginn'] ?? ($d['mitgliedBeginn'] ?? ''));
    list($b_spalten, $b_notiz) = tsvp_mv_beitrag($ek ? 'ek_eltern' : null, tsvp_mv_datum($p['gebDatum'] ?? ''), $beginn, true);
    $eltern = $basis;
    $eltern['Notizen'] = trim($notiz . ' ' . $b_notiz);
    $zeilen = [$eltern + $b_spalten + [
        'Vorname'    => (string) ($p['vorname'] ?? ($e['vorname'] ?? '')),
        'Nachname'   => (string) ($p['name'] ?? ($e['nachname'] ?? '')),
        'Geburtstag' => tsvp_mv_datum($p['gebDatum'] ?? ''),
    ]];
    if (trim((string) ($k['vorname'] ?? '')) !== '') {
        $kind = $basis;
        if (trim((string) ($k['strasse'] ?? '')) !== '') {
            $kind['Strasse & Hausnr.'] = (string) $k['strasse'];
            $kind['PLZ'] = (string) ($k['plz'] ?? '');
            $kind['Ort'] = (string) ($k['ort'] ?? '');
        }
        list($k_spalten, $k_notiz) = tsvp_mv_beitrag($ek ? 'ek_kind' : null, tsvp_mv_datum($k['gebDatum'] ?? ''), $beginn, false);
        $kind['Notizen'] = trim('Kind von ' . trim(($p['vorname'] ?? '') . ' ' . ($p['name'] ?? '')) . '. ' . $notiz . ' ' . $k_notiz);
        $zeilen[] = $kind + $k_spalten + [
            'Vorname'    => (string) $k['vorname'],
            'Nachname'   => (string) (($k['name'] ?? '') !== '' ? $k['name'] : ($p['name'] ?? '')),
            'Geburtstag' => tsvp_mv_datum($k['gebDatum'] ?? ''),
        ];
    }
    return $zeilen;
}

/** Spaltennummer → Excel-Buchstaben (0 → A) */
function tsvp_mv_spalte($i)
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }
    return $s;
}

/** Minimal-xlsx erzeugen; Datumsspalten als echte Excel-Daten. Liefert Pfad der Temp-Datei. */
function tsvp_mv_xlsx($zeilen)
{
    $spalten = tsvp_mv_spalten();
    $datum   = ['Geburtstag', 'Mitglied seit', 'Mitglied bis', 'Beitrag (Fälligkeit)', 'Mandat erteilt am', 'Letzte Verwendung'];
    $x = function ($v) {
        return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    };
    $rows = '';
    $alle = array_merge([array_combine($spalten, $spalten)], $zeilen);
    foreach ($alle as $r => $z) {
        $rows .= '<row r="' . ($r + 1) . '">';
        foreach ($spalten as $i => $name) {
            $v = $z[$name] ?? '';
            if ($v === '' || $v === null) {
                continue;
            }
            $ref = tsvp_mv_spalte($i) . ($r + 1);
            if ($r > 0 && in_array($name, $datum, true) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
                $serial = (int) ((gmmktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]) - gmmktime(0, 0, 0, 12, 30, 1899)) / 86400);
                $rows .= '<c r="' . $ref . '" s="1"><v>' . $serial . '</v></c>';
            } else {
                $rows .= '<c r="' . $ref . '" t="inlineStr"' . ($r === 0 ? ' s="2"' : '') . '><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
            }
        }
        $rows .= '</row>';
    }
    $dateien = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Tabelle1" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd.mm.yyyy"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf/><xf numFmtId="164" applyNumberFormat="1"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="42" width="18" customWidth="1"/></cols><sheetData>' . $rows . '</sheetData></worksheet>',
    ];
    $tmp = wp_tempnam('meinverein.xlsx');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    foreach ($dateien as $name => $inhalt) {
        $zip->addFromString($name, $inhalt);
    }
    $zip->close();
    return $tmp;
}

/** Download (aus tsvp_handle_download): ausgewählte Anträge als MeinVerein-Importdatei. Nur Vorstand. */
function tsvp_mv_export($u)
{
    if (!tsvp_is_vorstand($u)) {
        wp_die('Kein Zugriff.', 'Vereinsportal', ['response' => 403]);
    }
    if (!class_exists('ZipArchive')) {
        wp_die('Auf dem Server fehlt die ZIP-Funktion, die für Excel-Dateien gebraucht wird.', 'Vereinsportal', ['response' => 500]);
    }
    $zeilen = [];
    $ids = [];
    foreach (tsvp_aufnahme_ids($_GET['ids'] ?? []) as $id) {
        $e = tsvp_aufnahme_get($id);
        if ($e) {
            $zeilen = array_merge($zeilen, tsvp_mv_zeilen($e));
            $ids[] = $id;
        }
    }
    if (!$zeilen) {
        wp_die('Keine Anträge ausgewählt.', 'Vereinsportal', ['response' => 404, 'link_url' => tsvp_link(['bereich' => 'aufnahmen']), 'link_text' => 'Zurück']);
    }
    foreach ($ids as $id) {
        tsvp_aufnahme_aendern($id, function (&$e) use ($u) {
            $e['mv_export'] = ['am' => date('c'), 'von' => $u->name];
        });
    }
    $tmp = tsvp_mv_xlsx($zeilen);
    while (ob_get_level()) {
        ob_end_clean();
    }
    nocache_headers();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="MeinVerein-Import_' . wp_date('Y-m-d', time()) . '.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    header('X-Content-Type-Options: nosniff');
    readfile($tmp);
    @unlink($tmp);
    exit;
}
