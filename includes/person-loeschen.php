<?php
/**
 * Person löschen (nur Vorstand).
 * Ohne Belege: Datensatz komplett weg. Mit Belegen (Abrechnungen, Anträge, Kurse, Verträge):
 * Zugang und persönliche Daten werden gelöscht, der Name bleibt an den Belegen stehen (Aufbewahrungspflicht).
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Anzahl der Belege, an denen die Person hängt. */
function tsvp_person_belege($id)
{
    global $wpdb;
    $n = 0;
    foreach (['abrechnungen', 'antraege', 'kurse', 'vertraege'] as $t) {
        $n += (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . tsvp_t($t) . ' WHERE benutzer_id = %d', (int) $id));
    }
    return $n;
}

function tsvp_person_loeschen_box($u, $p)
{
    if (!$p || !tsvp_is_vorstand($u) || tsvp_in_ansicht($u) || (int) $p->id === (int) $u->id) {
        return;
    }
    $belege = tsvp_person_belege($p->id);
    $frage = $belege
        ? $p->name . ' löschen? Zugang, E-Mail, Adresse, Geburtsdatum, IBAN, Foto und Lizenzkopien werden gelöscht. Der Name bleibt an ' . $belege . ' Beleg(en) (Abrechnungen, Anträge, Verträge) stehen. Das lässt sich nicht rückgängig machen.'
        : $p->name . ' endgültig löschen? Die Person wird mit allen Angaben entfernt. Das lässt sich nicht rückgängig machen.';
    ?>
    <details class="tsvp-card tsvp-person-loeschen">
        <summary>Person löschen</summary>
        <p class="tsvp-small tsvp-muted"><?php echo $belege
            ? 'An dieser Person hängen ' . (int) $belege . ' Beleg(e). Damit der Verein sie nachweisen kann, bleibt nur der Name daran stehen – alles andere (Zugang, Kontakt- und Adressdaten, IBAN, Foto, Lizenzkopien) wird gelöscht und die Person verschwindet aus allen Listen.'
            : 'Die Person hat keine Abrechnungen, Anträge oder Verträge und wird komplett gelöscht.'; ?>
            Wenn sie nur vorübergehend nicht dabei ist, reicht es, den Haken „Zugang aktiv“ rauszunehmen.</p>
        <form method="post">
            <?php tsvp_form_fields('person_loeschen'); ?><input type="hidden" name="id" value="<?php echo (int) $p->id; ?>">
            <button class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm tsvp-btn--dangertext" data-confirm="<?php echo esc_attr($frage); ?>"><?php echo $belege ? 'Persönliche Daten löschen' : 'Endgültig löschen'; ?></button>
        </form>
    </details>
    <?php
}

function tsvp_action_person_loeschen($u)
{
    global $wpdb;
    $id = absint(tsvp_post('id'));
    $p = $id ? tsvp_get_benutzer($id) : null;
    $zurueck = ['bereich' => 'verwaltung', 'tab' => 'personen'];
    if (!$p || !tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    if ((int) $p->id === (int) $u->id) {
        tsvp_redirect($zurueck + ['person' => $id, 'tsvp_msg' => 'selbst']);
    }
    // Dateien der Person
    tsvp_delete_file($p->foto ?? '');
    foreach (tsvp_lizenz_nachweise($p) as $n) {
        tsvp_delete_file($n['datei'] ?? '');
    }
    $wpdb->delete(tsvp_t('sessions'), ['benutzer_id' => $id]);
    $wpdb->delete(tsvp_t('benutzer_funktionen'), ['benutzer_id' => $id]);
    $wpdb->delete(tsvp_t('anliegen_gelesen'), ['benutzer_id' => $id]);
    $wpdb->update(tsvp_t('todos'), ['zustaendig_id' => 0], ['zustaendig_id' => $id]);

    if (tsvp_person_belege($id)) {
        $wpdb->update(tsvp_t('benutzer'), [
            'email' => 'geloescht-' . $id . '@geloescht.invalid', 'pass_hash' => '', 'token_hash' => '', 'token_expires' => null,
            'aktiv' => 0, 'geloescht' => 1, 'wp_user_id' => 0, 'foto' => '', 'lizenz_nachweise' => null,
            'geburtsdatum' => null, 'anrede' => '', 'strasse' => '', 'plz' => '', 'ort' => '', 'iban' => '',
            'fz_gesehen' => 0, 'fz_am' => null, 'fz_bis' => null, 'registrierung' => '', 'reg_notiz' => '',
            'auch_al' => 0, 'auch_ul' => 0, 'rechnet_ab' => 0,
        ], ['id' => $id]);
        $msg = 'person_anonymisiert';
    } else {
        $wpdb->delete(tsvp_t('benutzer'), ['id' => $id]);
        $msg = 'person_geloescht';
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => $msg]);
}
