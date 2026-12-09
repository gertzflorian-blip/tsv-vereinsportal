<?php
/**
 * Nutzungsbedingungen & Datenschutzhinweise: Bei der ersten Anmeldung (und nach jeder
 * Änderung, die der Vorstand als „neu zustimmen“ markiert) muss jede Person aktiv zustimmen.
 */

if (!defined('ABSPATH')) {
    exit;
}

function tsvp_nutzung_version()
{
    return max(1, (int) get_option('tsvp_nutzung_version', 1));
}

function tsvp_nutzung_text()
{
    $t = (string) get_option('tsvp_nutzung_text', '');
    return trim($t) !== '' ? $t : tsvp_nutzung_standardtext();
}

/** Muss $u (noch) zustimmen? In der Vorschau-Ansicht nie. */
function tsvp_braucht_zustimmung($u)
{
    return $u && empty($u->ansicht) && (int) ($u->zustimmung_version ?? 0) < tsvp_nutzung_version();
}

function tsvp_nutzung_standardtext()
{
    return <<<'TXT'
## Nutzungsbedingungen für das Vereinsportal des TSV Much 1913 e.V.

Das Vereinsportal ist ein interner Bereich für Vorstand, Abteilungsleitungen und Übungsleitungen des TSV Much 1913 e.V. Es dient dazu, Übungsleiterabrechnungen, Auszahlungsanträge, Kursabrechnungen, Übungsleiterverträge und Aufnahmeanträge digital zu bearbeiten und Vereinsdokumente bereitzustellen.

- Dein Zugang ist persönlich. Gib deine Zugangsdaten nicht weiter und melde dich auf fremden Geräten nach der Nutzung ab.
- Gib nur wahrheitsgemäße und vollständige Angaben ein. Mit deiner digitalen Unterschrift bestätigst du die Richtigkeit deiner Angaben – so verbindlich wie mit einer Unterschrift auf Papier.
- Informationen über andere Personen (z. B. Abrechnungen, Bankverbindungen, Aufnahmeanträge, Protokolle), die du im Portal siehst, sind vertraulich. Verwende sie nur für deine Aufgabe im Verein und gib sie nicht an Unbefugte weiter.
- Der Verein kann Zugänge jederzeit sperren, z. B. bei Missbrauch oder wenn deine Tätigkeit im Verein endet.

## Datenschutzhinweise

Verantwortlich ist der TSV Much 1913 e.V., vertreten durch den Vorstand. Kontakt: info@tsv-much.de

**Welche Daten werden gespeichert?** Name, E-Mail-Adresse, Rolle und Abteilung, Lizenz/Qualifikation und Stundensatz, Gültigkeit von Lizenz und erweitertem Führungszeugnis (nur Datum, nicht der Inhalt), Bankverbindung (IBAN), deine Abrechnungen, Anträge und Belege, Verträge sowie deine digitalen Unterschriften. Außerdem technische Daten zur Anmeldung (z. B. Zeitpunkt der letzten Anmeldung).

**Wofür?** Für die Abrechnung und Auszahlung deiner Übungsleitervergütung und Auslagen, für deinen Übungsleitervertrag, für die Prüfung und Freigabe durch Abteilungsleitung und Vorstand sowie für die Benachrichtigung per E-Mail. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO (Durchführung deiner Tätigkeit bzw. Vereinbarung mit dem Verein) und Art. 6 Abs. 1 lit. c DSGVO (steuer- und handelsrechtliche Aufbewahrungspflichten).

**Wer sieht deine Daten?** Deine Abteilungsleitung (für deine Abteilung) und der Vorstand. Eine Weitergabe an Dritte erfolgt nur, wenn das gesetzlich vorgeschrieben ist (z. B. gegenüber dem Finanzamt). Das Portal läuft auf der Homepage des Vereins bei dessen Webhoster.

**Wie lange?** Abrechnungen und Belege werden entsprechend den gesetzlichen Aufbewahrungsfristen (in der Regel 10 Jahre) gespeichert. Daten zum Führungszeugnis werden nach Ende deiner Tätigkeit gelöscht. Dein Zugang wird nach Ende deiner Tätigkeit deaktiviert.

**Deine Rechte:** Du hast das Recht auf Auskunft, Berichtigung, Löschung (soweit keine Aufbewahrungspflicht besteht), Einschränkung der Verarbeitung und Widerspruch sowie das Recht auf Beschwerde bei einer Datenschutz-Aufsichtsbehörde. Wende dich dafür an info@tsv-much.de.
TXT;
}

