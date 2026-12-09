<?php
/**
 * Hallenplan (Hallenbelegung) – vom Schatzmeister gebaut, hier ins Portal eingebunden.
 *
 * Die Oberfläche (assets/hallenplan/) bleibt fast unverändert und läuft in einem iframe,
 * damit sich ihre Styles und Skripte nicht mit dem Portal überschneiden.
 *  - Ansehen: alle angemeldeten Personen
 *  - Bearbeiten und Auswertung: nur Vorstand (bearbeiten.js/auswertung.js werden nur dann ausgeliefert)
 * Gespeichert wird immer die komplette Datei, mit Sicherung der letzten 30 Stände und
 * Schutz vor gleichzeitigem Überschreiben (Versionskennung).
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('template_redirect', 'tsvp_hallenplan_requests', 5);

function tsvp_hallenplan_dir()
{
    $dir = tsvp_private_dir() . '/hallenplan';
    if (!is_dir($dir . '/sicherung')) {
        wp_mkdir_p($dir . '/sicherung');
    }
    return $dir;
}

function tsvp_hallenplan_datei()
{
    return tsvp_hallenplan_dir() . '/daten.json';
}

/** Gespeicherte Daten als JSON-Text, oder '' wenn noch nie im Portal gespeichert wurde. */
function tsvp_hallenplan_lesen()
{
    $f = tsvp_hallenplan_datei();
    return is_readable($f) ? (string) file_get_contents($f) : '';
}

function tsvp_hallenplan_version($json)
{
    return $json === '' ? 'start' : substr(hash('sha256', $json), 0, 16);
}

function tsvp_hallenplan_requests()
{
    if (!isset($_GET['tsvp_hallenplan'])) {
        return;
    }
    $was = sanitize_key($_GET['tsvp_hallenplan']);
    $u   = tsvp_current_user();
    nocache_headers();
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    if (!$u || tsvp_braucht_zustimmung($u)) {
        status_header(403);
        echo 'Bitte im Vereinsportal anmelden.';
        exit;
    }
    if ($was === 'seite') {
        tsvp_hallenplan_seite($u);
    } elseif ($was === 'daten') {
        $json = tsvp_hallenplan_lesen();
        wp_send_json(['version' => tsvp_hallenplan_version($json), 'daten' => $json === '' ? null : json_decode($json, true)]);
    } elseif ($was === 'speichern') {
        tsvp_hallenplan_speichern($u);
    }
    status_header(404);
    exit;
}

