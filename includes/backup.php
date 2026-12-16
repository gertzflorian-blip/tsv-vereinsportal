<?php
/**
 * Backup: alle Daten des Vereinsportals als passwortgeschützte ZIP-Datei (AES-256) zum Herunterladen.
 * Enthält alle Tabellen (JSON), Einstellungen, die privaten Dateien (Verträge, Hallenplan, Uploads …)
 * und die Daten des alten Online-Formulars. Ohne Passwörter, Anmelde-Tokens und GitHub-Zugang.
 * Nur für den Vorstand. Der Code selbst liegt bei GitHub – dort sind KEINE Daten.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Spalten, die nicht ins Backup gehören (Geheimnisse). */
function tsvp_backup_geheim()
{
    return ['pass_hash', 'token_hash', 'token_expires', 'token_bis'];
}

function tsvp_backup_tabellen()
{
    return ['abteilungen', 'benutzer', 'abrechnungen', 'antraege', 'kurse', 'vertraege', 'mail_log', 'sitzungen', 'dokumente',
        'anliegen', 'anliegen_beitraege', 'anliegen_gelesen', 'todos', 'todo_beitraege', 'mitglieder', 'bescheinigungen'];
}

/** Ordner rekursiv in die ZIP legen (verschlüsselt). */
function tsvp_backup_ordner(ZipArchive $zip, $quelle, $ziel, $pw, &$anzahl)
{
    if (!is_dir($quelle)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($quelle, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || !$f->isReadable()) {
            continue;
        }
        $rel = $ziel . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen(rtrim($quelle, '/')) + 1));
        if ($zip->addFile($f->getPathname(), $rel)) {
            $zip->setEncryptionName($rel, ZipArchive::EM_AES_256, $pw);
            $anzahl++;
        }
    }
}

