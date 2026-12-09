<?php
/**
 * Hallenplan: Erinnerung an alle Abteilungsleitungen 7 Tage vor einer Hallensperrung,
 * mit den betroffenen TSV-Gruppen und den weiteren bevorstehenden Sperrungen als Zusatzinfo.
 * Läuft täglich über WP-Cron. Jede Sperrung wird nur einmal erinnert.
 */

if (!defined('ABSPATH')) {
    exit;
}

const TSVP_HALLEN_VORLAUF = 7;    // Tage vor der Sperrung
const TSVP_HALLEN_AUSBLICK = 60;  // weitere Sperrungen: so viele Tage im Voraus

add_action('init', function () {
    if (!wp_next_scheduled('tsvp_hallen_erinnerung')) {
        $start = new DateTime('tomorrow 07:00', wp_timezone());
        wp_schedule_event($start->getTimestamp(), 'daily', 'tsvp_hallen_erinnerung');
    }
});
add_action('tsvp_hallen_erinnerung', 'tsvp_hallen_erinnerung_senden');

/** Gespeicherte Hallenplan-Daten (erst vorhanden, wenn im Portal einmal gespeichert wurde). */
function tsvp_hallen_daten()
{
    $json = tsvp_hallenplan_lesen();
    $d    = $json !== '' ? json_decode($json, true) : null;
    if (!is_array($d)) {
        return null;
    }
    foreach (['orte', 'belegungen', 'sperrungen', 'einzeltermine', 'absagen'] as $k) {
        $d[$k] = isset($d[$k]) && is_array($d[$k]) ? $d[$k] : [];
    }
    // Ältere Kurzform (Objekt je Ort) wird hier nicht ausgewertet
    if ($d['belegungen'] && !isset($d['belegungen'][0])) {
        $d['belegungen'] = [];
    }
    return $d;
}

function tsvp_hallen_min($t)
{
    $p = explode(':', (string) $t);
    return (int) $p[0] * 60 + (int) ($p[1] ?? 0);
}

/** Abteilung einer Belegung – wie im Hallenplan (fest eingetragen oder aus dem Gruppennamen). */
function tsvp_hallen_abteilung($b)
{
    if (!empty($b['abteilung'])) {
        return $b['abteilung'];
    }
    if (($b['art'] ?? '') !== 'tsv') {
        return '';
    }
    if (($b['ort'] ?? '') === 'bad') {
        return 'Schwimmen';
    }
    $text  = ($b['gruppe'] ?? '') . ' ' . ($b['hinweis'] ?? '');
    $regeln = [
        '/volley/i' => 'Volleyball', '/badminton/i' => 'Badminton', '/bogen/i' => 'Bogensport',
        '/schwimm|\bWK ?\d|bronze|wassergew|handicap|weiterf/i' => 'Schwimmen',
        '/fu(ß|ss)ball/iu' => 'Fußball', '/leichtathletik/i' => 'Leichtathletik',
        '/herzsport|orthop|reha|koronar/i' => 'Reha-Sport', '/turnen|gymnastik|senioren|spiel u/i' => 'Turnen',
    ];
    foreach ($regeln as $re => $abt) {
        if (preg_match($re, $text)) {
            return $abt;
        }
    }
    return '';
}

function tsvp_hallen_in_saison($b, DateTime $tag)
{
    if (empty($b['saison'])) {
        return true;
    }
    list($von, $bis) = array_pad(explode('/', $b['saison']), 2, '');
    $md = $tag->format('m-d');
    return $von <= $bis ? ($md >= $von && $md <= $bis) : ($md >= $von || $md <= $bis);
}

