<?php
/**
 * Gruppen aus dem Hallenplan je Person: Welche Trainingsgruppen leitet jemand?
 * Die Lizenz hängt an der Person (bei mehreren Lizenzen: Auswahl je Gruppe).
 * Daraus wird die Übungsleiter-Abrechnung vorausgefüllt.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Gespeicherte Zuordnung: [['b' => Belegungs-ID, 'lz' => Lizenz-Schlüssel oder ''], …] */
function tsvp_person_gruppen($p)
{
    $out = [];
    foreach ((array) json_decode((string) ($p->gruppen ?? ''), true) as $g) {
        if (is_array($g) && !empty($g['b'])) {
            $out[] = ['b' => (string) $g['b'], 'lz' => (string) ($g['lz'] ?? '')];
        }
    }
    return $out;
}

/** Name einer Belegung, wie im Hallenplan. */
function tsvp_gruppe_name($b)
{
    return trim((string) ($b['gruppe'] ?? '')) ?: trim((string) ($b['nutzer'] ?? 'TSV'));
}

/** Alle TSV-Belegungen aus dem Hallenplan: id => Belegung (mit „label“ und „abteilung“). */
function tsvp_hallen_tsv_gruppen($d = null)
{
    $d = $d ?: (function_exists('tsvp_hallen_daten') ? tsvp_hallen_daten() : null);
    if (!$d) {
        return [];
    }
    $tage = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    $out  = [];
    foreach ($d['belegungen'] as $b) {
        if (($b['art'] ?? '') !== 'tsv' || empty($b['id'])) {
            continue;
        }
        $b['name']      = tsvp_gruppe_name($b);
        $b['ortname']   = function_exists('tsvp_hallen_ortname') ? tsvp_hallen_ortname($d, $b['ort'] ?? '') : ($b['ort'] ?? '');
        $b['abteilung'] = (function_exists('tsvp_hallen_abteilung') ? tsvp_hallen_abteilung($b) : '') ?: 'Sonstige';
        $b['label']     = ($tage[(int) ($b['tag'] ?? 0)] ?? '') . ' ' . ($b['von'] ?? '') . '–' . ($b['bis'] ?? '') . ' · ' . $b['name'] . ' · ' . $b['ortname']
            . (!empty($b['saison']) ? ' (' . tsvp_gruppe_saison_text($b['saison']) . ')' : '');
        $out[(string) $b['id']] = $b;
    }
    uasort($out, function ($a, $b) {
        return [$a['abteilung'], (int) $a['tag'], $a['von']] <=> [$b['abteilung'], (int) $b['tag'], $b['von']];
    });
    return $out;
}

function tsvp_gruppe_saison_text($saison)
{
    list($v, $b) = array_pad(explode('/', (string) $saison), 2, '');
    $f = function ($md) {
        $p = explode('-', $md);
        return count($p) === 2 ? (int) $p[1] . '.' . (int) $p[0] . '.' : $md;
    };
    return 'nur ' . $f($v) . '–' . $f($b);
}

/** Zugeordnete Gruppen einer Person mit Hallenplan-Daten; nicht mehr vorhandene werden markiert. */
function tsvp_gruppen_aufgeloest($p, $alle = null)
{
    $alle = $alle ?? tsvp_hallen_tsv_gruppen();
    $out  = [];
    foreach (tsvp_person_gruppen($p) as $g) {
        if (isset($alle[$g['b']])) {
            $out[] = $alle[$g['b']] + ['lz' => $g['lz'], 'fehlt' => false];
        } else {
            $out[] = ['id' => $g['b'], 'lz' => $g['lz'], 'name' => 'Gruppe nicht mehr im Hallenplan', 'label' => 'Gruppe nicht mehr im Hallenplan', 'fehlt' => true];
        }
    }
    return $out;
}

/**
 * Spalten für die Abrechnung: Belegungen mit gleichem Gruppennamen (z. B. Sommer- und Winterzeit)
 * werden zu einer Spalte zusammengefasst. Je Spalte: name, lz, zeiten (Belegungen).
 */