/** Einfaches Format: „## “ = Überschrift, „- “ = Aufzählung, **fett**, Leerzeile = neuer Absatz. */
function tsvp_nutzung_html($text)
{
    $out    = '';
    $liste  = false;
    $fett   = function ($s) {
        return preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc_html($s));
    };
    foreach (preg_split("/\r?\n/", (string) $text) as $zeile) {
        $z = trim($zeile);
        if (strpos($z, '- ') === 0) {
            if (!$liste) {
                $out  .= '<ul>';
                $liste = true;
            }
            $out .= '<li>' . $fett(substr($z, 2)) . '</li>';
            continue;
        }
        if ($liste) {
            $out  .= '</ul>';
            $liste = false;
        }
        if ($z === '') {
            continue;
        }
        if (strpos($z, '## ') === 0) {
            $out .= '<h3>' . esc_html(substr($z, 3)) . '</h3>';
        } else {
            $out .= '<p>' . $fett($z) . '</p>';
        }
    }
    return $out . ($liste ? '</ul>' : '');
}

/* ------------------------------------------------------------------ */
/* Zustimmung                                                          */
/* ------------------------------------------------------------------ */

function tsvp_view_zustimmung($u)
{
    $erneut = (int) ($u->zustimmung_version ?? 0) > 0;
    $abmelden = tsvp_via_wordpress()
        ? esc_url(wp_logout_url(tsvp_page_url(['tsvp_msg' => 'abgemeldet'])))
        : tsvp_link(['tsvp_logout' => 1, 'n' => tsvp_nonce('logout')]);
    ?>
    <div class="tsvp-zustimmung">
        <div class="tsvp-auth__brand"><img class="tsvp-logo" src="<?php echo esc_url(TSVP_URL . 'assets/logo.png'); ?>" alt="TSV Much" width="47" height="64"><div><strong>Vereinsportal</strong><span><?php echo esc_html(get_bloginfo('name')); ?></span></div></div>
        <?php tsvp_notice(); ?>
        <div class="tsvp-card">
            <h2><?php echo $erneut ? 'Die Nutzungsbedingungen wurden geändert' : 'Willkommen, ' . esc_html(strtok($u->name, ' ')) . '!'; ?></h2>
            <p class="tsvp-muted"><?php echo $erneut
                ? 'Bitte lies die aktualisierten Bedingungen und stimme erneut zu, um das Portal weiter zu nutzen.'
                : 'Bevor du das Vereinsportal nutzt, lies bitte die Nutzungsbedingungen und Datenschutzhinweise und stimme ihnen zu.'; ?></p>
            <div class="tsvp-nutzungstext"><?php echo tsvp_nutzung_html(tsvp_nutzung_text()); ?></div>
            <form method="post" class="tsvp-form">
                <?php tsvp_form_fields('zustimmung'); ?>
                <input type="hidden" name="version" value="<?php echo (int) tsvp_nutzung_version(); ?>">
                <label class="tsvp-check"><input type="checkbox" name="nutzung" value="1" required> Ich habe die Nutzungsbedingungen gelesen und stimme ihnen zu.</label>
                <label class="tsvp-check"><input type="checkbox" name="datenschutz" value="1" required> Ich habe die Datenschutzhinweise gelesen und bin damit einverstanden, dass meine Daten wie beschrieben im Vereinsportal gespeichert und verarbeitet werden.</label>
                <div class="tsvp-actions">
                    <button class="tsvp-btn tsvp-btn--primary">Zustimmen und weiter</button>
                    <a class="tsvp-btn tsvp-btn--ghost" href="<?php echo $abmelden; ?>">Nicht zustimmen und abmelden</a>
                </div>
            </form>
        </div>
    </div>
    <?php
}