/** Betroffene TSV-Gruppen einer Sperrung: [['gruppe', 'abteilung', 'termine' => ['Mo 15.12. 17:00–18:30', …]], …] */
function tsvp_hallen_betroffen($d, $s)
{
    $tz     = wp_timezone();
    $start  = new DateTime($s['von'], $tz);
    $ende   = new DateTime($s['bis'] ?: $s['von'], $tz);
    $spVon  = !empty($s['zeitVon']) ? tsvp_hallen_min($s['zeitVon']) : 0;
    $spBis  = !empty($s['zeitBis']) ? tsvp_hallen_min($s['zeitBis']) : 1440;
    $spTeile = count((array) $s['orte']) === 1 ? (array) ($s['teile'] ?? []) : [];
    $tage   = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    $out    = [];
    for ($tag = clone $start, $n = 0; $tag <= $ende && $n < 120; $tag->modify('+1 day'), $n++) {
        $iso = $tag->format('Y-m-d');
        $wt  = ((int) $tag->format('N')) - 1;
        foreach ((array) $s['orte'] as $ort) {
            $kandidaten = [];
            foreach ($d['belegungen'] as $b) {
                if (($b['ort'] ?? '') === $ort && (int) ($b['tag'] ?? -1) === $wt && tsvp_hallen_in_saison($b, $tag)) {
                    $kandidaten[] = $b;
                }
            }
            foreach ($d['einzeltermine'] as $b) {
                if (($b['ort'] ?? '') === $ort && ($b['datum'] ?? '') === $iso) {
                    $kandidaten[] = $b;
                }
            }
            foreach ($kandidaten as $b) {
                if (($b['art'] ?? '') !== 'tsv') {
                    continue;
                }
                $a = tsvp_hallen_min($b['von'] ?? '0:00');
                $e = tsvp_hallen_min($b['bis'] ?? '0:00');
                $bt = (array) ($b['teile'] ?? []);
                $teileOk = !$bt || !$spTeile || array_intersect($bt, $spTeile);
                if (!($a < $spBis && $e > $spVon && $teileOk)) {
                    continue;
                }
                $abgesagt = false;
                foreach ($d['absagen'] as $x) {
                    if (($x['belegung'] ?? '') === ($b['id'] ?? '#') && ($x['datum'] ?? '') === $iso) {
                        $abgesagt = true;
                    }
                }
                if ($abgesagt) {
                    continue;
                }
                $name = ($b['gruppe'] ?? '') ?: ($b['nutzer'] ?? 'TSV');
                $key  = $name . '|' . $ort;
                if (!isset($out[$key])) {
                    $out[$key] = ['gruppe' => $name, 'abteilung' => tsvp_hallen_abteilung($b) ?: 'nicht zugeordnet', 'ort' => $ort, 'termine' => []];
                }
                $out[$key]['termine'][] = $tage[$wt] . ' ' . $tag->format('d.m.') . ', ' . $b['von'] . '–' . $b['bis'] . ' Uhr';
            }
        }
    }
    return array_values($out);
}

function tsvp_hallen_ortname($d, $id)
{
    foreach ($d['orte'] as $o) {
        if (($o['id'] ?? '') === $id) {
            return $o['name'] ?? $id;
        }
    }
    return $id;
}

function tsvp_hallen_zeit_text($s)
{
    $f = function ($iso) {
        $t = DateTime::createFromFormat('!Y-m-d', $iso);
        return $t ? ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) $t->format('w')] . ' ' . $t->format('d.m.Y') : $iso;
    };
    $tage = ($s['bis'] ?? '') && $s['bis'] !== $s['von'] ? $f($s['von']) . ' – ' . $f($s['bis']) : $f($s['von']);
    if (empty($s['zeitVon'])) {
        return $tage . ', ganztägig';
    }
    if ($s['zeitVon'] === '00:00') {
        return $tage . ', bis ' . $s['zeitBis'] . ' Uhr';
    }
    if (($s['zeitBis'] ?? '') === '23:59') {
        return $tage . ', ab ' . $s['zeitVon'] . ' Uhr';
    }
    return $tage . ', ' . $s['zeitVon'] . '–' . $s['zeitBis'] . ' Uhr';
}