/** Abteilungen einer Person: Hauptabteilung zuerst, dann die von Hand eingetragenen weiteren (als Übungsleiter). */
function tsvp_person_abteilungen($p)
{
    $alle = (array) tsvp_abteilungen();
    $out  = [];
    if (!empty($p->abteilung_id) && isset($alle[(int) $p->abteilung_id])) {
        $out[] = (int) $p->abteilung_id;
    }
    foreach ((array) json_decode((string) ($p->abteilungen_weitere ?? ''), true) as $a) {
        $a = (int) $a;
        if ($a && isset($alle[$a]) && !in_array($a, $out, true)) {
            $out[] = $a;
        }
    }
    return $out;
}

/** Vorstandsmitglied, das in mindestens einer Abteilung als Übungsleiter eingetragen ist (rechnet dort normal ab). */
function tsvp_vorstand_als_ul($p)
{
    return ($p->rolle ?? '') === 'vorstand' && !empty(tsvp_person_abteilungen($p));
}

/** Rechnet die Person (zusätzlich) als Übungsleiter in dieser Abteilung ab? */
function tsvp_person_auch_in($p, $abteilung)
{
    return $abteilung && in_array((int) $abteilung, array_map('intval', (array) json_decode((string) ($p->abteilungen_weitere ?? ''), true)), true);
}

/** „ · auch Turnen, Schwimmen“ für Listen (leer, wenn keine weiteren Abteilungen). */
function tsvp_person_weitere_text($p)
{
    $w = array_slice(tsvp_person_abteilungen($p), empty($p->abteilung_id) ? 0 : 1);
    return $w ? ' · auch ' . implode(', ', array_map('tsvp_abteilung_name', $w)) : '';
}

/** Zu welcher der Abteilungen der Person gehört eine Gruppe aus dem Hallenplan? (sonst Hauptabteilung) */
function tsvp_gruppe_abteilung_id($g, $abts)
{
    $norm = function ($s) { return preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower((string) $s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'])); };
    $n = $norm($g['abteilung'] ?? '');
    foreach ($abts as $a) {
        $m = $norm(tsvp_abteilung_name($a));
        if ($n !== '' && $m !== '' && ($n === $m || strpos($n, $m) !== false || strpos($m, $n) !== false)) {
            return (int) $a;
        }
    }
    return (int) ($abts[0] ?? 0);
}

function tsvp_abr_spalten($p, $abteilung = 0)
{
    $spalten = [];
    $abts = tsvp_person_abteilungen($p);
    $filter = $abteilung && count($abts) > 1;   // mehrere Abteilungen: nur die Gruppen der gewählten
    foreach (tsvp_gruppen_aufgeloest($p) as $g) {
        if (!empty($g['fehlt'])) {
            continue;
        }
        if ($filter && tsvp_gruppe_abteilung_id($g, $abts) !== (int) $abteilung) {
            continue;
        }
        $key = mb_strtolower(trim($g['name']));
        if (!isset($spalten[$key])) {
            $spalten[$key] = ['name' => $g['name'], 'lz' => $g['lz'], 'zeiten' => []];
        }
        $spalten[$key]['zeiten'][] = $g;
    }
    return array_values($spalten);
}

/** Stundensatz und Lizenz-Bezeichnung für eine Gruppe der Person. */
function tsvp_gruppe_satz($p, $lz, $abteilung = 0)
{
    $liste = tsvp_person_lizenzen($p, $abteilung);
    foreach ($liste as $q) {
        if ($lz !== '' && $q[0] === $lz) {
            return [(float) $q[2], $q[1]];
        }
    }
    return $liste ? [(float) $liste[0][2], $liste[0][1]] : [(float) ($p->stundensatz ?? 0), ''];
}

/** Gesetzliche Feiertage in NRW: Y-m-d => Name. */
function tsvp_feiertage_nrw($jahr)
{
    $jahr = (int) $jahr;
    // Ostersonntag (gregorianisch, Anonymer Algorithmus)
    $a = $jahr % 19; $b = intdiv($jahr, 100); $c = $jahr % 100; $d = intdiv($b, 4); $e = $b % 4;
    $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $monat = intdiv($h + $l - 7 * $m + 114, 31); $tag = (($h + $l - 7 * $m + 114) % 31) + 1;
    $ostern = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $jahr, $monat, $tag));
    $rel = function ($n) use ($ostern) {
        return $ostern->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
    };
    $f = [
        "$jahr-01-01" => 'Neujahr',
        $rel(-2)      => 'Karfreitag',
        $rel(1)       => 'Ostermontag',
        "$jahr-05-01" => 'Tag der Arbeit',
        $rel(39)      => 'Christi Himmelfahrt',
        $rel(50)      => 'Pfingstmontag',
        $rel(60)      => 'Fronleichnam',
        "$jahr-10-03" => 'Tag der Deutschen Einheit',
        "$jahr-11-01" => 'Allerheiligen',
        "$jahr-12-25" => '1. Weihnachtstag',
        "$jahr-12-26" => '2. Weihnachtstag',
    ];
    ksort($f);
    return $f;
}

