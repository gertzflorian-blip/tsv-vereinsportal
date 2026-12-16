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
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u) || !class_exists('ZipArchive')) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'keine_rechte']);
    }
    $pw = (string) tsvp_post('backup_passwort');
    if (mb_strlen($pw) < 8 || $pw !== (string) tsvp_post('backup_passwort2')) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'backup_pw']);
    }
    $tmp = tsvp_backup_erstellen($pw, $u->name);
    if (!$tmp) {
        tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'backup_fehler']);
    }
    nocache_headers();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="Vereinsportal-Backup-' . wp_date('Y-m-d', time()) . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

/** Baut die verschlüsselte Backup-ZIP und gibt den Pfad der temporären Datei zurück (oder ''). */
function tsvp_backup_erstellen($pw, $von)
{
    global $wpdb;
    if (!class_exists('ZipArchive') || mb_strlen((string) $pw) < 8) {
        return '';
    }
    @set_time_limit(300);
    $u = (object) ['name' => $von];
    $tmp = wp_tempnam('tsvp-backup');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        return '';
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
    return $tmp;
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
        <p class="tsvp-small tsvp-muted">Tipp: regelmäßig ein Backup ziehen und an einem sicheren Ort ablegen, z. B. auf einem USB-Stick oder im Vereins-Cloudspeicher. Zusätzlich sichert meist auch euer Webhoster die ganze Website.</p>
    </section>
    <?php
    tsvp_view_backup_auto($u);
}

/* ------------------------------------------------------------------
 * Automatisch: jeden Samstag ab 20 Uhr – Erinnerung per Mail oder das Backup selbst als Anhang
 * ------------------------------------------------------------------ */

const TSVP_BACKUP_MAX_MAIL = 15 * 1024 * 1024;   // größere Backups gehen nicht per Mail, dann nur Erinnerung

function tsvp_backup_auto()
{
    return wp_parse_args((array) get_option('tsvp_backup_auto', []), ['art' => 'aus', 'an' => '', 'pw' => '', 'zuletzt' => '']);
}

/** Passwort für das automatische Backup verschlüsselt ablegen (Schlüssel aus wp-config). */
function tsvp_backup_pw_sperren($pw)
{
    if ($pw === '' || !function_exists('openssl_encrypt')) {
        return '';
    }
    $iv = random_bytes(16);
    return base64_encode($iv . openssl_encrypt($pw, 'aes-256-cbc', hash('sha256', wp_salt('auth'), true), OPENSSL_RAW_DATA, $iv));
}

function tsvp_backup_pw_lesen($s)
{
    $r = base64_decode((string) $s, true);
    if (!$r || strlen($r) < 17 || !function_exists('openssl_decrypt')) {
        return '';
    }
    return (string) openssl_decrypt(substr($r, 16), 'aes-256-cbc', hash('sha256', wp_salt('auth'), true), OPENSSL_RAW_DATA, substr($r, 0, 16));
}

add_action('init', function () {
    if (!wp_next_scheduled('tsvp_backup_cron')) {
        wp_schedule_event(time() + 300, 'hourly', 'tsvp_backup_cron');
    }
});
add_action('tsvp_backup_cron', 'tsvp_backup_cron_laufen');

function tsvp_backup_cron_laufen()
{
    $a = tsvp_backup_auto();
    if ($a['art'] === 'aus' || !is_email($a['an'])) {
        return;
    }
    $jetzt = new DateTime('now', wp_timezone());
    if ((int) $jetzt->format('N') !== 6 || (int) $jetzt->format('G') < 20) {
        return;   // nur samstags ab 20 Uhr
    }
    $woche = $jetzt->format('o-W');
    if ($a['zuletzt'] === $woche) {
        return;   // diese Woche schon erledigt
    }
    $a['zuletzt'] = $woche;
    update_option('tsvp_backup_auto', $a, false);

    $l = get_option('tsvp_backup_letztes');
    $seit = $l ? ' Das letzte Backup ist vom ' . mysql2date('d.m.Y', $l['am']) . '.' : ' Es wurde noch kein Backup gemacht.';
    if ($a['art'] === 'mail') {
        $pw  = tsvp_backup_pw_lesen($a['pw']);
        $tmp = $pw !== '' ? tsvp_backup_erstellen($pw, 'automatisch') : '';
        if ($tmp && filesize($tmp) <= TSVP_BACKUP_MAX_MAIL) {
            $datei = trailingslashit(dirname($tmp)) . 'Vereinsportal-Backup-' . $jetzt->format('Y-m-d') . '.zip';
            @rename($tmp, $datei);
            tsvp_mail($a['an'], 'Wöchentliches Backup', [
                'titel'     => 'Wöchentliches Backup',
                'text'      => ['im Anhang ist das automatische Backup des Vereinsportals. Es ist mit dem hinterlegten Backup-Passwort verschlüsselt.', 'Bitte die Datei an einem sicheren Ort ablegen und die Mail danach löschen.'],
                'ton'       => 'ok',
                'ohne_link' => true,
                'anhaenge'  => [$datei],
            ]);
            @unlink($datei);
            return;
        }
        if ($tmp) {
            @unlink($tmp);
            $seit .= ' Das Backup war zu groß für eine E-Mail – bitte im Portal herunterladen.';
        }
    }
    tsvp_mail($a['an'], 'Erinnerung: Backup', [
        'titel' => 'Zeit für ein Backup',
        'text'  => ['bitte lade im Vereinsportal unter „Verwaltung → Backup“ ein aktuelles Backup herunter.' . $seit],
        'ton'   => 'info',
    ]);
}