/** Kurz für Listen: ['Sa 12.12. – So 13.12.', 'ganztägig'] (Jahr nur, wenn es nicht das aktuelle ist). */
function tsvp_hallen_wann_kurz($s)
{
    $jahr = current_time('Y');
    $f = function ($iso) use ($jahr) {
        $t = DateTime::createFromFormat('!Y-m-d', $iso);
        if (!$t) {
            return $iso;
        }
        return ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) $t->format('w')] . ' ' . $t->format($t->format('Y') === $jahr ? 'd.m.' : 'd.m.Y');
    };
    $tage = ($s['bis'] ?? '') && $s['bis'] !== $s['von'] ? $f($s['von']) . ' – ' . $f($s['bis']) : $f($s['von']);
    if (empty($s['zeitVon'])) {
        $uhr = 'ganztägig';
    } elseif ($s['zeitVon'] === '00:00') {
        $uhr = 'bis ' . $s['zeitBis'] . ' Uhr';
    } elseif (($s['zeitBis'] ?? '') === '23:59') {
        $uhr = 'ab ' . $s['zeitVon'] . ' Uhr';
    } else {
        $uhr = $s['zeitVon'] . '–' . $s['zeitBis'] . ' Uhr';
    }
    return [$tage, $uhr];
}

/** Gehört die Hallenplan-Abteilung zur Portal-Abteilung der Person? */
function tsvp_hallen_eigene($abt_hallen, $abt_portal)
{
    $a = mb_strtolower(trim($abt_hallen));
    $b = mb_strtolower(trim($abt_portal));
    return $a !== '' && $b !== '' && (strpos($a, $b) !== false || strpos($b, $a) !== false);
}