/** Schulferien NRW (Ferienordnung des Schulministeriums): [[von, bis, Name], …] */
function tsvp_schulferien_nrw()
{
    return apply_filters('tsvp_schulferien_nrw', [
        ['2025-10-13', '2025-10-25', 'Herbstferien'],
        ['2025-12-22', '2026-01-06', 'Weihnachtsferien'],
        ['2026-03-30', '2026-04-11', 'Osterferien'],
        ['2026-05-26', '2026-05-26', 'Pfingstferien'],
        ['2026-07-20', '2026-09-01', 'Sommerferien'],
        ['2026-10-17', '2026-10-31', 'Herbstferien'],
        ['2026-12-23', '2027-01-06', 'Weihnachtsferien'],
        ['2027-03-22', '2027-04-03', 'Osterferien'],
        ['2027-05-18', '2027-05-18', 'Pfingstferien'],
        ['2027-07-19', '2027-08-31', 'Sommerferien'],
        ['2027-10-23', '2027-11-06', 'Herbstferien'],
        ['2027-12-24', '2028-01-08', 'Weihnachtsferien'],
    ]);
}

/**
 * Daten für die Abrechnung (Vorausfüllen und Hinweise), als JSON fürs Formular:
 * Gruppen der Person, Sperrungen/Absagen/Einzeltermine, Feiertage und Ferien.
 */
function tsvp_abr_kalender_daten($u, $gruppen, $abteilung = 0)
{
    $d     = function_exists('tsvp_hallen_daten') ? tsvp_hallen_daten() : null;
    $jahr  = (int) current_time('Y');
    $out   = ['gruppen' => [], 'sperrungen' => [], 'absagen' => [], 'feiertage' => [], 'ferien' => tsvp_schulferien_nrw(), 'heute' => current_time('Y-m-d')];
    foreach ($gruppen as $sp) {
        $satz = !empty($u->minijob) ? (float) ($u->minijob_satz ?? 0) : tsvp_gruppe_satz($u, $sp['lz'], $abteilung)[0];
        $zeiten = [];
        foreach ($sp['zeiten'] as $g) {
            $zeiten[] = [
                'id'     => (string) ($g['id'] ?? ''),
                'tag'    => isset($g['tag']) ? (int) $g['tag'] : -1,
                'von'    => (string) ($g['von'] ?? ''),
                'bis'    => (string) ($g['bis'] ?? ''),
                'ort'    => (string) ($g['ort'] ?? ''),
                'teile'  => array_values((array) ($g['teile'] ?? [])),
                'saison' => (string) ($g['saison'] ?? ''),
            ];
        }
        $out['gruppen'][] = ['name' => $sp['name'], 'satz' => $satz, 'zeiten' => $zeiten];
    }
    if ($d) {
        foreach ($d['sperrungen'] as $s) {
            $out['sperrungen'][] = [
                'orte' => array_values((array) ($s['orte'] ?? [])), 'von' => (string) ($s['von'] ?? ''), 'bis' => (string) (($s['bis'] ?? '') ?: ($s['von'] ?? '')),
                'zeitVon' => (string) ($s['zeitVon'] ?? ''), 'zeitBis' => (string) ($s['zeitBis'] ?? ''), 'teile' => array_values((array) ($s['teile'] ?? [])), 'grund' => (string) ($s['grund'] ?? ''),
            ];
        }
        foreach ($d['absagen'] as $x) {
            $out['absagen'][] = ['belegung' => (string) ($x['belegung'] ?? ''), 'datum' => (string) ($x['datum'] ?? '')];
        }
    }
    foreach ([$jahr - 1, $jahr, $jahr + 1] as $j) {
        $out['feiertage'] += tsvp_feiertage_nrw($j);
    }
    return $out;
}

