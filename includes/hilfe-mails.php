<?php
/**
 * Anleitung → „E-Mails & Erinnerungen“: Überblick, welche E-Mails das Portal wann an wen verschickt.
 * Reine Anzeige. Bei neuen Mails im Code bitte hier ergänzen.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Alle Mails: [Anlass, Empfänger, Inhalt, für wen sichtbar (ul/al/v)].
 * Gruppiert nach: automatisch (Zeitplan), bei Aktionen, von Hand ausgelöst, altes System.
 */
function tsvp_hilfe_mails_liste()
{
    return [
        'Automatisch nach Zeitplan (täglich geprüft)' => [
            ['Ende jedes Quartals: 7 Tage vorher und 10 Tage danach', 'Übungsleitungen, die für das Quartal noch keine Abrechnung eingereicht haben (nur mit Haken „Rechnet Stunden ab“)', 'Erinnerung, die Übungsleiter-Abrechnung einzureichen.', ['ul', 'al', 'v']],
            ['Lizenz oder erweitertes Führungszeugnis läuft ab: 3 Monate vorher, 1 Monat vorher und am Ablauftag', 'Die Person selbst, dazu eine Sammel-Mail an ihre Abteilungsleitung (ohne Abteilungsleitung: Vorstand)', 'Bitte rechtzeitig erneuern bzw. „Nachweis abgelaufen“. Jede Stufe nur einmal.', ['ul', 'al', 'v']],
            ['7 Tage vor einer Hallensperrung', 'Alle Abteilungsleitungen', 'Welche TSV-Gruppen betroffen sind, dazu die weiteren Sperrungen der nächsten 60 Tage. Ohne Link ins Portal.', ['al', 'v']],
            ['ToDo: 2 Tage vor Fälligkeit und am Tag nach Fälligkeit', 'Die zuständige Person', '„Bald fällig“ bzw. „Überfällig“.', ['v']],
        ],
        'Bei Aktionen im Portal' => [
            ['Übungsleiter-Abrechnung eingereicht', 'Die Person (Eingangsbestätigung) und die Abteilungsleitung der gewählten Abteilung (zur Prüfung). Ohne Abteilungsleitung: Vorstand. Reicht die Abteilungsleitung selbst in ihrer Abteilung ein: direkt an den Vorstand.', 'Zeitraum, Abteilung, Stunden, Betrag.', ['ul', 'al', 'v']],
            ['Abrechnung freigegeben, abgelehnt oder ausgezahlt', 'Die Person. Bei Freigabe durch die Abteilungsleitung zusätzlich der Vorstand (zur Auszahlung).', 'Neuer Status, bei Ablehnung mit Kommentar.', ['ul', 'al', 'v']],
            ['Übungsleiterfreibetrag zu 80 % erreicht oder überschritten', 'Abteilungsleitung der Abteilung und Geschäftsführung', 'Summe im Jahr und die auslösende Abrechnung.', ['al', 'v']],
            ['Auszahlungsantrag eingereicht', 'Die Person (Eingangsbestätigung) und je nach Ablauf die Abteilungsleitung (zum Befürworten) oder der Schatzmeister', 'Zweck und Betrag.', ['ul', 'al', 'v']],
            ['Auszahlungsantrag befürwortet, genehmigt, abgelehnt oder ausgezahlt', 'Die Person, nach dem Befürworten auch der Schatzmeister', 'Neuer Status.', ['ul', 'al', 'v']],
            ['Kursabrechnung eingereicht', 'Die Person (Eingangsbestätigung) und die Abteilungsleitung (zur Prüfung)', 'Kurs und Einnahmen.', ['ul', 'al', 'v']],
            ['Kursabrechnung freigegeben, abgelehnt oder verbucht', 'Die Person, bei Freigabe auch der Vorstand', 'Neuer Status.', ['ul', 'al', 'v']],
            ['Einladung ins Portal oder „Passwort vergessen“', 'Die Person', 'Link zum Festlegen des Passworts (7 Tage gültig).', ['ul', 'al', 'v']],
            ['Selbst registriert', 'Die Person (Eingang) und die Abteilungsleitung bzw. der Vorstand (zum Freischalten)', 'Danach eine Mail an die Person: freigeschaltet oder abgelehnt.', ['al', 'v']],
            ['Anliegen erstellt oder beantwortet', 'Vorstand bzw. Abteilungsleitung der Abteilung, Antworten an die Person, die das Anliegen gestellt hat', 'Betreff und Nachricht. Interne Notizen gehen nur an den Vorstand.', ['ul', 'al', 'v']],
            ['Vertrag erstellt', 'Die Übungsleitung („Dein Vertrag ist bereit“) und die Abteilungsleitung, sonst der Vorstand („Vertrag zur Unterschrift“)', 'Persönlicher Link zum Unterschreiben. Sind beide Unterschriften da: „Dein Vertrag ist gültig“ an die Übungsleitung.', ['ul', 'al', 'v']],
            ['Neues Protokoll hochgeladen oder abgeschlossen', 'Alle Abteilungsleitungen, nur wenn der Haken „Abteilungsleitungen informieren“ gesetzt ist', 'Kurzer Hinweis mit Link, die Datei bleibt im Portal.', ['al', 'v']],
            ['ToDo zugewiesen oder geändert', 'Die zuständige Person bzw. die Beteiligten', 'Titel, Fälligkeit, Änderung.', ['v']],
            ['Aufnahmeantrag von allen Abteilungen freigegeben', 'info@tsv-much.de', 'Das Mitglied kann angelegt werden.', ['v']],
            ['Alte Abrechnung „ohne Unterschrift freigegeben (Vorstand)“', 'Die Person und schatzmeister@tsv-much.de', 'Freigabe-Hinweis, die IBAN steht nur im Portal.', ['v']],
            ['Alte Abrechnung „als überwiesen markiert“', 'Die Person', 'Betrag und die letzten 4 Stellen der IBAN.', ['v']],
        ],
        'Nur wenn man es von Hand auslöst' => [
            ['Hallenplan: „Erinnerungen an die Abteilungsleitungen“', 'Alle Abteilungsleitungen', 'Einmalige Übersicht der kommenden Sperrungen.', ['v']],
            ['Vertrag: „Erinnern“', 'Wer noch unterschreiben muss', 'Erinnerung mit Link.', ['al', 'v']],
            ['Aufnahmeantrag: „Erinnern“', 'Abteilungsleitung der Abteilung', 'Antrag wartet auf Freigabe.', ['v']],
            ['Protokoll: PDF verschicken / Aufgaben verschicken', 'Die Anwesenden bzw. die Zuständigen einer Aufgabe', 'Protokoll als PDF bzw. die Aufgabe mit Frist.', ['v']],
            ['Bescheinigung (z. B. für das Führungszeugnis) per E-Mail', 'Die Person', 'Bescheinigung als PDF.', ['v']],
            ['Mitgliederlisten an die Abteilungen', 'Die Abteilungsleitungen', 'Mitgliederliste der Abteilung als PDF.', ['v']],
            ['Korrektur einer Abrechnung oder eines Auszahlungsantrags', 'Die Person, die eingereicht hat', 'Wenn der Vorstand etwas korrigiert und den Haken „per E-Mail informieren“ gesetzt lässt: was geändert wurde und warum.', ['v', 'ul', 'al']],
            ['Jubiläen & runde Geburtstage', 'Die Abteilungsleitungen', 'Nur wenn der Vorstand unter Bestandsdaten auf „An Abteilungsleitungen senden“ klickt: Liste der Jubilare ihrer Abteilung als PDF.', ['v']],
            ['Verwaltung → E-Mail: „Test des Absenders“', 'Du selbst', 'Prüft, ob Mails ankommen.', ['v']],
        ],
        'Altes System (Online-Formular, solange es noch genutzt wird)' => [
            ['Abrechnung über das alte Formular eingereicht', 'Abteilungsleitung (Freigabe-Link) und die Person (Eingang)', 'Kommt aus dem alten System, nicht aus dem Portal.', ['al', 'v']],
            ['Alte Abrechnung von der Abteilungsleitung freigegeben', 'info@tsv-much.de, schatzmeister@tsv-much.de (mit IBAN) und die Person (mit PDF)', 'Kommt aus dem alten System.', ['al', 'v']],
        ],
    ];
}