/** Mail-Inhalt für eine Abteilungsleitung. */
function tsvp_hallen_mail($d, $person, $faellig, $weitere, $test = false)
{
    $eigene = tsvp_abteilung_name($person->abteilung_id);
    $bloecke = [];
    $betrifft_mich = false;
    foreach ($faellig as $s) {
        $orte  = implode(', ', array_map(function ($o) use ($d) { return tsvp_hallen_ortname($d, $o); }, (array) $s['orte']));
        $zeilen = [];
        foreach (tsvp_hallen_betroffen($d, $s) as $g) {
            $mein = tsvp_hallen_eigene($g['abteilung'], $eigene);
            $betrifft_mich = $betrifft_mich || $mein;
            $zeilen[] = [
                'kopf'   => $g['gruppe'],
                'zusatz' => mb_strtolower($g['abteilung']) === mb_strtolower($g['gruppe']) ? '' : $g['abteilung'],
                'zeilen' => [implode(' · ', array_slice($g['termine'], 0, 6)) . (count($g['termine']) > 6 ? ' …' : '')],
                'hervor' => $mein,
            ];
        }
        usort($zeilen, function ($a, $b) { return (int) $b['hervor'] - (int) $a['hervor']; });
        list($wann, $uhr) = tsvp_hallen_wann_kurz($s);
        $bloecke[] = [
            'sperre'    => ['halle' => $orte, 'wann' => $wann . ', ' . $uhr, 'grund' => $s['grund'] ?? ''],
            'eintraege' => $zeilen ?: [['kopf' => 'Keine TSV-Gruppe betroffen']],
            'unter'     => $zeilen ? 'Ausfallende Trainingszeiten:' : '',
        ];
    }
    if ($weitere) {
        $zeilen = [];
        foreach ($weitere as $s) {
            $orte = implode(', ', array_map(function ($o) use ($d) { return tsvp_hallen_ortname($d, $o); }, (array) $s['orte']));
            $mein = false;
            $abts = [];
            foreach (tsvp_hallen_betroffen($d, $s) as $g) {
                $mein = $mein || tsvp_hallen_eigene($g['abteilung'], $eigene);
                $abts[$g['abteilung']] = true;
            }
            $abts = array_keys($abts);
            sort($abts);
            list($wann, $uhr) = tsvp_hallen_wann_kurz($s);
            $zeilen[] = [
                'kopf'   => $orte,
                'zeilen' => [
                    $wann . ', ' . $uhr . (!empty($s['grund']) ? ' · ' . $s['grund'] : ''),
                    'Betroffen: ' . ($abts ? implode(', ', $abts) : 'keine TSV-Abteilung'),
                ],
                'hervor' => $mein,
            ];
        }
        $bloecke[] = [
            'titel'  => $faellig ? 'Weitere bevorstehende Sperrungen' : 'Alle Sperrungen der nächsten ' . TSVP_HALLEN_AUSBLICK . ' Tage',
            'text'   => ($faellig ? 'Zur Info – alle Sperrungen der nächsten ' . TSVP_HALLEN_AUSBLICK . ' Tage. ' : '') . 'Gelb markiert: Gruppen deiner Abteilung sind betroffen.',
            'eintraege' => $zeilen,
        ];
    }
    if (!$faellig) {
        $titel = 'Übersicht: bevorstehende Hallensperrungen';
    } else {
        $erste = DateTime::createFromFormat('!Y-m-d', $faellig[0]['von']);
        $titel = count($faellig) === 1 ? 'Hallensperrung am ' . ($erste ? $erste->format('d.m.Y') : $faellig[0]['von']) : count($faellig) . ' bevorstehende Hallensperrungen';
    }
    return [
        'titel'   => ($test ? '[Test] ' : '') . $titel,
        'name'    => $person->name,
        'text'    => [
            !$faellig
                ? 'ab sofort bekommst du ' . TSVP_HALLEN_VORLAUF . ' Tage vor jeder Hallensperrung automatisch eine Erinnerung aus dem Vereinsportal. Hier zum Start eine Übersicht aller Sperrungen der nächsten ' . TSVP_HALLEN_AUSBLICK . ' Tage.'
                : ($betrifft_mich
                ? 'demnächst ist eine Halle gesperrt, in der Gruppen deiner Abteilung ' . $eigene . ' trainieren (gelb markiert). Bitte informiere die betroffenen Übungsleiter und Gruppen rechtzeitig.'
                : 'zur Info: Demnächst ist folgende Halle gesperrt. Gruppen deiner Abteilung sind nach dem Hallenplan nicht betroffen.'),
        ],
        'bloecke' => $bloecke,
        'button'  => ['Hallenplan öffnen', tsvp_page_url(['bereich' => 'hallen'])],
        'hinweis' => !$faellig ? 'Ab jetzt kommt die Erinnerung automatisch ' . TSVP_HALLEN_VORLAUF . ' Tage vor jeder Sperrung.' : ($test ? 'Dies ist eine Test-Mail aus dem Vereinsportal. Echte Erinnerungen kommen automatisch ' . TSVP_HALLEN_VORLAUF . ' Tage vor jeder Sperrung.' : 'Diese Erinnerung kommt automatisch ' . TSVP_HALLEN_VORLAUF . ' Tage vor jeder Hallensperrung.'),
        'ton'     => $faellig && $betrifft_mich ? 'warn' : 'info',
    ];
}

/** Sperrungen: fällig in genau N Tagen bzw. weitere im Ausblick. */
function tsvp_hallen_sperrungen($d, $ab, $bis)
{
    $out = array_filter($d['sperrungen'], function ($s) use ($ab, $bis) {
        return !empty($s['von']) && $s['von'] >= $ab && $s['von'] <= $bis && !empty($s['orte']);
    });
    usort($out, function ($a, $b) { return strcmp($a['von'] . ($a['zeitVon'] ?? ''), $b['von'] . ($b['zeitVon'] ?? '')); });
    return array_values($out);
}

function tsvp_hallen_empfaenger($abteilung_id = null)
{
    global $wpdb;
    $sql = 'SELECT * FROM ' . tsvp_t('benutzer') . " WHERE aktiv = 1 AND rolle IN ('abteilungsleiter','al_ul') AND email <> ''";
    if ($abteilung_id !== null) {
        $sql .= $wpdb->prepare(' AND abteilung_id = %d', $abteilung_id);
    }
    return (array) $wpdb->get_results($sql);
}