/** Personen-Formular: Gruppen aus dem Hallenplan zuordnen (Zeilen mit Dropdown). */
function tsvp_view_person_gruppen($p)
{
    $alle = tsvp_hallen_tsv_gruppen();
    $zug  = $p ? tsvp_person_gruppen($p) : [];
    $liz  = $p ? tsvp_person_lizenzen($p) : [];
    $optionen = function ($wahl) use ($alle) {
        $html = '<option value="">– Gruppe wählen –</option>';
        $abt  = null;
        foreach ($alle as $id => $b) {
            if ($b['abteilung'] !== $abt) {
                $html .= ($abt !== null ? '</optgroup>' : '') . '<optgroup label="' . esc_attr($b['abteilung']) . '">';
                $abt = $b['abteilung'];
            }
            $html .= '<option value="' . esc_attr($id) . '"' . selected($wahl, $id, false) . '>' . esc_html($b['label']) . '</option>';
        }
        if ($wahl !== '' && !isset($alle[$wahl])) {
            $html .= ($abt !== null ? '</optgroup>' : '') . '<option value="' . esc_attr($wahl) . '" selected>Gruppe nicht mehr im Hallenplan</option>';
            $abt = null;
        }
        return $html . ($abt !== null ? '</optgroup>' : '');
    };
    $liz_optionen = function ($wahl) use ($liz) {
        $html = '';
        foreach ($liz as $i => $q) {
            $html .= '<option value="' . esc_attr($i === 0 ? '' : $q[0]) . '"' . selected($wahl, $i === 0 ? '' : $q[0], false) . '>' . esc_html($q[1] . ' – ' . tsvp_money($q[2])) . '</option>';
        }
        return $html;
    };
    $mit_liz = count($liz) > 1;
    ?>
    <div class="tsvp-lizenzen tsvp-pgruppen" data-pgruppen>
        <div class="tsvp-lizenzen__titel"><strong>Gruppen aus dem Hallenplan</strong>
            <small class="tsvp-muted">Welche Gruppen leitet die Person? Daraus wird die Abrechnung vorausgefüllt. Abgerechnet wird mit der Lizenz der Person<?php echo $mit_liz ? ' – bei mehreren Lizenzen wählst du sie je Gruppe' : ''; ?>.</small></div>
        <?php if (!$alle) : ?>
            <p class="tsvp-muted tsvp-small">Im Hallenplan sind noch keine TSV-Gruppen eingetragen.</p>
        <?php endif; ?>
        <input type="hidden" name="gruppen_feld" value="1">
        <div data-pgruppen-zeilen>
            <?php foreach (array_merge($zug, [['b' => '', 'lz' => '']]) as $g) : $leer = $g['b'] === ''; ?>
                <div class="tsvp-pgruppen__zeile<?php echo $mit_liz ? ' tsvp-pgruppen__zeile--liz' : ''; ?>" data-pgruppe<?php echo $leer ? ' data-vorlage hidden' : ''; ?>>
                    <select name="gruppe_b[]" aria-label="Gruppe aus dem Hallenplan"<?php echo $leer ? ' disabled' : ''; ?>><?php echo $optionen($g['b']); // phpcs:ignore -- oben escaped ?></select>
                    <?php if ($mit_liz) : ?>
                        <select name="gruppe_lz[]" aria-label="Lizenz für diese Gruppe"<?php echo $leer ? ' disabled' : ''; ?>><?php echo $liz_optionen($g['lz']); // phpcs:ignore ?></select>
                    <?php else : ?>
                        <input type="hidden" name="gruppe_lz[]" value=""<?php echo $leer ? ' disabled' : ''; ?>>
                    <?php endif; ?>
                    <button type="button" class="tsvp-iconbtn" data-pgruppe-weg aria-label="Gruppe entfernen"><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg></button>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($alle) : ?><button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-pgruppe-neu>+ Gruppe zuordnen</button><?php endif; ?>
    </div>
    <?php
}