function tsvp_view_hilfe_mails($u)
{
    $rolle = $u->rolle;
    $ich = $rolle === 'vorstand' ? 'v' : (in_array($rolle, ['abteilungsleiter', 'al_ul'], true) ? 'al' : 'ul');
    tsvp_back('Anleitung', ['bereich' => 'hilfe']);
    ?>
    <div class="tsvp-pagehead"><div><h2>E-Mails &amp; Erinnerungen</h2>
        <p class="tsvp-muted">Was das Portal wann an wen verschickt<?php echo $ich === 'v' ? '' : ' – soweit es dich betrifft'; ?>. Alle Mails kommen von <strong>noreply@tsv-much.de</strong>.</p></div>
        <div class="tsvp-pagehead__actions"><button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button></div></div>
    <?php foreach (tsvp_hilfe_mails_liste() as $gruppe => $zeilen) :
        $zeilen = array_filter($zeilen, function ($z) use ($ich) { return in_array($ich, $z[3], true); });
        if (!$zeilen) {
            continue;
        } ?>
        <section class="tsvp-section">
            <h3><?php echo esc_html($gruppe); ?></h3>
            <div class="tsvp-tablewrap"><table class="tsvp-table tsvp-hmails">
                <thead><tr><th>Wann</th><th>An wen</th><th>Inhalt</th></tr></thead>
                <tbody>
                <?php foreach ($zeilen as $z) : ?>
                    <tr><td><strong><?php echo esc_html($z[0]); ?></strong></td><td><?php echo esc_html($z[1]); ?></td><td><?php echo esc_html($z[2]); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </section>
    <?php endforeach;
}