/** Täglicher Lauf: Sperrungen, die in genau 7 Tagen beginnen. */
function tsvp_hallen_erinnerung_senden()
{
    $d = tsvp_hallen_daten();
    if (!$d) {
        return;
    }
    $heute = current_time('Y-m-d');
    $ziel  = date('Y-m-d', strtotime($heute . ' +' . TSVP_HALLEN_VORLAUF . ' days'));
    $erinnert = (array) get_option('tsvp_hallen_erinnert', []);
    // Verpasste Tage (z. B. ohne Seitenaufrufe) nachholen: alles zwischen heute und Ziel, noch nicht erinnert
    $faellig = array_values(array_filter(tsvp_hallen_sperrungen($d, $heute, $ziel), function ($s) use ($erinnert) {
        return !isset($erinnert[($s['id'] ?? '') . '|' . $s['von']]);
    }));
    if (!$faellig) {
        return;
    }
    $ids     = array_map(function ($s) { return ($s['id'] ?? '') . '|' . $s['von']; }, $faellig);
    $weitere = array_values(array_filter(
        tsvp_hallen_sperrungen($d, $heute, date('Y-m-d', strtotime($heute . ' +' . TSVP_HALLEN_AUSBLICK . ' days'))),
        function ($s) use ($ids) { return !in_array(($s['id'] ?? '') . '|' . $s['von'], $ids, true); }
    ));
    foreach (tsvp_hallen_empfaenger() as $p) {
        $m = tsvp_hallen_mail($d, $p, $faellig, $weitere);
        tsvp_mail($p->email, $m['titel'], $m);
    }
    foreach ($ids as $k) {
        $erinnert[$k] = $heute;
    }
    // Alte Einträge aufräumen
    foreach ($erinnert as $k => $tag) {
        if ($tag < date('Y-m-d', strtotime($heute . ' -120 days'))) {
            unset($erinnert[$k]);
        }
    }
    update_option('tsvp_hallen_erinnert', $erinnert, false);
}

/** Test (Vorstand): Erinnerung sofort an die Abteilungsleitung einer Abteilung schicken. */
function tsvp_action_hallen_test($u)
{
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = ['bereich' => 'hallen'];
    $abt = absint(tsvp_post('abteilung_id'));
    $d   = tsvp_hallen_daten();
    if (!$d) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'hallen_keine_daten']);
    }
    $heute   = current_time('Y-m-d');
    $alle    = tsvp_hallen_sperrungen($d, $heute, date('Y-m-d', strtotime($heute . ' +' . TSVP_HALLEN_AUSBLICK . ' days')));
    if (!$alle) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'hallen_keine_sperrung']);
    }
    // Als „fällig“ die nächste anstehende Sperrung nehmen, der Rest kommt als Zusatzinfo
    $faellig = [$alle[0]];
    $weitere = array_slice($alle, 1);
    $leute   = tsvp_hallen_empfaenger($abt);
    if (!$leute) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'hallen_keine_al']);
    }
    $ok = 0;
    foreach ($leute as $p) {
        $m = tsvp_hallen_mail($d, $p, $faellig, $weitere, true);
        $ok += tsvp_mail($p->email, $m['titel'], $m) ? 1 : 0;
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => $ok ? 'hallen_test_ok' : 'mail_fehler']);
}

