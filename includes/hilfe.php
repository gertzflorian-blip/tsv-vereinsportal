<?php
/**
 * Anleitungen im Portal – ersetzen die bisherigen Anleitungen für
 * Übungsleiter und Abteilungsleiter.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Eine Anleitung als aufklappbarer Abschnitt. */
function tsvp_hilfe_abschnitt($titel, $schritte, $offen = false, $hinweis = '', $farbe = '')
{
    ?>
    <details class="tsvp-hilfe<?php echo $farbe ? ' tsvp-hilfe--' . esc_attr($farbe) : ''; ?>"<?php echo $offen ? ' open' : ''; ?>>
        <summary><?php echo esc_html($titel); ?></summary>
        <ol class="tsvp-hilfe__schritte">
            <?php foreach ($schritte as $s) : ?>
                <li><strong><?php echo esc_html($s[0]); ?></strong><span><?php echo wp_kses($s[1], ['strong' => [], 'em' => []]); ?></span></li>
            <?php endforeach; ?>
        </ol>
        <?php if ($hinweis) : ?><p class="tsvp-hilfe__hinweis"><?php echo wp_kses($hinweis, ['strong' => []]); ?></p><?php endif; ?>
    </details>
    <?php
}

function tsvp_view_hilfe($u)
{
    $vorstand = tsvp_ist_echter_vorstand($u) && !tsvp_in_ansicht($u);
    $al       = tsvp_is_al($u) || $vorstand;
    ?>
    <div class="tsvp-pagehead"><div><h2>Anleitung</h2><p class="tsvp-muted">So funktioniert das Vereinsportal – Schritt für Schritt. Tippe auf ein Thema, um es aufzuklappen.</p></div>
        <div class="tsvp-pagehead__actions"><button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button></div></div>

    <?php tsvp_app_installieren_karte(); ?>

    <section class="tsvp-section">
        <h3>Für alle</h3>
        <?php
        tsvp_hilfe_abschnitt('Anmelden und als App aufs Handy legen', [
            ['Portal öffnen', 'Rufe <strong>tsv-much.de/vereinsportal</strong> auf und melde dich mit deiner E-Mail-Adresse und deinem Passwort an.'],
            ['Passwort vergessen?', 'Auf der Anmeldeseite auf <strong>„Passwort vergessen?“</strong> tippen. Du bekommst einen Link per E-Mail.'],
            ['Als App speichern', 'iPhone: in Safari auf <strong>Teilen → „Zum Home-Bildschirm“</strong>. Android: in Chrome über <strong>⋮ → „App installieren“</strong>. Am PC: oben auf dieser Seite <strong>„Jetzt installieren“</strong> (Chrome oder Edge).'],
            ['Deine Daten', 'Unter <strong>„Mein Konto“</strong> (oben auf deinen Namen tippen) hinterlegst du deine IBAN und änderst dein Passwort.'],
        ], true);

        tsvp_hilfe_abschnitt('Übungsleiter-Abrechnung (pro Quartal)', [
            ['Formular öffnen', '<strong>Abrechnungen → „+ Neue Abrechnung“</strong> oder auf der Startseite <strong>„+ Abrechnung“</strong>.'],
            ['Quartal wählen', 'Das Quartal auswählen, für das du abrechnest. Dein Stundensatz ergibt sich aus deiner Lizenz – die trägt die Abteilungsleitung ein.'],
            ['Trainingstage eintragen', 'Für jeden Trainingstag <strong>Datum, Beginn und Ende</strong> eintragen. Die Stunden werden automatisch berechnet. Mit <strong>„+ Trainingstag hinzufügen“</strong> kommen weitere Zeilen dazu – Zeiten und Gruppe werden übernommen.'],
            ['Fahrtkosten (optional)', 'Haken bei <strong>„Fahrtkosten abrechnen“</strong> setzen, Anzahl der Tage prüfen und die einfache Strecke in km eintragen. Erstattet werden 0,30 € je km, wenn der Weg mehr als 10 km beträgt.'],
            ['Unterschreiben und einreichen', 'Mit Finger oder Maus im Unterschriftenfeld unterschreiben (oder über <strong>„Foto hochladen“</strong> ein Foto der Unterschrift nehmen), Angaben bestätigen und <strong>„Abrechnung einreichen“</strong>. Deine Abteilungsleitung bekommt automatisch eine E-Mail.' . ($al ? ' <strong>Als Abteilungsleitung</strong> ist deine eigene Abrechnung für deine Abteilung direkt zur Auszahlung freigegeben – der Vorstand wird informiert.' : '')],
            ['Wie geht es weiter?', 'Die Abteilungsleitung prüft und unterschreibt, danach überweist der Vorstand. Über jeden Schritt bekommst du eine E-Mail. Mit <strong>„Drucken / PDF“</strong> speicherst du eine Kopie.'],
        ], !$al, 'Pro Quartal ist eine Abrechnung je Abteilung möglich. Fehler entdeckt? Solange sie noch nicht geprüft ist, kannst du sie <strong>zurückziehen</strong> und neu einreichen.');

        tsvp_hilfe_abschnitt('Auszahlungsantrag (Auslagen erstatten)', [
            ['Formular öffnen', '<strong>Abrechnungen → Auszahlungsanträge → „+ Neuer Antrag“</strong>.'],
            ['Belege eintragen', 'Für jeden Beleg <strong>Datum, Verwendungszweck und Betrag</strong> eintragen. Der Gesamtbetrag wird automatisch berechnet.'],
            ['Belegdateien anhängen', 'Bis zu <strong>10 Dateien</strong> (PDF, Fotos oder Office-Dateien) auswählen – am Handy geht auch direkt die Kamera.'],
            ['Bankverbindung und Unterschrift', 'Kontoinhaber*in und IBAN prüfen, unterschreiben und <strong>„Antrag stellen“</strong>.'],
            ['Wie geht es weiter?', $al ? 'Anträge von Abteilungsleitungen für die eigene Abteilung sind direkt zur Auszahlung freigegeben – der Vorstand wird informiert. Anträge von Übungsleitern prüft zuerst die Abteilungsleitung.' : 'Zuerst prüft und unterschreibt deine Abteilungsleitung, dann genehmigt der Vorstand und überweist das Geld.'],
        ]);

        tsvp_hilfe_abschnitt('Kursabrechnung (Einnahmen aus Kursen)', [
            ['Formular öffnen', '<strong>Abrechnungen → Kursabrechnungen → „+ Neue Kursabrechnung“</strong>.'],
            ['Kursdaten', 'Kursbezeichnung, Wochentag, Uhrzeit, Kursbeginn und -ende sowie die Anzahl der Termine eintragen.'],
            ['Einnahmen', 'Anzahl der Teilnehmenden und den Beitrag je Person – getrennt nach Mitgliedern und Nicht-Mitgliedern. Die Summe wird automatisch berechnet.'],
            ['Einzahlen', 'Die Einnahmen werden auf das Vereinskonto <strong>' . esc_html(tsvp_vereinskonto()) . '</strong> eingezahlt.'],
            ['Unterschreiben und einreichen', 'Unterschreiben und einreichen. Die Abteilungsleitung prüft, der Vorstand verbucht die Einnahmen.'],
        ]);
        ?>
    </section>

    <?php if ($al) : ?>
    <section class="tsvp-section">
        <h3>Für Abteilungsleitungen</h3>
        <?php
        tsvp_hilfe_abschnitt('Abrechnungen prüfen und freigeben', [
            ['Benachrichtigung', 'Reicht jemand aus deiner Abteilung etwas ein, bekommst du eine E-Mail mit Link. Alles Offene steht auch auf der <strong>Startseite unter „Zu prüfen“</strong>.'],
            ['Prüfen', 'Stunden, Zeiten, Fahrtkosten und Stundensatz kontrollieren. Passt der Stundensatz zur Lizenz?'],
            ['Freigeben', 'Unten im Feld <strong>„Prüfen“</strong> unterschreiben und auf <strong>„Freigeben“</strong> tippen. Der Vorstand wird informiert.'],
            ['Ablehnen', 'Bei Fehlern einen Kommentar schreiben und <strong>„Ablehnen“</strong>. Die Person bekommt den Kommentar per E-Mail und kann neu einreichen.'],
        ], true, '', 'al');

        tsvp_hilfe_abschnitt('Auszahlungsanträge von Übungsleitern befürworten', [
            ['Antrag öffnen', 'Anträge mit Status <strong>„Bei Abteilungsleitung“</strong> warten auf dich.'],
            ['Belege prüfen', 'Positionen und Belegdateien ansehen.'],
            ['Befürworten', 'Unterschreiben und <strong>„Befürworten & an Vorstand“</strong> tippen – oder mit Kommentar ablehnen.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Kursabrechnungen und Aufnahmeanträge', [
            ['Kursabrechnungen', 'Prüfen, unterschreiben und freigeben – wie bei den Stunden-Abrechnungen.'],
            ['Aufnahmeanträge', 'Unter <strong>„Aufnahmen“</strong> siehst du die Anträge für deine Abteilung. Prüfen und <strong>„Antrag freigeben“</strong>. Sind mehrere Abteilungen beteiligt, ist der Antrag erst freigegeben, wenn alle zugestimmt haben.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Übungsleiter anlegen', [
            ['Person anlegen', '<strong>Verwaltung → Personen → „+ Person anlegen“</strong>.'],
            ['Lizenz wählen', 'Die <strong>Lizenz / Qualifikation</strong> auswählen – der Stundensatz wird automatisch eingetragen. Für Sonderfälle „Individueller Stundensatz“ wählen.'],
            ['Einladen', 'Mit Haken bei <strong>„Einladung per E-Mail senden“</strong> bekommt die Person einen Link, um ihr Passwort festzulegen.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Eigene Abrechnungen und Anträge', [
            ['Einreichen', 'Deine eigenen Abrechnungen, Anträge und Kursabrechnungen reichst du genauso ein wie alle anderen.'],
            ['Prüfung', 'Niemand gibt eigene Einreichungen frei – deine prüft der Vorstand (Vier-Augen-Prinzip).'],
        ], false, '', 'al');
        ?>
    </section>
    <?php endif; ?>

    <?php if ($vorstand) : ?>
    <section class="tsvp-section">
        <h3>Für den Vorstand</h3>
        <?php
        tsvp_hilfe_abschnitt('Genehmigen, auszahlen, verbuchen', [
            ['Auszahlungsanträge', 'Antrag öffnen, unterschreiben und <strong>„Genehmigen“</strong>. Nach der Überweisung <strong>„Als ausgezahlt markieren“</strong>.'],
            ['Abrechnungen', 'Freigegebene Abrechnungen nach der Überweisung <strong>„Als ausgezahlt markieren“</strong>. Die Startseite zeigt, was zur Auszahlung bereitsteht.'],
            ['Kursabrechnungen', 'Sind die Einnahmen auf dem Vereinskonto eingegangen: <strong>„Als verbucht markieren“</strong>.'],
            ['Aufnahmeanträge', 'Unter <strong>„Aufnahmen“</strong> Status setzen, PDF öffnen und Felder kopieren. Fehlt eine Abteilungsfreigabe, kannst du <strong>als Vorstand freigeben</strong>.'],
        ], true, '', 'vorstand');

        tsvp_hilfe_abschnitt('Ansicht einer Abteilungsleitung', [
            ['Wechseln', 'Auf der Startseite bei <strong>„Ansicht als Abteilungsleitung“</strong> eine Abteilung wählen oder unter „Abteilungen“ auf <strong>„Als Leitung ansehen“</strong> tippen.'],
            ['Zurück', 'Über den gelben Balken oben: <strong>„← Zurück zur Vorstandsansicht“</strong>. In der Vorschau lässt sich nichts ändern.'],
        ], false, '', 'vorstand');
        ?>
    </section>
    <?php endif; ?>
    <?php
}
