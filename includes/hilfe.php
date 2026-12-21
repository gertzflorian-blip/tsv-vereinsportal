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
    <details class="tsvp-hilfe<?php echo $farbe ? ' tsvp-hilfe--' . esc_attr($farbe) : ''; ?>">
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
    // Maßgeblich ist die Rolle, in der man gerade unterwegs ist (in der Vorschau also die der Abteilungsleitung).
    $rolle  = $u->rolle;
    $ist_v  = $rolle === 'vorstand';
    $ist_al = in_array($rolle, ['abteilungsleiter', 'al_ul'], true);
    $ist_ul = in_array($rolle, ['uebungsleiter', 'al_ul'], true);
    $konto  = esc_html(tsvp_vereinskonto());
    if (($_GET['teil'] ?? '') === 'mails' && function_exists('tsvp_view_hilfe_mails')) {
        tsvp_view_hilfe_mails($u);
        return;
    }
    $fuer   = $ist_v ? 'Vorstand' : ($rolle === 'al_ul' ? 'Abteilungsleitung & Übungsleitung' : ($ist_al ? 'Abteilungsleitung' : 'Übungsleitung'));
    ?>
    <div class="tsvp-pagehead"><div><h2>Anleitung</h2><p class="tsvp-muted">So funktioniert das Vereinsportal für dich als <strong><?php echo esc_html($fuer); ?></strong> – Schritt für Schritt. Tippe auf ein Thema, um es aufzuklappen.</p></div>
        <div class="tsvp-pagehead__actions"><a class="tsvp-btn tsvp-btn--sm" href="<?php echo tsvp_link(['bereich' => 'hilfe', 'teil' => 'mails']); ?>">✉ E-Mails &amp; Erinnerungen</a><button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button></div></div>

    <?php tsvp_app_installieren_karte(); ?>

    <section class="tsvp-section">
        <h3>Erste Schritte</h3>
        <?php
        tsvp_hilfe_abschnitt('Anmelden, Passwort und App', [
            ['Zugang bekommen', 'Entweder bekommst du eine <strong>Einladung per E-Mail</strong> und legst über den Link dein Passwort fest – oder du <strong>registrierst dich selbst</strong> auf der Anmeldeseite unter „Jetzt registrieren“ (Name, E-Mail, Abteilung, Passwort). Nach der Registrierung schaltet deine Abteilungsleitung bzw. der Vorstand dich frei, du bekommst dann eine E-Mail.'],
            ['Anmelden', 'Auf <strong>tsv-much.de/vereinsportal</strong> mit E-Mail-Adresse und Passwort anmelden.'],
            ['Nutzungsbedingungen', 'Beim ersten Anmelden bestätigst du einmal die <strong>Nutzungsbedingungen und den Datenschutzhinweis</strong>. Erst danach kannst du das Portal nutzen.'],
            ['Passwort vergessen?', 'Auf der Anmeldeseite <strong>„Passwort vergessen?“</strong> antippen – du bekommst einen neuen Link per E-Mail.'],
            ['Als App installieren', 'Siehe oben auf dieser Seite: am PC mit Chrome oder Edge über <strong>„Jetzt installieren“</strong>, am iPhone über <strong>Teilen → „Zum Home-Bildschirm“</strong>, bei Android über <strong>⋮ → „App installieren“</strong>.'],
            ['Mein Konto', 'Oben auf deinen Namen tippen: dort lädst du ein <strong>Profilfoto</strong> hoch, hinterlegst deine <strong>IBAN</strong> für Auszahlungen und änderst dein Passwort.'],
        ], true);

        tsvp_hilfe_abschnitt('E-Mails vom Portal', [
            ['Absender', 'Alle Nachrichten kommen von <strong>noreply@tsv-much.de</strong>. Auf diese Adresse bitte <strong>nicht antworten</strong> – sie wird nicht gelesen.'],
            ['Was du bekommst', $ist_v
                ? 'Eingangsbestätigungen für eigene Einreichungen, Hinweise auf neue Vorgänge zur Genehmigung bzw. Auszahlung und Statusänderungen.'
                : ($ist_al
                    ? 'Eingangsbestätigungen, Hinweise auf neue Einreichungen deiner Abteilung, Statusänderungen und 7 Tage vor einer Hallensperrung eine Erinnerung.'
                    : 'Eine Eingangsbestätigung für alles, was du einreichst, und eine Nachricht bei jeder Freigabe, Ablehnung oder Auszahlung.')],
            ['Fragen?', 'Wende dich an deine Abteilungsleitung oder an den Vorstand (<strong>info@tsv-much.de</strong>).'],
            ['Übersicht', 'Eine vollständige Liste, wann welche E-Mail und Erinnerung kommt, findest du oben über <strong>„E-Mails &amp; Erinnerungen“</strong>.'],
        ]);
        ?>
    </section>

    <?php if ($ist_ul) : ?>
    <section class="tsvp-section">
        <h3>Für Übungsleitungen</h3>
        <?php
        tsvp_hilfe_abschnitt('Übungsleiter-Abrechnung (pro Quartal oder Monat)', [
            ['Formular öffnen', 'Auf der Startseite <strong>„+ Abrechnung“</strong> oder <strong>Abrechnungen → „+ Neue Abrechnung“</strong>.'],
            ['Jahr, Monat und Abteilung', '<strong>Jahr</strong> und <strong>Monat</strong> wählen, dazu die Abteilung. Dein <strong>Stundensatz</strong> ergibt sich aus deiner Lizenz – die trägt die Abteilungsleitung ein.'],
            ['Trainingstage', 'Das Portal listet alle Tage des Zeitraums auf. Trag bei jedem Trainingstag einfach die <strong>Stunden</strong> ein (halbe Stunden als 1,5), leere Tage zählen nicht. Möchtest du mehrere Monate auf einmal abrechnen (z. B. ein Quartal oder das ganze Jahr), wählst du danach einfach den nächsten <strong>Monat</strong>: Alles Eingetragene bleibt erhalten und kommt zusammen in eine Abrechnung. Mit den Knöpfen <strong>Mo – So</strong> blendest du Wochentage aus, an denen du kein Training hast. Die Gruppe trägst du einmal für alle Tage ein.'],
            ['Gruppen aus dem Hallenplan', 'Sind dir in der Verwaltung <strong>Gruppen aus dem Hallenplan</strong> zugeordnet, hat jede Gruppe eine eigene Spalte mit <strong>Vorschlag</strong> (Dauer laut Hallenplan, ohne Hallensperrungen und Absagen), dem Haken <strong>„Stimmt“</strong> und dem <strong>tatsächlichen</strong> Wert. Haken gesetzt = Vorschlag zählt; sonst zählt, was du rechts einträgst. „Alle Vorschläge übernehmen“ setzt alle Haken eines Monats. Feiertage und Schulferien sind markiert. In der Abrechnung sieht die Prüfung, wo vom Vorschlag abgewichen wurde. Abgerechnet wird mit deiner Lizenz (bei mehreren Lizenzen je Gruppe festgelegt).'],
            ['Zwischenspeichern', 'Mit <strong>„Zwischenspeichern“</strong> sicherst du deine Einträge, zum Beispiel nach jedem Monat. Du kannst die Seite schließen und später unter <strong>Abrechnungen</strong> über <strong>„Weitermachen“</strong> fortfahren – so oft du willst, z. B. heute zwei Tage, morgen zwei weitere. Mit <strong>„Löschen“</strong> wirfst du den Zwischenstand weg. Erst „Abrechnung einreichen“ schickt alles zur Prüfung. Ohne Speichern gehen die Einträge verloren, sobald du die Seite verlässt.'],
            ['Minijobber', 'Wer als <strong>Minijobber</strong> hinterlegt ist, rechnet monatlich ab und trägt je Arbeitstag <strong>Beginn und Ende</strong> ein – das verlangt das Mindestlohngesetz (§ 17), spätestens 7 Tage nach dem Tag. Die Dauer rechnet das Portal, und es merkt sich, wann jeder Tag erfasst wurde. Liegt der Monatsbetrag über der Minijob-Grenze oder der Satz unter dem Mindestlohn, erscheint ein Hinweis.'],
            ['Mehrere Lizenzen?', 'Sind bei dir mehrere Lizenzen hinterlegt, wählst du <strong>pro Trainingstag</strong>, welche gilt – der passende Stundensatz wird automatisch genommen.'],
            ['Fahrtkosten (optional)', 'Haken bei <strong>„Fahrtkosten abrechnen“</strong>, Anzahl der Tage und einfache Strecke in km eintragen. Erstattet werden 0,30 € je km, wenn der Weg mehr als 10 km beträgt.'],
            ['Unterschreiben und einreichen', 'Mit Finger oder Maus unterschreiben (oder <strong>„Foto hochladen“</strong> mit einem Foto deiner Unterschrift), Angaben bestätigen und <strong>„Abrechnung einreichen“</strong>.'],
            ['Wie geht es weiter?', $ist_al
                ? 'Rechnest du für <strong>deine eigene Abteilung</strong> ab, ist die Abrechnung sofort zur Auszahlung freigegeben – der Vorstand wird informiert. Für eine andere Abteilung prüft deren Abteilungsleitung.'
                : 'Deine Abteilungsleitung prüft und unterschreibt, danach überweist der Vorstand. Über jeden Schritt bekommst du eine E-Mail.'],
        ], true, 'Pro Quartal ist eine Abrechnung je Abteilung möglich. Fehler entdeckt? Solange sie noch nicht geprüft ist, kannst du sie in der Abrechnung <strong>„Zurückziehen & löschen“</strong> und neu einreichen. Mit <strong>„Drucken / PDF“</strong> speicherst du eine Kopie.');

        tsvp_hilfe_abschnitt('Auszahlungsantrag (Auslagen erstatten)', [
            ['Formular öffnen', 'Startseite <strong>„+ Auszahlung“</strong> oder <strong>Abrechnungen → Auszahlungen → „+ Neuer Antrag“</strong>.'],
            ['Wofür und Abteilung', 'Kurz beschreiben, wofür das Geld war (z. B. „Bälle für die E-Jugend“), und die Abteilung wählen.'],
            ['Belege eintragen', 'Für jeden Beleg <strong>Datum, Text und Betrag</strong>. Der Gesamtbetrag wird automatisch berechnet.'],
            ['Belegdateien anhängen', 'Bis zu <strong>10 Dateien</strong> (PDF, Fotos, Office) – am Handy geht auch direkt die Kamera.'],
            ['Bankverbindung und Unterschrift', 'Kontoinhaber*in und IBAN prüfen, unterschreiben und <strong>„Antrag stellen“</strong>.'],
            ['Wie geht es weiter?', $ist_al
                ? 'Für <strong>deine eigene Abteilung</strong> ist der Antrag sofort zur Auszahlung freigegeben, der Vorstand überweist.'
                : 'Zuerst befürwortet deine Abteilungsleitung, dann genehmigt der Vorstand und überweist das Geld.'],
        ]);

        tsvp_hilfe_abschnitt('Kursabrechnung (Einnahmen aus Kursen)', [
            ['Formular öffnen', 'Startseite <strong>„+ Kurs“</strong> oder <strong>Abrechnungen → Kurse → „+ Neue Kursabrechnung“</strong>.'],
            ['Kursdaten', 'Bezeichnung, Wochentag, Uhrzeit, Kursbeginn und -ende sowie die Anzahl der Termine.'],
            ['Einnahmen', 'Anzahl der Teilnehmenden und Beitrag je Person – getrennt nach Mitgliedern und Nicht-Mitgliedern. Die Summe rechnet das Portal aus.'],
            ['Einzahlen', 'Die Einnahmen zahlst du auf das Vereinskonto <strong>' . $konto . '</strong> ein.'],
            ['Einreichen', 'Unterschreiben und einreichen. ' . ($ist_al ? 'Deine eigene Kursabrechnung prüft der Vorstand' : 'Die Abteilungsleitung prüft') . ', der Vorstand verbucht die Einnahmen.'],
        ]);

        tsvp_hilfe_abschnitt('Dein Übungsleitervertrag', [
            ['Einladung', 'Wenn deine Abteilungsleitung einen Vertrag startet, bekommst du eine E-Mail mit einem <strong>persönlichen Link</strong> – dafür brauchst du keinen Portal-Zugang. Im Portal erscheint zusätzlich ein Hinweis auf der Startseite.'],
            ['Ausfüllen', 'Deine Angaben ergänzen bzw. prüfen – z. B. Steuernummer und Finanzamt sowie die Angaben zum Übungsleiterfreibetrag (3.300 € im Jahr).'],
            ['Unterschreiben', 'Unterschreiben und absenden. Danach unterschreibt die Abteilungsleitung für den Verein – du bekommst Bescheid, sobald der Vertrag gültig ist. Dauert es zu lange, kannst du im Vertrag <strong>„Abteilungsleitung erneut erinnern“</strong>.'],
            ['Ansehen', 'Unter <strong>„Mein Konto“</strong> findest du deinen Vertrag jederzeit zum Ansehen und Drucken.'],
        ]);

        tsvp_hilfe_abschnitt('Status verfolgen und Hallenplan', [
            ['Status', 'Unter <strong>„Abrechnungen“</strong> siehst du alles, was du eingereicht hast, mit Status: <strong>Eingereicht → Freigegeben → Ausgezahlt</strong> (oder Abgelehnt mit Kommentar).'],
            ['Abgelehnt?', 'Den Kommentar lesen, korrigieren und einfach <strong>neu einreichen</strong>.'],
            ['Hallenplan', 'Unter <strong>„Hallen“</strong> siehst du, wer wann in welcher Halle trainiert, inklusive <strong>Sperrungen</strong> (rot schraffiert) und Absagen. Am Handy Halle und Tag oben auswählen.'],
            ['Kopie deiner Lizenz', 'Unter <strong>„Mein Konto“ → „Meine Lizenzen“</strong> lädst du eine Kopie (Foto oder PDF) deiner gültigen Lizenz hoch – auch nach jeder Verlängerung. Deine Abteilungsleitung bekommt Bescheid.'],
            ['Lizenz und Führungszeugnis', 'Läuft deine Lizenz oder dein erweitertes Führungszeugnis ab, bekommst du <strong>3 Monate</strong> und <strong>1 Monat</strong> vorher eine Erinnerung per E-Mail. Neue Lizenz: Kopie hochladen. Neues Führungszeugnis: deiner Abteilungsleitung zeigen.'],
        ]);
        ?>
    </section>
    <?php endif; ?>

    <?php if ($ist_al) : ?>
    <section class="tsvp-section">
        <h3>Für Abteilungsleitungen</h3>
        <?php
        tsvp_hilfe_abschnitt('Überblick auf der Startseite', [
            ['Zu prüfen', 'Alles aus deiner Abteilung, das auf dich wartet, steht auf der <strong>Startseite unter „Zu prüfen“</strong> – Abrechnungen, Auszahlungsanträge, Kursabrechnungen und Verträge.'],
            ['E-Mail', 'Zusätzlich bekommst du für jede neue Einreichung eine E-Mail mit direktem Link.'],
        ], true, '', 'al');

        tsvp_hilfe_abschnitt('Abrechnungen prüfen und freigeben', [
            ['Öffnen', 'In der Liste „Zu prüfen“ oder unter <strong>Abrechnungen</strong> die Abrechnung antippen.'],
            ['Prüfen', 'Trainingstage, Zeiten, Stundensatz/Lizenz und Fahrtkosten kontrollieren.'],
            ['Freigeben', 'Unten im Feld <strong>„Prüfen“</strong> unterschreiben und <strong>„Freigeben“</strong>. Der Vorstand wird informiert und überweist.'],
            ['Ablehnen', 'Bei Fehlern einen Kommentar schreiben und <strong>„Ablehnen“</strong>. Die Person bekommt den Kommentar per E-Mail und kann neu einreichen.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Archiv „altes System“', [
            ['Wo?', 'Die Einreichungen deiner Abteilung aus den bisherigen Online-Formularen stehen direkt mit in <strong>Übungsleiter-Abrechnungen</strong>, <strong>Auszahlungsanträge</strong> und <strong>Kursabrechnungen</strong> – erkennbar am grauen Schild <strong>„altes System“</strong>. Mit dem Filter „Herkunft“ zeigst du nur Portal oder nur altes System.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Auszahlungsanträge befürworten', [
            ['Öffnen', 'Anträge mit Status <strong>„Bei Abteilungsleitung“</strong> warten auf dich.'],
            ['Belege prüfen', 'Positionen und angehängte Belegdateien ansehen.'],
            ['Befürworten', 'Unterschreiben und <strong>„Befürworten & an Vorstand“</strong> – oder mit Kommentar ablehnen. Der Vorstand genehmigt und überweist.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Kursabrechnungen freigeben', [
            ['Prüfen', 'Teilnehmerzahlen und Beiträge kontrollieren.'],
            ['Freigeben', 'Unterschreiben und <strong>„Freigeben“</strong>. Der Vorstand verbucht die Einnahmen, sobald sie auf dem Vereinskonto sind.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Aufnahmeanträge neuer Mitglieder', [
            ['Anträge finden', 'Unter <strong>„Aufnahmen“</strong> siehst du die Anträge für deine Sportart. Die Kachel <strong>„Ausstehend“</strong> zeigt, was noch auf deine Freigabe wartet.'],
            ['Mehrere PDFs', 'Anträge links ankreuzen und <strong>„PDFs laden“</strong> – mehrere kommen als ZIP-Datei.'],
            ['Prüfen', 'Antrag öffnen und die Angaben kontrollieren.'],
            ['Freigeben', 'Auf <strong>„Antrag freigeben“</strong> tippen. Sind mehrere Sportarten beteiligt, ist der Antrag erst komplett freigegeben, wenn alle zugestimmt haben.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Übungsleitungen deiner Abteilung (Menüpunkt „Übungsleiter“)', [
            ['Übersicht', 'Unter <strong>„Übungsleiter“</strong> siehst du alle Personen deiner Abteilung mit farbigem Status: <strong>grün</strong> in Ordnung, <strong>gelb</strong> bald fällig/offen, <strong>rot</strong> fehlt oder abgelaufen.'],
            ['Person anlegen', '<strong>„+ Person anlegen“</strong>, Name, E-Mail und Rolle eintragen.'],
            ['Lizenzen', 'Unter <strong>„Lizenzen / Qualifikationen“</strong> die Haupt-Lizenz wählen – der Stundensatz wird automatisch eingetragen – und <strong>gültig bis</strong> angeben. Weitere Lizenzen über <strong>„+ weitere Lizenz“</strong>.'],
            ['Führungszeugnis', 'Unter <strong>„Erweitertes Führungszeugnis“</strong> bei „Gesehen“ Ja wählen und das Datum eintragen – gültig bis wird automatisch auf 3 Jahre gesetzt.'],
            ['Bestätigung über die ehrenamtliche Tätigkeit', 'Für die kostenlose Beantragung des erweiterten Führungszeugnisses braucht die Übungsleitung eine Bestätigung über die ehrenamtliche Tätigkeit. Unter <strong>„Persönliche Angaben“</strong> Geburtsdatum und Anschrift eintragen und auf <strong>„Bestätigung über ehrenamtliche Tätigkeit anfordern“</strong> tippen. Der Vorstand bekommt ein ToDo und schickt die Bestätigung von dort per E-Mail. Danach steht bei der Person, wann sie verschickt wurde; das PDF bleibt 14 Tage zum Ansehen hinterlegt und wird dann automatisch gelöscht.'],
            ['Lizenzkopien', 'In der Person unter <strong>„Kopien der Lizenzen“</strong> siehst du je Lizenz, ob eine Kopie vorliegt, und kannst sie öffnen oder selbst hochladen. Lädt eine Übungsleitung selbst eine neue Kopie hoch, bekommst du eine E-Mail – dann bitte das neue „gültig bis“-Datum eintragen.'],
            ['Erinnerungen', 'Läuft eine Lizenz oder das Führungszeugnis ab, bekommt die Person automatisch eine E-Mail – <strong>3 Monate</strong> und <strong>1 Monat</strong> vorher sowie am Ablauftag. Du bekommst jeweils eine Sammel-Mail zur Info. Neuen Nachweis ansehen und das neue Datum eintragen.'],
            ['Zugang', 'Haken bei <strong>„Zugang aktiv“</strong> und <strong>„Einladung (erneut) per E-Mail senden“</strong> – die Person bekommt einen Link für ihr Passwort. In der Liste siehst du, ob sie eingeladen ist und wann sie zuletzt angemeldet war.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Anliegen an den Vorstand', [
            ['Wofür?', 'Statt per E-Mail stellst du Fragen, Anträge (z. B. Anschaffungen) und ToDos an den Vorstand unter <strong>„Anliegen“</strong> – Antworten und Verlauf bleiben an einem Ort.'],
            ['Neues Anliegen', '<strong>„+ Neues Anliegen“</strong>, Art wählen (Frage, Antrag, ToDo, Hallen & Termine, Sonstiges), Betreff und Beschreibung, optional Betrag, „Erledigen bis“ und Anhänge.'],
            ['Wer sieht es?', 'Du entscheidest: nur der Vorstand (und die Leitung deiner Abteilung) – oder zusätzlich <strong>alle Abteilungsleitungen</strong> (sie können lesen, aber nicht antworten).'],
            ['Antworten', 'Alle Vorstandsmitglieder bekommen eine E-Mail. Die Antwort kommt im Portal – du bekommst dazu eine E-Mail. Bei einer <strong>Rückfrage</strong> antwortest du direkt im Anliegen.'],
            ['Überblick', 'Neue Antworten sind mit einem blauen Punkt markiert, die Zahl am Menüpunkt zeigt, wie viele neu sind. Hat sich etwas erledigt: Haken bei <strong>„Mein Anliegen hat sich erledigt“</strong>.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Neue Registrierungen freischalten', [
            ['Benachrichtigung', 'Registriert sich jemand für deine Abteilung, bekommst du eine E-Mail. Die Registrierung steht auch auf der <strong>Startseite unter „Zu prüfen“</strong> und unter <strong>„Übungsleiter“</strong> ganz oben (gelb).'],
            ['Prüfen und ergänzen', 'Person öffnen, Angaben prüfen und <strong>Lizenz</strong> (und ggf. Führungszeugnis) eintragen.'],
            ['Freischalten', 'Auf <strong>„Speichern & freischalten“</strong> tippen. Die Person bekommt eine E-Mail und kann sich sofort mit ihrem selbst gewählten Passwort anmelden.'],
            ['Ablehnen', 'Kennst du die Person nicht oder ist sie falsch zugeordnet: unten <strong>„Registrierung ablehnen“</strong> – der Eintrag wird gelöscht, die Person bekommt eine kurze E-Mail.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Übungsleiter- und Helferverträge', [
            ['Vertrag starten', 'In der Person unter <strong>„Übungsleitervertrag“</strong> → <strong>„Vertrag online abschließen“</strong>. Die Person bekommt einen persönlichen Link per E-Mail, ergänzt ihre Daten und unterschreibt – ohne Portal-Zugang.'],
            ['Für den Verein unterschreiben', 'Danach erscheint der Vertrag bei dir unter <strong>„Zu prüfen“</strong>, und du bekommst eine E-Mail mit persönlichem Link (funktioniert ohne Anmeldung). Öffnen und <strong>„Für den Verein unterschreiben“</strong> – dann ist er gültig.'],
            ['Papiervertrag', 'Liegt schon ein unterschriebener Vertrag vor: <strong>„Unterschriebenen Vertrag hochladen“</strong> (PDF oder Foto).'],
            ['Link verloren?', 'In der Person den Link erneut senden.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Hallen, Sperrungen und Protokolle', [
            ['Hallenplan', 'Unter <strong>„Hallen“</strong> siehst du alle Belegungen und Sperrungen. Darunter stehen alle kommenden Sperrungen mit den betroffenen Gruppen.'],
            ['Erinnerung', '<strong>7 Tage vor einer Sperrung</strong> bekommst du automatisch eine E-Mail mit den betroffenen TSV-Gruppen – Gruppen deiner Abteilung sind gelb markiert – und den weiteren kommenden Sperrungen als Info. Bitte gib das an deine Übungsleitungen weiter.'],
            ['Protokolle', 'Unter <strong>„Protokolle“</strong> findest du die Protokolle der Jahreshauptversammlung und der Vereinsratssitzungen.'],
        ], false, '', 'al');

        tsvp_hilfe_abschnitt('Eigene Abrechnungen und Anträge', [
            ['Einreichen', 'Deine eigenen Abrechnungen und Auszahlungsanträge reichst du genauso ein wie alle anderen.'],
            ['Ohne Prüfung', 'Für <strong>deine eigene Abteilung</strong> sind sie sofort <strong>zur Auszahlung freigegeben</strong> – der Vorstand wird informiert und überweist.'],
            ['Kursabrechnungen', 'Deine eigenen Kursabrechnungen prüft der Vorstand.'],
        ], false, '', 'al');
        ?>
    </section>
    <?php endif; ?>

    <?php if ($ist_v) : ?>
    <section class="tsvp-section">
        <h3>Für den Vorstand</h3>
        <?php
        tsvp_hilfe_abschnitt('Überblick auf der Startseite', [
            ['Zu prüfen', 'Alle offenen Abrechnungen, Auszahlungsanträge (auch solche, die noch bei der Abteilungsleitung liegen), Kursabrechnungen und alle Verträge, die auf die Vereinsunterschrift warten.'],
            ['E-Mails', 'Für neue Vorgänge zur Genehmigung bzw. Auszahlung bekommst du eine E-Mail mit direktem Link.'],
        ], true, '', 'vorstand');

        tsvp_hilfe_abschnitt('Freigeben, genehmigen, auszahlen', [
            ['Abrechnungen', 'Du kannst jede Abrechnung freigeben – unterschreiben und <strong>„Freigeben“</strong>. Nach der Überweisung <strong>„Als ausgezahlt markieren“</strong>.'],
            ['Auszahlungsanträge', 'Unterschreiben und <strong>„Genehmigen“</strong> – auch direkt, wenn die Abteilungsleitung noch nicht befürwortet hat. Nach der Überweisung <strong>„Als ausgezahlt markieren“</strong>.'],
            ['Kursabrechnungen', 'Sind die Einnahmen auf dem Vereinskonto: <strong>„Als verbucht markieren“</strong>.'],
            ['Ablehnen', 'Mit Kommentar <strong>„Ablehnen“</strong> – die Person bekommt den Grund per E-Mail.'],
            ['Eigene Einreichungen', 'Deine eigenen Übungsleiter- und Kursabrechnungen darfst du als Vorstand selbst freigeben und unterschreiben, eigene Auszahlungsanträge selbst genehmigen.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Versendete E-Mails', [
            ['Übersicht', 'Unter <strong>Verwaltung → „Versendete E-Mails“</strong> siehst du jede E-Mail, die das Portal verschickt hat – mit Empfänger, Betreff und ob der Versand geklappt hat. Fehlgeschlagene stehen rot da, die Zahl am Reiter zeigt Fehler der letzten 7 Tage. Gespeichert wird kein Inhalt, Einträge verschwinden nach 90 Tagen.'],
            ['Übungsleiterfreibetrag', 'Unter <strong>Abrechnungen → Gesamt</strong> bzw. <strong>Übungsleiter-Abrechnungen</strong> zeigt „Übungsleiterfreibetrag“ für jede Person, wie viel vom steuerfreien Jahresbetrag (seit 2026: 3.300 €) schon abgerechnet ist – Portal und altes System zusammen, ohne Fahrtkosten. Ab 80 % wird es orange, darüber rot. Wird beim Einreichen die 80-%- oder die 100-%-Grenze überschritten, bekommen Abteilungsleitung und Geschäftsführung eine E-Mail.'],
            ['Wer fehlt noch?', 'Zeigt die Übungsleitungen, die für das Quartal noch nichts eingereicht haben. Eine Woche vor Quartalsende und 10 Tage danach bekommen sie automatisch eine Erinnerungsmail.'],
            ['Mitgliederlisten für Abteilungen', 'Unter <strong>Bestandsdaten → „Mitgliederlisten für die Abteilungen“</strong> wird die hochgeladene MeinVerein-Liste nach „Ebene 1“ aufgeteilt. Jede Abteilungsleitung bekommt per E-Mail nur die Liste ihrer Abteilung als PDF (nach Vorname sortiert, Mitglieder ohne Abteilung am Ende zur Klärung); einzelne Listen kannst du auch selbst herunterladen.'],
            ['Jubiläen & runde Geburtstage', 'Unter <strong>Bestandsdaten</strong> stehen alle Vereinsjubiläen (30, 40, 50, 60 und 70 Jahre, aus dem Eintrittsdatum) und runden Geburtstage ab 40 für dieses oder nächstes Jahr, nach Datum sortiert. Nach Abteilung filtern, als PDF herunterladen oder jeder Abteilungsleitung nur ihre Liste schicken. Die Daten kommen aus der hochgeladenen Mitgliederliste und verschwinden mit ihr.'],
            ['Willkommensseite', 'Abteilungs- und Übungsleitungen sehen beim ersten Login oben auf der Startseite eine kurze Einführung, bis sie „Alles klar, los geht\'s“ tippen. Unter Verwaltung → Personen kannst du dir beide Fassungen ansehen.'],
        ], false, '', 'vorstand');
        tsvp_hilfe_abschnitt('Bescheinigungen', [
            ['Erstellen', 'Menü <strong>„Bescheinigungen“</strong>: eine oder beide Bescheinigungen ankreuzen, unter <strong>„Für“</strong> Nachnamen eintippen und Person auswählen (auch mehrere). Dann <strong>„PDF herunterladen“</strong> oder <strong>„Per E-Mail senden“</strong> – jede Person bekommt ihre eigenen Dokumente, per E-Mail alle in einer Mail. Unter <strong>„Zuletzt erstellt“</strong> lassen sich Bescheinigungen mit dem Ausstellungsdatum erneut herunterladen oder senden und Einträge löschen (auch mehrere über die Kästchen). Mit <strong>„Vorschau“</strong> siehst du alle Bescheinigungen der ausgewählten Personen in einem PDF, ohne dass etwas gespeichert wird.'],
            ['Anpassen', 'Automatisch: Abteilung aus MeinVerein und Beitrag nach Alter. Abweichungen, Anrede oder Word statt PDF unter <strong>„Angaben anpassen“</strong>.'],
            ['Einstellungen', 'Unten unter <strong>„Einstellungen“</strong> die Mitgliederliste aus MeinVerein und einmalig die beiden Word-Vorlagen hochladen. Gespeichert werden nur Name, Geburtstag, Anschrift, Abteilung und E-Mail. Aus Datenschutzgründen wird die Liste nach einem Monat automatisch gelöscht; du bekommst dann ein ToDo, eine neue hochzuladen. Der Verlauf „Zuletzt erstellt“ wird nach einem Jahr gelöscht.'],
            ['Auswertung Mitgliederbestand', 'Aus jeder hochgeladenen Mitgliederliste berechnet das Portal für die Startseite Kennzahlen und Grafiken: Bestand, Kündigungen, Eintritte pro Monat, Altersstruktur und Abteilungen. Gespeichert werden dafür nur Zahlen – die Auswertung bleibt deshalb auch nach dem automatischen Löschen der Liste stehen. Mit <strong>„Grafiken anzeigen“</strong> klappst du die Grafiken auf.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Archiv „altes System“', [
            ['Wo?', 'Die Einträge aus den bisherigen Online-Formularen stehen direkt in <strong>Übungsleiter-Abrechnungen</strong>, <strong>Auszahlungsanträge</strong> und <strong>Kursabrechnungen</strong>, markiert mit „altes System“. Kennzahlen und Grafik zählen Portal und altes System zusammen.'],
            ['Überweisen', 'Einzeln im Eintrag oder mehrere auf einmal: Häkchen setzen und <strong>„Als ausgezahlt markieren“</strong> (Kurse: „Als verbucht markieren“). Die Person bekommt wie bisher eine E-Mail.'],
            ['Wartet auf AL', 'Diese Einreichungen hat die Abteilungsleitung noch nicht freigegeben. Im Eintrag führt <strong>„Prüfen & unterschreiben“</strong> zur Freigabe-Seite.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt("ToDo's des Vorstands", [
            ['Überblick', 'Unter <strong>„ToDo\'s“</strong> stehen die Aufgaben des Vorstands. <strong>Meine</strong> zeigt deine, <strong>Alle offenen</strong> die des ganzen Vorstands. Darunter erscheinen die offenen ToDos, die Abteilungen über „Anliegen“ gestellt haben.'],
            ['Anlegen', '<strong>„+ Neues ToDo“</strong>: Aufgabe, Beschreibung, <strong>zuständig</strong> (Vorstandsmitglied), <strong>Priorität</strong> und <strong>fällig bis</strong>. Die zuständige Person bekommt eine E-Mail.'],
            ['Abhaken', 'Kästchen vor dem ToDo antippen – erledigt. Nochmal antippen öffnet es wieder.'],
            ['Verlauf', 'ToDo öffnen, Zwischenstand als Kommentar schreiben und Status setzen (Offen, In Arbeit, Erledigt). Zuständige Person und Ersteller bekommen eine E-Mail. Über <strong>„Bearbeiten“</strong> änderst du Zuständigkeit, Priorität oder Datum.'],
            ['Erinnerung', '2 Tage vor Fälligkeit und bei Überfälligkeit kommt automatisch eine E-Mail. Die rote Zahl am Menüpunkt zeigt deine bald fälligen bzw. überfälligen ToDos.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Anliegen der Abteilungsleitungen', [
            ['Überblick', 'Unter <strong>„Anliegen“</strong> stehen alle Fragen, Anträge und ToDos der Abteilungsleitungen. Neue Anliegen kommen auch per E-Mail an alle Vorstandsmitglieder und stehen auf der Startseite.'],
            ['Antworten', 'Anliegen öffnen, Nachricht schreiben und den <strong>Status</strong> setzen: In Bearbeitung, Rückfrage an Abteilung, Genehmigt, Abgelehnt oder Erledigt. Die Abteilungsleitung bekommt eine E-Mail.'],
            ['Selbst anlegen', 'Auch der Vorstand kann über <strong>„+ Neues Anliegen“</strong> etwas anlegen – z. B. ein ToDo nur für den Vorstand oder eine Frage an eine Abteilung (dann unter „An Abteilung“ wählen; deren Leitung bekommt eine E-Mail und kann antworten).'],
            ['Interne Notiz', 'Haken bei <strong>„Interne Notiz“</strong> – nur der Vorstand sieht sie, z. B. für Absprachen untereinander.'],
            ['Fristen', 'Ist „Erledigen bis“ überschritten, ist das Anliegen rot als überfällig markiert.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Aufnahmeanträge', [
            ['Bearbeiten', 'Unter <strong>„Aufnahmen“</strong> Status setzen (Neu, In Bearbeitung, Aufgenommen, Abgelehnt), PDF öffnen und Felder für die Mitgliederverwaltung kopieren. Die Kacheln oben filtern die Liste.'],
            ['Erinnern', 'Wartet ein Antrag auf eine Abteilungsleitung, im Antrag <strong>„Abteilungsleitung erneut erinnern“</strong>. Wer keinen Portal-Zugang hat, bekommt einen persönlichen Link, mit dem er nur diesen einen Antrag ohne Anmeldung freigeben kann (30 Tage gültig, nur einmal nutzbar).'],
            ['Für MeinVerein', 'Aufgenommene Anträge ankreuzen und <strong>„⇩ Für MeinVerein“</strong>: Das ergibt eine Excel-Datei im Format der MeinVerein-Importvorlage (bei Eltern/Kind eine Zeile für Elternteil und Kind). In MeinVerein unter <strong>Listen → Mitglieder &amp; Kontakte → + Hinzufügen → Mitglieder importieren</strong> hochladen.'],
            ['Mehrere auf einmal', 'Anträge links ankreuzen, dann <strong>„Als aufgenommen markieren“</strong>, <strong>„Als abgelehnt markieren“</strong>, <strong>„PDFs laden“</strong> (mehrere als ZIP, werden als geladen vermerkt) oder <strong>„Löschen“</strong>.'],
            ['Freigabe der Abteilung', 'Du siehst, welche Abteilung schon freigegeben hat. Fehlt eine Freigabe, kannst du <strong>„Als Vorstand freigeben“</strong>.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Abteilungen und Personen', [
            ['Abteilungen', 'Unter <strong>„Abteilungen“</strong> steht jede Abteilung als Kachel mit Leitung, Zahl der Übungsleitungen und offenen Punkten. Antippen öffnet die Liste aller Übungsleitungen mit Vertrag, Führungszeugnis, Lizenz, Nutzungsbedingungen und Zugang. Dort auch: <strong>„+ Übungsleitung“</strong> und <strong>„Umbenennen“</strong>. Neue Abteilung: Kachel <strong>„+ Abteilung anlegen“</strong>.'],
            ['Personen', '<strong>Verwaltung → Personen</strong>: anlegen, Rolle wählen (Übungsleitung, Abteilungsleitung, Abteilungsleitung & Übungsleitung, Vorstand mit Funktion), Lizenzen, Führungszeugnis und Zugang pflegen. Sortieren und filtern über die Leiste oben.'],
            ['Verträge', 'Gibt es in einer Abteilung keine Leitung, unterschreibst du Verträge für den Verein.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Neue Registrierungen freischalten', [
            ['Wer schaltet frei?', 'Übungsleitungen können sich selbst registrieren. Freischalten darf die Abteilungsleitung der gewählten Abteilung – und immer der Vorstand. Gibt es keine Abteilungsleitung, bekommt der Vorstand die E-Mail.'],
            ['Wo?', 'Startseite unter <strong>„Zu prüfen“</strong> oder <strong>Verwaltung</strong> – Kachel <strong>„Registrierungen offen“</strong>.'],
            ['Freischalten', 'Person öffnen, Lizenz ergänzen, <strong>„Speichern & freischalten“</strong>. Oder unten <strong>„Registrierung ablehnen“</strong>.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Einstellungen in der Verwaltung', [
            ['Lizenzen', 'Individuelle Lizenzen mit eigenem Stundensatz anlegen – auf Wunsch nur für eine Abteilung und eine bestimmte Person sichtbar.'],
            ['Nutzungsbedingungen', 'Text ändern. Mit einer neuen Version müssen alle beim nächsten Anmelden erneut zustimmen.'],
            ['E-Mail', 'Absendername und -adresse der Portal-Mails und die Kontaktadresse festlegen.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Hallenplan pflegen', [
            ['Bearbeiten', 'Unter <strong>„Hallen“</strong> oben rechts im Plan auf <strong>„Bearbeiten“</strong>. Auf einen Eintrag klicken zum Ändern, auf eine freie Stelle für eine neue Belegung.'],
            ['Sperrliste importieren', 'Im Bearbeiten-Modus <strong>„Sperrliste importieren“</strong> und die PDF der Gemeinde wählen. Die gefundenen Sperrungen prüfen und übernehmen.'],
            ['Erinnerungen', 'Die Abteilungsleitungen bekommen 7 Tage vor jeder Sperrung automatisch eine E-Mail. Über <strong>„Erinnerungen an die Abteilungsleitungen“</strong> kannst du zusätzlich einmalig alle anschreiben.'],
            ['Auswertung', 'Im Bearbeiten-Modus zeigt <strong>„Auswertung“</strong>, wie viele Stunden je Gruppe belegt sind und was durch Sperrungen ausfällt.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Protokolle', [
            ['Hochladen', 'Unter <strong>„Protokolle“</strong> → <strong>„+ Protokoll hochladen“</strong>, Titel eintragen, Kategorie (Jahreshauptversammlung, Vereinsratssitzung oder Vorstandssitzung) wählen und die Datei anhängen.'],
            ['Protokoll schreiben', 'Vorstand: Unter <strong>„Protokolle“</strong> → <strong>„+ Neues Protokoll“</strong> Art, Datum und Ort eintragen, Anwesenheit abhaken, Tagesordnungspunkte mit Notizen, <strong>Beschlüssen</strong> (einstimmig oder Ja/Nein/Enthaltung) und <strong>Aufgaben</strong> (mit Frist) erfassen. Unter <strong>„Unterschriften“</strong> können Sitzungsleitung und Protokollführung mit Finger oder Maus unterschreiben (oder ein Foto hochladen) – die Unterschriften stehen dann im PDF. Zwischendurch <strong>„Entwurf speichern“</strong>, mit <strong>„Vorschau“</strong> das PDF ansehen.'],
            ['Abschließen', 'Beim <strong>„Abschließen“</strong> entsteht das PDF im Briefbogen und landet unter „Protokolle“ – Vorstandssitzungen sieht nur der Vorstand. Beim Abschließen werden keine E-Mails verschickt und keine ToDos angelegt. Das PDF an die Anwesenden schickst du im abgeschlossenen Protokoll, wann du willst. Mit hinterlegtem Geschäftspapier gibt es das Protokoll auch als Word-Datei.'],
            ['Abteilungsleitungen informieren', 'Mit dem Haken <strong>„Alle Abteilungsleitungen per E-Mail informieren“</strong> (vorausgewählt) bekommen alle Abteilungsleitungen eine kurze E-Mail mit Link zum neuen Protokoll. Die Datei selbst bleibt geschützt im Portal.'],
            ['Sichtbar für', 'Vorstand und Abteilungsleitungen – Übungsleitungen sehen keine Protokolle.'],
        ], false, '', 'vorstand');

        tsvp_hilfe_abschnitt('Als Person anmelden', [
            ['Wechseln', 'Unter <strong>„Verwaltung“</strong> die Person öffnen und oben rechts <strong>„Als … anmelden“</strong> – du siehst das Portal wie diese Person und kannst alles tun, was sie kann.'],
            ['Protokoll', 'Jede Aktion wird mit deinem Namen festgehalten. Bei der Person in der Verwaltung steht unter „Im Namen von … erledigt“, was wann von wem getan wurde.'],
            ['Zurück', 'Über den gelben Balken oben: <strong>„← Zurück zur Vorstandsansicht“</strong>.'],
        ], false, '', 'vorstand');
        ?>
    </section>
    <?php endif; ?>
    <?php
}