/** Vorstand: jetzt einmal an alle Abteilungsleitungen senden (Start/Übersicht). */
function tsvp_action_hallen_alle($u)
{
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $zurueck = ['bereich' => 'hallen'];
    $d = tsvp_hallen_daten();
    if (!$d) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'hallen_keine_daten']);
    }
    $heute = current_time('Y-m-d');
    $alle  = tsvp_hallen_sperrungen($d, $heute, date('Y-m-d', strtotime($heute . ' +' . TSVP_HALLEN_AUSBLICK . ' days')));
    if (!$alle) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'hallen_keine_sperrung']);
    }
    // Sperrungen der nächsten 7 Tage oben als „demnächst“, der Rest als Übersicht
    $grenze  = date('Y-m-d', strtotime($heute . ' +' . TSVP_HALLEN_VORLAUF . ' days'));
    $faellig = array_values(array_filter($alle, function ($s) use ($grenze) { return $s['von'] <= $grenze; }));
    $weitere = array_values(array_filter($alle, function ($s) use ($grenze) { return $s['von'] > $grenze; }));
    $n = 0;
    foreach (tsvp_hallen_empfaenger() as $p) {
        $m = tsvp_hallen_mail($d, $p, $faellig, $weitere);
        $n += tsvp_mail($p->email, $m['titel'], $m) ? 1 : 0;
    }
    // Die gerade gemeldeten Sperrungen nicht morgen noch einmal erinnern
    $erinnert = (array) get_option('tsvp_hallen_erinnert', []);
    foreach ($faellig as $s) {
        $erinnert[($s['id'] ?? '') . '|' . $s['von']] = $heute;
    }
    update_option('tsvp_hallen_erinnert', $erinnert, false);
    update_option('tsvp_hallen_rundmail', ['am' => tsvp_now(), 'von' => $u->name, 'an' => $n], false);
    tsvp_redirect($zurueck + ['tsvp_msg' => $n ? 'hallen_alle_ok' : 'hallen_keine_al', 'n' => $n]);
}

/** Kasten im Reiter „Hallen“ (Vorstand). */
function tsvp_view_hallen_erinnerung($u)
{
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        return;
    }
    ?>
    <details class="tsvp-card tsvp-hallen-erinnerung">
        <summary><strong>Erinnerungen an die Abteilungsleitungen</strong>
            <span class="tsvp-muted">– automatisch <?php echo (int) TSVP_HALLEN_VORLAUF; ?> Tage vor jeder Sperrung</span></summary>
        <p class="tsvp-muted">Alle Abteilungsleitungen bekommen <?php echo (int) TSVP_HALLEN_VORLAUF; ?> Tage vor einer Hallensperrung eine E-Mail mit den betroffenen TSV-Gruppen (die eigene Abteilung ist hervorgehoben) und als Zusatzinfo alle weiteren Sperrungen der nächsten <?php echo (int) TSVP_HALLEN_AUSBLICK; ?> Tage.</p>
        <form method="post" class="tsvp-form tsvp-form--row">
            <?php tsvp_form_fields('hallen_test'); ?>
            <label>Test-Mail an die Abteilungsleitung von
                <select name="abteilung_id"><?php foreach (tsvp_abteilungen() as $id => $name) : ?><option value="<?php echo (int) $id; ?>"<?php selected(mb_strtolower($name), 'badminton'); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?></select>
            </label>
            <button class="tsvp-btn">Test-Mail senden</button>
        </form>
        <p class="tsvp-muted tsvp-small">Die Test-Mail nimmt die nächste anstehende Sperrung als Beispiel.</p>
        <?php $r = get_option('tsvp_hallen_rundmail'); ?>
        <form method="post" class="tsvp-form tsvp-form--row" onsubmit="return confirm('Jetzt eine Übersicht der bevorstehenden Sperrungen an ALLE Abteilungsleitungen senden?');">
            <?php tsvp_form_fields('hallen_alle'); ?>
            <button class="tsvp-btn tsvp-btn--primary">Jetzt an alle Abteilungsleitungen senden</button>
            <span class="tsvp-muted tsvp-small"><?php echo is_array($r) ? 'Zuletzt am ' . esc_html(tsvp_datum_utc($r['am'], 'd.m.Y H:i')) . ' von ' . esc_html($r['von']) . ' an ' . (int) $r['an'] . ' Personen.' : 'Schickt einmalig eine Übersicht aller Sperrungen der nächsten ' . (int) TSVP_HALLEN_AUSBLICK . ' Tage.'; ?></span>
        </form>
    </details>
    <?php
}