function tsvp_action_zustimmung($u)
{
    global $wpdb;
    if (!tsvp_post('nutzung') || !tsvp_post('datenschutz')) {
        tsvp_redirect(['tsvp_msg' => 'zustimmung_fehlt']);
    }
    $wpdb->update(tsvp_t('benutzer'), [
        'zustimmung_version' => min(tsvp_nutzung_version(), max(1, absint(tsvp_post('version')))),
        'zustimmung_am'      => tsvp_now(),
    ], ['id' => $u->id]);
    tsvp_redirect(['tsvp_msg' => 'zustimmung_ok']);
}

/* ------------------------------------------------------------------ */
/* Verwaltung (Vorstand): Text bearbeiten, Übersicht der Zustimmungen   */
/* ------------------------------------------------------------------ */

function tsvp_action_nutzung_speichern($u)
{
    if (!tsvp_is_vorstand($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $text = sanitize_textarea_field(tsvp_post('text'));
    update_option('tsvp_nutzung_text', trim($text) === trim(tsvp_nutzung_standardtext()) ? '' : $text, false);
    if (tsvp_post('neu_zustimmen')) {
        update_option('tsvp_nutzung_version', tsvp_nutzung_version() + 1, false);
    }
    tsvp_redirect(['bereich' => 'verwaltung', 'tab' => 'nutzung', 'tsvp_msg' => 'gespeichert']);
}

function tsvp_view_nutzung_verwaltung($u)
{
    global $wpdb;
    $version = tsvp_nutzung_version();
    $leute   = (array) $wpdb->get_results('SELECT * FROM ' . tsvp_t('benutzer') . ' WHERE aktiv = 1 ORDER BY name');
    $offen   = array_filter($leute, function ($p) use ($version) {
        return (int) $p->zustimmung_version < $version;
    });
    ?>
    <div class="tsvp-card">
        <h3 class="tsvp-sec">Zustimmungen (Version <?php echo (int) $version; ?>)</h3>
        <p class="tsvp-muted"><?php echo count($leute) - count($offen); ?> von <?php echo count($leute); ?> aktiven Personen haben zugestimmt.
            Wer noch nicht zugestimmt hat, sieht beim nächsten Anmelden zuerst die Bedingungen.</p>
        <div class="tsvp-tablewrap"><table class="tsvp-table">
            <thead><tr><th>Name</th><th>Rolle</th><th>Zugestimmt</th></tr></thead>
            <tbody>
            <?php foreach ($leute as $p) : $ok = (int) $p->zustimmung_version >= $version; ?>
                <tr>
                    <td><?php echo esc_html($p->name); ?></td>
                    <td><?php echo esc_html(tsvp_rolle_label($p)); ?></td>
                    <td><?php if ($ok) : ?><span class="tsvp-badge tsvp-badge--freigegeben">am <?php echo esc_html(tsvp_datum_utc($p->zustimmung_am, 'd.m.Y H:i')); ?></span>
                        <?php elseif ((int) $p->zustimmung_version > 0) : ?><span class="tsvp-badge tsvp-badge--eingereicht">ältere Version – noch nicht neu zugestimmt</span>
                        <?php else : ?><span class="tsvp-badge tsvp-badge--inaktiv">noch nicht</span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>

    <form method="post" class="tsvp-card tsvp-form">
        <?php tsvp_form_fields('nutzung_speichern'); ?>
        <h3 class="tsvp-sec">Text der Nutzungsbedingungen</h3>
        <p class="tsvp-muted">Format: „## “ am Zeilenanfang = Überschrift, „- “ = Aufzählungspunkt, **Text** = fett, Leerzeile = neuer Absatz.</p>
        <textarea name="text" rows="22" class="tsvp-nutzung-edit"><?php echo esc_textarea(tsvp_nutzung_text()); ?></textarea>
        <label class="tsvp-check"><input type="checkbox" name="neu_zustimmen" value="1"> Wesentliche Änderung – alle müssen beim nächsten Anmelden erneut zustimmen</label>
        <div class="tsvp-actions"><button class="tsvp-btn tsvp-btn--primary">Speichern</button></div>
    </form>
    <?php
}
