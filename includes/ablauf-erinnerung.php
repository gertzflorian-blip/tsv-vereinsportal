<?php
/**
 * Erinnerung an ablaufende Lizenzen und erweiterte Führungszeugnisse.
 *
 * Täglich per WP-Cron: Für jede aktive Person wird geprüft, ob eine Lizenz (Haupt- und weitere Lizenzen)
 * oder das erweiterte Führungszeugnis bald abläuft. Stufen: 3 Monate vorher, 1 Monat vorher, am Ablauftag.
 * Jede Stufe je Nachweis wird nur einmal gemeldet. Die Person bekommt eine E-Mail, ihre Abteilungsleitung
 * (ohne Leitung: der Vorstand) eine Sammel-Mail zur Info.
 */
if (!defined('ABSPATH')) {
    exit;
}

const TSVP_ABLAUF_STUFEN = [90 => '3 Monate', 30 => '1 Monat', 0 => 'abgelaufen'];

add_action('init', function () {
    if (!wp_next_scheduled('tsvp_ablauf_erinnerung')) {
        $start = new DateTime('tomorrow 07:30', wp_timezone());
        wp_schedule_event($start->getTimestamp(), 'daily', 'tsvp_ablauf_erinnerung');
    }
});
add_action('tsvp_ablauf_erinnerung', 'tsvp_ablauf_erinnerung_senden');

/** Stufe für ein Ablaufdatum: 90, 30, 0 – oder null, wenn (noch) nichts fällig ist. */
function tsvp_ablauf_stufe($bis, $heute)
{
    if (!tsvp_ist_datum($bis)) {
        return null;
    }
    $tage = (int) floor((strtotime($bis) - strtotime($heute)) / DAY_IN_SECONDS);
    if ($tage <= 0) {
        return 0;
    }
    if ($tage <= 30) {
        return 30;
    }
    if ($tage <= 90) {
        return 90;
    }
    return null;
}

/** Alle Nachweise einer Person mit Ablaufdatum: [schluessel, art, bezeichnung, bis]. */
function tsvp_ablauf_nachweise($p)
{
    $out = [];
    foreach (tsvp_person_lizenzen($p) as $l) {
        if ($l[3] !== '' && !tsvp_lizenz_ohne_nachweis($l[0])) {
            $out[] = ['lizenz:' . ($l[0] ?: 'satz'), 'lizenz', stripos($l[1], 'lizenz') === 0 ? $l[1] : 'Lizenz: ' . $l[1], $l[3]];
        }
    }
    if ((int) ($p->fz_gesehen ?? 0) && !empty($p->fz_bis)) {
        $out[] = ['fz', 'fz', 'Erweitertes Führungszeugnis', (string) $p->fz_bis];
    }
    return $out;
}

/** Fällige Erinnerungen ermitteln (ohne zu senden). $nur_neu = bereits gemeldete Stufen weglassen. */
function tsvp_ablauf_faellig($nur_neu = true)
{
    global $wpdb;
    $heute = current_time('Y-m-d');
    $log   = (array) get_option('tsvp_ablauf_erinnert', []);
    $leute = $wpdb->get_results('SELECT * FROM ' . tsvp_t('benutzer') . ' WHERE aktiv = 1');
    $faellig = [];
    foreach ($leute as $p) {
        foreach (tsvp_ablauf_nachweise($p) as $n) {
            $stufe = tsvp_ablauf_stufe($n[3], $heute);
            if ($stufe === null) {
                continue;
            }
            $key = $p->id . '|' . $n[0] . '|' . $n[3] . '|' . $stufe;
            if ($nur_neu && isset($log[$key])) {
                continue;
            }
            $faellig[$p->id]['p'] = $p;
            $faellig[$p->id]['n'][] = ['key' => $key, 'art' => $n[1], 'text' => $n[2], 'bis' => $n[3], 'stufe' => $stufe,
                'tage' => (int) floor((strtotime($n[3]) - strtotime($heute)) / DAY_IN_SECONDS)];
        }
    }
    return $faellig;
}

function tsvp_ablauf_zeile($n)
{
    $wann = $n['tage'] <= 0
        ? 'abgelaufen am ' . tsvp_datum($n['bis'])
        : 'gültig bis ' . tsvp_datum($n['bis']) . ' (noch ' . $n['tage'] . ' Tage)';
    return ['kopf' => $n['text'], 'zeilen' => [$wann], 'hervor' => $n['tage'] <= 30];
}

