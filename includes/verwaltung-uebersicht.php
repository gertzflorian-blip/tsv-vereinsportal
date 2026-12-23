<?php
/**
 * Übersicht „Verwaltung“ (Vorstand): Grafik Personen pro Abteilung und was in den Unterpunkten gemacht wird.
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_view_verwaltung_uebersicht($u)
{
    global $wpdb;
    $leute = (array) $wpdb->get_results('SELECT id, rolle, minijob, abteilung_id, abteilungen_weitere FROM ' . tsvp_t('benutzer') . ' WHERE aktiv = 1');
    $abt = [];
    $vorstand = 0;
    foreach ($leute as $p) {
        $rolle = (string) ($p->rolle ?? '');
        if ($rolle === 'vorstand') {
            $vorstand++;
        } elseif ((int) ($p->abteilung_id ?? 0)) {
            $art = in_array($rolle, ['abteilungsleiter', 'al_ul'], true) ? 'al' : (!empty($p->minijob) ? 'mini' : 'ul');
            $name = tsvp_abteilung_name($p->abteilung_id);
            $abt[$name][$art] = ($abt[$name][$art] ?? 0) + 1;
        }
        // Übungsleitung in weiteren Abteilungen (auch Vorstand)
        foreach ((array) json_decode((string) ($p->abteilungen_weitere ?? ''), true) as $wid) {
            if ((int) $wid && (int) $wid !== (int) ($p->abteilung_id ?? 0)) {
                $name = tsvp_abteilung_name((int) $wid);
                $abt[$name]['ul'] = ($abt[$name]['ul'] ?? 0) + 1;
            }
        }
    }
    $zahl = function ($n) { return (int) $n === 1 ? '1 Person' : (int) $n . ' Personen'; };
    $mf = function_exists('tsvp_maillog_fehler_anzahl') ? tsvp_maillog_fehler_anzahl() : 0;
    ?>
    <div class="tsvp-pagehead">
        <div><h2>Verwaltung</h2><p class="tsvp-muted">Überblick über Personen und Einstellungen – die einzelnen Bereiche findest du in den Unterpunkten.</p></div>
        <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--primary" href="<?php echo tsvp_link(['bereich' => 'verwaltung', 'person' => 'neu']); ?>">+ Person anlegen</a></div>
    </div>
    <?php if (function_exists('tsvp_verwaltung_teile')) : ?>
        <div class="tsvp-chips tsvp-chips--unter">
            <?php foreach (tsvp_verwaltung_teile($u) as $k => $l) : ?><a href="<?php echo tsvp_link($l[1]); ?>"><?php echo esc_html($l[0]); ?></a><?php endforeach; ?>
        </div>
    <?php endif;
    tsvp_abr_balken_gestapelt('Personen pro Abteilung', $abt, [
        'al'   => ['Abteilungsleitung', 'al'],
        'ul'   => ['Übungsleitung', 'ulh'],
        'mini' => ['Minijob', 'aus'],
    ], count($leute) . ' aktive Zugänge, davon ' . $vorstand . ' im Vorstand · Übungsleitungen in mehreren Abteilungen zählen in jeder mit', $zahl);
    if (!$abt) : ?>
        <div class="tsvp-card"><p class="tsvp-muted" style="margin:0">Noch keine Personen in den Abteilungen.</p></div>
    <?php endif;
    $texte = [
        'personen' => ['Alle Zugänge mit Rolle, Abteilung und Stundensatz: anlegen, bearbeiten, einladen, deaktivieren oder löschen. Dazu der Stand von Vertrag, Führungszeugnis, Lizenz und Nutzungsbedingungen je Person.', count($leute) . ' aktiv'],
        'nutzung'  => ['Der Text der Nutzungsbedingungen, die jede Person beim Login bestätigt, und wer schon zugestimmt hat.', ''],
        'lizenzen' => ['Eigene Lizenzen mit eigenem Stundensatz, z. B. nur für eine Abteilung oder eine bestimmte Person. Die Abrechnung nimmt den Satz dann daraus.', ''],
        'email'    => ['Absendername, Absender- und Antwortadresse sowie der Kontakt bei Fragen für alle E-Mails des Portals.', ''],
        'backup'   => ['Gesichertes Backup aller Portaldaten herunterladen und die wöchentliche automatische Sicherung einstellen.', ''],
        'mails'    => ['Protokoll aller E-Mails, die das Portal verschickt hat – mit Status, falls eine nicht zugestellt wurde.', $mf ? $mf . ' fehlgeschlagen' : ''],
    ];
    ?>
    <h3 class="tsvp-sec">Was du in den Unterpunkten machst</h3>
    <div class="tsvp-abr-start__karten">
        <?php foreach (tsvp_verwaltung_teile($u) as $k => $l) : if (!isset($texte[$k])) { continue; } ?>
            <div class="tsvp-card tsvp-abr-start__karte">
                <strong><?php echo esc_html($l[0]); ?></strong>
                <span><?php echo esc_html($texte[$k][0]); ?></span>
                <?php if ($texte[$k][1] !== '') : ?><em class="tsvp-abr-start__tag"><?php echo esc_html($texte[$k][1]); ?></em><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}