function tsvp_action_backup_herunterladen($u)
{
    global $wpdb;
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u) || !class_exists('ZipArchive')) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'keine_rechte']);
    }
    $pw = (string) tsvp_post('backup_passwort');
    if (mb_strlen($pw) < 8 || $pw !== (string) tsvp_post('backup_passwort2')) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'backup_pw']);
    }
    @set_time_limit(300);
    $tmp = wp_tempnam('tsvp-backup');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'backup_fehler']);
    }
    $add = function ($name, $inhalt) use ($zip, $pw) {
        $zip->addFromString($name, $inhalt);
        $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $pw);
    };
    $info = ['erstellt' => current_time('c'), 'von' => $u->name, 'plugin_version' => defined('TSVP_VERSION') ? TSVP_VERSION : '', 'tabellen' => []];

    // 1) Tabellen
    $geheim = array_flip(tsvp_backup_geheim());
    foreach (tsvp_backup_tabellen() as $t) {
        $rows = (array) $wpdb->get_results('SELECT * FROM ' . tsvp_t($t), ARRAY_A);
        foreach ($rows as &$r) {
            $r = array_diff_key($r, $geheim);
        }
        unset($r);
        $info['tabellen'][$t] = count($rows);
        $add('tabellen/' . $t . '.json', wp_json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    // Personen zusätzlich als CSV (für Excel)
    $p = (array) $wpdb->get_results('SELECT id, name, email, telefon, rolle, funktion, abteilung_id, lizenz, stundensatz, lizenz_bis, aktiv, geloescht FROM ' . tsvp_t('benutzer') . ' ORDER BY name', ARRAY_A);
    $csv = fopen('php://temp', 'w+');
    fwrite($csv, "\xEF\xBB\xBF");
    if ($p) {
        fputcsv($csv, array_keys($p[0]), ';');
        foreach ($p as $r) {
            fputcsv($csv, $r, ';');
        }
    }
    rewind($csv);
    $add('personen.csv', stream_get_contents($csv));
    fclose($csv);

    // 2) Einstellungen (ohne Zugangsdaten)
    $opts = [];
    foreach ((array) $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'tsvp\\_%'", ARRAY_A) as $o) {
        if (preg_match('/token|passwort|password|secret/i', $o['option_name'])) {
            continue;
        }
        $opts[$o['option_name']] = maybe_unserialize($o['option_value']);
    }
    $add('einstellungen.json', wp_json_encode($opts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    // 3) Private Dateien (Verträge, Hallenplan, Uploads, Protokolle …)
    $n = 0;
    tsvp_backup_ordner($zip, tsvp_private_dir(), 'dateien', $pw, $n);
    $info['dateien'] = $n;

    // 4) Altes Online-Formular
    $n = 0;
    if (function_exists('tsvp_alt_basis') && function_exists('tsvp_alt_ordner')) {
        foreach (['abrechnung', 'auszahlung', 'kurs'] as $art) {
            foreach ((array) tsvp_alt_ordner($art) as $o) {
                tsvp_backup_ordner($zip, tsvp_alt_basis() . $o, 'altes-system/' . rtrim($o, '/'), $pw, $n);
            }
        }
    }
    $info['altes_system_dateien'] = $n;
    $add('LIESMICH.txt', "Backup Vereinsportal TSV Much 1913 e.V.\nErstellt: " . wp_date('d.m.Y, H:i', time()) . " Uhr von " . $u->name . "\n\n"
        . "tabellen/       alle Daten als JSON (eine Datei je Tabelle)\npersonen.csv    Personenliste für Excel\neinstellungen.json  Einstellungen des Portals\n"
        . "dateien/        Verträge, Hallenplan, Uploads, Protokolle …\naltes-system/   Daten des alten Online-Formulars\n\n"
        . "Nicht enthalten: Passwörter, Anmelde-Links und der GitHub-Zugang.\nNach einer Wiederherstellung bekommen alle Personen eine neue Einladung.\n"
        . "Bitte sicher aufbewahren – die Datei enthält personenbezogene Daten und Bankverbindungen.\n");
    $add('backup-info.json', wp_json_encode($info, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    $zip->close();

    update_option('tsvp_backup_letztes', ['am' => current_time('mysql'), 'von' => $u->name, 'groesse' => filesize($tmp)], false);
    nocache_headers();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="Vereinsportal-Backup-' . wp_date('Y-m-d', time()) . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

function tsvp_view_backup($u)
{
    $l = get_option('tsvp_backup_letztes');
    ?>
    <section class="tsvp-section">
        <h3>Backup herunterladen</h3>
        <p class="tsvp-muted">Bei GitHub liegt nur der <strong>Programmcode</strong> des Portals, <strong>keine Daten</strong>. Personen, Abrechnungen, Verträge usw. stehen in der Datenbank der Website. Hier lädst du alles als eine ZIP-Datei herunter.</p>
        <?php if ($l) : ?><div class="tsvp-notice">Letztes Backup: <strong><?php echo esc_html(mysql2date('d.m.Y, H:i', $l['am'])); ?> Uhr</strong> von <?php echo esc_html($l['von']); ?> (<?php echo esc_html(size_format((int) $l['groesse'])); ?>)</div><?php endif; ?>
        <ul class="tsvp-backup__liste">
            <li>Alle Personen, Abrechnungen, Anträge, Kurse, Verträge, Protokolle, Anliegen, ToDos, Mitglieder und Bescheinigungen</li>
            <li>Einstellungen, Hallenplan und alle hochgeladenen Dateien</li>
            <li>Die Daten des alten Online-Formulars</li>
            <li>Zusätzlich eine Personenliste als CSV für Excel</li>
        </ul>
        <p class="tsvp-small tsvp-muted">Nicht enthalten: Passwörter und Anmelde-Links. Die ZIP-Datei wird mit deinem Passwort verschlüsselt (AES-256). Öffnen lässt sie sich z. B. mit 7-Zip oder dem Mac-Programm „Keka“. Ohne Passwort kommt niemand an die Daten – also gut merken.</p>
        <form method="post" class="tsvp-form tsvp-backup__form">
            <?php tsvp_form_fields('backup_herunterladen'); ?>
            <div class="tsvp-grid">
                <label>Passwort für die ZIP-Datei <small>mind. 8 Zeichen</small><input type="password" name="backup_passwort" minlength="8" required autocomplete="new-password"></label>
                <label>Passwort wiederholen<input type="password" name="backup_passwort2" minlength="8" required autocomplete="new-password"></label>
            </div>
            <button type="submit" class="tsvp-btn tsvp-btn--primary">Backup herunterladen</button>
        </form>
        <p class="tsvp-small tsvp-muted">Tipp: etwa einmal im Monat ein Backup ziehen und an einem sicheren Ort ablegen, z. B. auf einem USB-Stick oder im Vereins-Cloudspeicher. Zusätzlich sichert meist auch euer Webhoster die ganze Website.</p>
    </section>
    <?php
}