/** Die Hallenplan-Seite (läuft im iframe). */
function tsvp_hallenplan_seite($u)
{
    $vorstand = tsvp_is_vorstand($u) && !tsvp_in_ansicht($u);
    $basis    = TSVP_URL . 'assets/hallenplan/';
    $html     = (string) file_get_contents(TSVP_DIR . 'assets/hallenplan/index.html');
    $v        = '?v=' . rawurlencode(TSVP_VERSION);

    // Pfade auf die Plugin-Dateien zeigen lassen (mit Version gegen alte Zwischenspeicher)
    $html = str_replace('<head>', '<head><base href="' . esc_url($basis) . '">', $html);
    // Im Portal: Plan über die volle Breite, Sperrungen darunter (eigene Regeln in app.css)
    $html = str_replace('<body>', '<body class="im-portal">', $html);
    foreach (['theme.css', 'app.css', 'js/plan.js', 'js/bearbeiten.js', 'js/auswertung.js'] as $f) {
        $html = str_replace('"' . $f . '"', '"' . $f . $v . '"', $html);
    }

    // Daten: im Portal gespeicherter Stand, sonst die mitgelieferte daten.js (Stand der Gemeinde-Pläne)
    $json  = tsvp_hallenplan_lesen();
    $daten = $json !== ''
        ? '<script>window.HALLENDATEN = ' . wp_json_encode(json_decode($json, true), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';</script>'
        : '<script src="daten.js' . $v . '"></script>';
    $html = str_replace('<script src="daten.js"></script>', $daten, $html);

    if ($vorstand) {
        $cfg = [
            'url'     => add_query_arg('tsvp_hallenplan', 'speichern', tsvp_page_url()),
            'lesen'   => add_query_arg('tsvp_hallenplan', 'daten', tsvp_page_url()),
            'nonce'   => tsvp_nonce('hallenplan'),
            'version' => tsvp_hallenplan_version($json),
        ];
        $speicher = '<script>window.HALLENPLAN_CFG = ' . wp_json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>'
            . '<script src="' . esc_url(TSVP_URL . 'assets/hallenplan-speicher.js' . $v) . '"></script>';
        $html = str_replace('<script src="js/bearbeiten.js' . $v . '"></script>', $speicher . '<script src="js/bearbeiten.js' . $v . '"></script><script src="js/import.js' . $v . '"></script>', $html);
    } else {
        // Nicht nur ausblenden: Bearbeiten und Auswertung werden gar nicht erst ausgeliefert.
        $html = str_replace(['<script src="js/bearbeiten.js' . $v . '"></script>', '<script src="js/auswertung.js' . $v . '"></script>'], '', $html);
    }

    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}

/** Speichern (nur Vorstand): komplette Datei, geprüft, atomar, mit Sicherung. */
function tsvp_hallenplan_speichern($u)
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_send_json(['fehler' => 'Ungültige Anfrage.'], 405);
    }
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        wp_send_json(['fehler' => 'Nur der Vorstand darf den Hallenplan ändern.'], 403);
    }
    $nonce = isset($_SERVER['HTTP_X_TSVP_NONCE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_TSVP_NONCE'])) : '';
    if (!tsvp_verify_nonce('hallenplan', $nonce)) {
        wp_send_json(['fehler' => 'Deine Sitzung ist abgelaufen. Bitte die Seite neu laden.'], 403);
    }
    $roh = (string) file_get_contents('php://input', false, null, 0, 2 * MB_IN_BYTES + 1);
    if (strlen($roh) > 2 * MB_IN_BYTES) {
        wp_send_json(['fehler' => 'Die Daten sind zu groß.'], 413);
    }
    $req = json_decode($roh, true);
    if (!is_array($req) || !isset($req['daten'], $req['version'])) {
        wp_send_json(['fehler' => 'Ungültige Daten.'], 400);
    }
    $fehler = tsvp_hallenplan_pruefen($req['daten']);
    if ($fehler) {
        wp_send_json(['fehler' => 'Ungültige Daten: ' . $fehler], 400);
    }

    $datei = tsvp_hallenplan_datei();
    $lock  = fopen(tsvp_hallenplan_dir() . '/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        wp_send_json(['fehler' => 'Speichern gerade nicht möglich. Bitte gleich noch einmal versuchen.'], 503);
    }
    $alt = tsvp_hallenplan_lesen();
    if ((string) $req['version'] !== tsvp_hallenplan_version($alt)) {
        flock($lock, LOCK_UN);
        wp_send_json(['fehler' => 'Inzwischen hat jemand anderes den Hallenplan gespeichert. Bitte die Seite neu laden – deine letzte Änderung wurde nicht gespeichert.', 'konflikt' => true], 409);
    }

    // Sicherung des bisherigen Stands, die letzten 30 behalten
    if ($alt !== '') {
        $sich = tsvp_hallenplan_dir() . '/sicherung/';
        @file_put_contents($sich . gmdate('Ymd-His') . '-' . substr(tsvp_hallenplan_version($alt), 0, 6) . '.json', $alt);
        $alle = glob($sich . '*.json') ?: [];
        sort($alle);
        foreach (array_slice($alle, 0, max(0, count($alle) - 30)) as $f) {
            @unlink($f);
        }
    }

    $neu = wp_json_encode($req['daten'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $tmp = $datei . '.tmp';
    $ok  = $neu !== false && file_put_contents($tmp, $neu) !== false && rename($tmp, $datei);
    flock($lock, LOCK_UN);
    fclose($lock);
    if (!$ok) {
        @unlink($tmp);
        wp_send_json(['fehler' => 'Die Datei konnte nicht geschrieben werden.'], 500);
    }
    update_option('tsvp_hallenplan_geaendert', ['von' => $u->name, 'am' => tsvp_now()], false);
    wp_send_json(['ok' => true, 'version' => tsvp_hallenplan_version($neu)]);
}

/** Aufbau, Typen und Größen prüfen. Liefert '' oder eine Fehlerbeschreibung. */
function tsvp_hallenplan_pruefen($d)
{
    if (!is_array($d)) {
        return 'kein Objekt';
    }
    foreach (['orte', 'belegungen', 'sperrungen'] as $k) {
        if (!isset($d[$k]) || !is_array($d[$k])) {
            return $k . ' fehlt';
        }
    }
    foreach (['einzeltermine', 'absagen', 'abteilungen'] as $k) {
        if (isset($d[$k]) && !is_array($d[$k])) {
            return $k . ' hat das falsche Format';
        }
    }
    if (!$d['orte']) {
        return 'keine Orte';
    }
    $anzahl = 0;
    $tief   = function ($x, $ebene) use (&$tief, &$anzahl) {
        if (++$anzahl > 50000) {
            return 'zu viele Einträge';
        }
        if ($ebene > 6) {
            return 'zu tief verschachtelt';
        }
        if (is_array($x)) {
            foreach ($x as $k => $w) {
                if (is_string($k) && strlen($k) > 40) {
                    return 'ungültiger Feldname';
                }
                $f = $tief($w, $ebene + 1);
                if ($f) {
                    return $f;
                }
            }
            return '';
        }
        if (is_string($x) && mb_strlen($x) > 500) {
            return 'Text zu lang';
        }
        if (!is_string($x) && !is_int($x) && !is_float($x) && !is_bool($x) && $x !== null) {
            return 'ungültiger Wert';
        }
        return '';
    };
    return $tief($d, 0);
}

/** Reiter „Hallen“ im Portal. */
function tsvp_view_hallen($u)
{
    $g = get_option('tsvp_hallenplan_geaendert');
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Hallenbelegung</h2>
            <p class="tsvp-muted"><?php echo tsvp_is_vorstand($u) && !tsvp_in_ansicht($u)
                ? 'Belegungen, Sperrungen und Auswertung – zum Ändern oben rechts im Plan auf „Bearbeiten“.'
                : 'Wer trainiert wann in welcher Halle – inklusive Sperrungen und Absagen.'; ?>
                <?php if (is_array($g) && !empty($g['am'])) : ?> Zuletzt geändert am <?php echo esc_html(tsvp_datum_utc($g['am'], 'd.m.Y H:i')); ?> von <?php echo esc_html($g['von']); ?>.<?php endif; ?></p></div>
        <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" href="<?php echo esc_url(add_query_arg('tsvp_hallenplan', 'seite', tsvp_page_url())); ?>" target="_blank" rel="noopener">Im eigenen Fenster öffnen</a></div>
    </div>
    <?php tsvp_view_hallen_erinnerung($u); ?>
    <iframe class="tsvp-hallenplan" src="<?php echo esc_url(add_query_arg('tsvp_hallenplan', 'seite', tsvp_page_url())); ?>" title="Hallenbelegung"></iframe>
    <?php
}