function tsvp_ablauf_erinnerung_senden()
{
    $faellig = tsvp_ablauf_faellig(true);
    if (!$faellig) {
        return 0;
    }
    $log = (array) get_option('tsvp_ablauf_erinnert', []);
    $je_abteilung = [];
    $n_mails = 0;

    foreach ($faellig as $f) {
        $p = $f['p'];
        $hat_fz  = (bool) array_filter($f['n'], function ($n) { return $n['art'] === 'fz'; });
        $hat_liz = (bool) array_filter($f['n'], function ($n) { return $n['art'] === 'lizenz'; });
        $abgelaufen = (bool) array_filter($f['n'], function ($n) { return $n['tage'] <= 0; });

        $tipps = [];
        $knopf = null;
        if ($hat_fz) {
            // Bestätigung über die ehrenamtliche Tätigkeit automatisch beim Vorstand anfordern (falls Angaben vollständig)
            $fz_n = array_values(array_filter($f['n'], function ($n) { return $n['art'] === 'fz'; }))[0];
            $auto = function_exists('tsvp_fz_todo_anlegen')
                ? tsvp_fz_todo_anlegen(null, $p, 'Das erweiterte Führungszeugnis von ' . $p->name . ($fz_n['tage'] <= 0 ? ' ist am ' . tsvp_datum($fz_n['bis']) . ' abgelaufen.' : ' läuft am ' . tsvp_datum($fz_n['bis']) . ' ab.'))
                : 'daten';
            if ($auto === 'daten') {
                $tipps[] = 'Führungszeugnis: Das erweiterte Führungszeugnis beantragst du beim Bürgeramt (oder online). Für die kostenlose Ausstellung brauchst du eine Bestätigung über die ehrenamtliche Tätigkeit: Trag dazu im Portal unter „Mein Konto“ Geburtsdatum und Anschrift ein und tippe auf „Bestätigung über ehrenamtliche Tätigkeit anfordern“ – der Vorstand schickt sie dir dann per E-Mail.';
                $knopf = ['Zu „Mein Konto“', tsvp_page_url(['bereich' => 'konto'])];
            } elseif ($auto === 'gesendet') {
                $tipps[] = 'Führungszeugnis: Das erweiterte Führungszeugnis beantragst du beim Bürgeramt (oder online). Die Bestätigung über die ehrenamtliche Tätigkeit, mit der es für dich kostenlos ist, hast du bereits vom Verein bekommen.';
            } else {
                $tipps[] = 'Führungszeugnis: Das erweiterte Führungszeugnis beantragst du beim Bürgeramt (oder online). Die Bestätigung über die ehrenamtliche Tätigkeit, mit der es für dich kostenlos ist, haben wir bereits beim Vorstand angefordert – du bekommst sie in den nächsten Tagen per E-Mail.';
            }
        }
        if ($hat_liz) {
            $tipps[] = 'Lizenz: Für die Verlängerung buchst du rechtzeitig eine Fortbildung beim Fachverband bzw. Landessportbund.';
        }
        $tipps[] = $hat_liz
            ? 'Sobald du die neue Lizenz hast, lade bitte eine Kopie im Portal unter „Mein Konto“ hoch – deine Abteilungsleitung trägt dann das neue Datum ein. Das neue Führungszeugnis zeigst du deiner Abteilungsleitung.'
            : 'Sobald du den neuen Nachweis hast, zeig ihn bitte deiner Abteilungsleitung – sie trägt das neue Datum im Portal ein.';

        if (!empty($p->email)) {
            $ok = tsvp_mail($p->email, $abgelaufen ? 'Dein Nachweis ist abgelaufen – bitte erneuern' : 'Bitte rechtzeitig erneuern: Lizenz / Führungszeugnis', [
                'titel'   => $abgelaufen ? 'Nachweis abgelaufen' : 'Bitte rechtzeitig erneuern',
                'name'    => strtok($p->name, ' '),
                'text'    => [$abgelaufen
                    ? 'bei dir ist ein Nachweis abgelaufen, der für deine Tätigkeit als Übungsleitung im TSV Much nötig ist. Bitte kümmere dich so schnell wie möglich um die Erneuerung.'
                    : 'bei dir läuft bald ein Nachweis ab, der für deine Tätigkeit als Übungsleitung im TSV Much nötig ist. Bitte kümmere dich rechtzeitig um die Erneuerung.'],
                'bloecke' => array_merge(
                    [['eintraege' => array_map('tsvp_ablauf_zeile', $f['n'])]],
                    array_map(function ($t, $i) { return ($i === 0 ? ['titel' => 'So geht’s'] : []) + ['text' => $t]; }, $tipps, array_keys($tipps))
                ),
                'ton'     => $abgelaufen ? 'warn' : 'info',
            ] + ($knopf ? ['button' => $knopf] : []));
            $n_mails += $ok ? 1 : 0;
        }
        foreach ($f['n'] as $n) {
            $log[$n['key']] = current_time('Y-m-d H:i:s');
        }
        $je_abteilung[(int) $p->abteilung_id][] = $f;
    }

    // Sammel-Mail an die Abteilungsleitung (ohne Leitung bzw. Gesamtverein: Vorstand)
    foreach ($je_abteilung as $abt => $liste) {
        $eintraege = [];
        foreach ($liste as $f) {
            foreach ($f['n'] as $n) {
                $z = tsvp_ablauf_zeile($n);
                $z['kopf'] = $f['p']->name . ' – ' . $n['text'];
                $eintraege[] = $z;
            }
        }
        tsvp_mail_pruefer($abt ?: null, 0, 'Zur Info: ablaufende Lizenzen / Führungszeugnisse', [
            'titel'   => 'Ablaufende Nachweise' . ($abt ? ' – ' . tsvp_abteilung_name($abt) : ''),
            'text'    => ['zur Info: Bei folgenden Personen läuft ein Nachweis bald ab oder ist abgelaufen. Die Personen wurden selbst per E-Mail erinnert. Sobald ein neuer Nachweis vorliegt, trag bitte das neue Datum im Portal ein.'],
            'bloecke' => [['eintraege' => $eintraege]],
            'button'  => ['Im Portal öffnen', tsvp_page_url(['bereich' => 'verwaltung'])],
        ]);
    }

    // Alte Einträge (über 2 Jahre) aufräumen
    $grenze = date('Y-m-d', strtotime('-2 years'));
    foreach ($log as $k => $am) {
        if (substr((string) $am, 0, 10) < $grenze) {
            unset($log[$k]);
        }
    }
    update_option('tsvp_ablauf_erinnert', $log, false);
    return $n_mails;
}