function tsvp_action_backup_auto_speichern($u)
{
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $a = tsvp_backup_auto();
    $art = sanitize_key(tsvp_post('art'));
    $a['art'] = in_array($art, ['aus', 'erinnerung', 'mail'], true) ? $art : 'aus';
    $an = sanitize_email(tsvp_post('an'));
    $a['an'] = is_email($an) ? $an : $u->email;
    $pw = (string) tsvp_post('auto_passwort');
    if ($pw !== '') {
        if (mb_strlen($pw) < 8 || $pw !== (string) tsvp_post('auto_passwort2')) {
            tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'backup_pw']);
        }
        $a['pw'] = tsvp_backup_pw_sperren($pw);
    }
    if ($a['art'] === 'mail' && $a['pw'] === '') {
        tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'backup_pw']);
    }
    update_option('tsvp_backup_auto', $a, false);
    tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'backup', 'tsvp_msg' => 'gespeichert']);
}

function tsvp_view_backup_auto($u)
{
    $a = tsvp_backup_auto();
    ?>
    <section class="tsvp-section">
        <h3>Automatisch jeden Samstag</h3>
        <p class="tsvp-muted">Jeden <strong>Samstag ab 20 Uhr</strong> schickt das Portal eine Mail – entweder nur als Erinnerung oder gleich mit dem verschlüsselten Backup im Anhang.</p>
        <form method="post" class="tsvp-form tsvp-backup__form" data-backup-auto>
            <?php tsvp_form_fields('backup_auto_speichern'); ?>
            <label>Was soll passieren?<select name="art" data-backup-art>
                <option value="aus"<?php selected($a['art'], 'aus'); ?>>Nichts (aus)</option>
                <option value="erinnerung"<?php selected($a['art'], 'erinnerung'); ?>>Nur eine Erinnerung per Mail</option>
                <option value="mail"<?php selected($a['art'], 'mail'); ?>>Backup als Anhang per Mail</option>
            </select></label>
            <label>An diese E-Mail-Adresse<input type="email" name="an" value="<?php echo esc_attr($a['an'] ?: $u->email); ?>"></label>
            <div data-backup-pwfeld<?php echo $a['art'] === 'mail' ? '' : ' hidden'; ?>>
                <div class="tsvp-grid">
                    <label>Backup-Passwort<input type="password" name="auto_passwort" minlength="8" autocomplete="new-password"></label>
                    <label>Passwort wiederholen<input type="password" name="auto_passwort2" minlength="8" autocomplete="new-password"></label>
                </div>
                <p class="tsvp-small tsvp-muted"><?php echo $a['pw'] ? '<strong>Ein Passwort ist hinterlegt</strong> – nur zum Ändern ausfüllen. ' : 'Mindestens 8 Zeichen. '; ?>Das Passwort wird verschlüsselt auf dem Server gespeichert, damit das Portal das Backup allein erstellen kann. Backups über 15 MB gehen nicht per Mail – dann kommt nur eine Erinnerung. Mails mit Anhang liegen danach im Postfach: bitte die Datei sichern und die Mail löschen.</p>
            </div>
            <button type="submit" class="tsvp-btn">Speichern</button>
        </form>
        <p class="tsvp-small tsvp-muted">Hinweis: WordPress führt geplante Aufgaben aus, sobald jemand die Website besucht. Ist samstags abends niemand auf der Seite, kommt die Mail beim nächsten Besuch.</p>
    </section>
    <?php
}
