<?php
/**
 * Kopien der gültigen Lizenzen (je Lizenz einer Person eine Datei).
 * Hochladen dürfen die Person selbst (Mein Konto) sowie Abteilungsleitung / Vorstand (Verwaltung → Person).
 * Gespeichert im geschützten Upload-Ordner, Zuordnung als JSON in benutzer.lizenz_nachweise:
 * { "<lizenz-key>": { "datei": "...", "name": "...", "am": "Y-m-d H:i:s", "von": <benutzer_id>, "bis": "Y-m-d" } }
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_lizenz_nachweise($p)
{
    $n = json_decode((string) ($p->lizenz_nachweise ?? ''), true);
    return is_array($n) ? $n : [];
}

/** Lizenzen einer Person, für die eine Kopie sinnvoll ist (also nicht „Keine Lizenz“ / individueller Satz). */
function tsvp_lizenzen_mit_nachweis($p)
{
    return array_values(array_filter(tsvp_person_lizenzen($p), function ($l) {
        return $l[0] !== '' && !tsvp_lizenz_ohne_nachweis($l[0]);
    }));
}

/** Darf $u die Kopien von $p sehen / hochladen? */
function tsvp_kann_lizenz_nachweis($u, $p)
{
    if (!$u || !$p || tsvp_in_ansicht($u)) {
        return false;
    }
    return (int) $u->id === (int) $p->id || tsvp_kann_person_bearbeiten($u, $p);
}

function tsvp_lizenz_nachweis_url($p, $key)
{
    return esc_url(add_query_arg(['tsvp_datei' => 'lizenz', 'id' => (int) $p->id, 'k' => $key], tsvp_page_url()));
}

/** Download (aus tsvp_handle_download). */
function tsvp_lizenz_nachweis_download($u, $id)
{
    $p   = tsvp_get_benutzer($id);
    $key = isset($_GET['k']) ? sanitize_key(wp_unslash($_GET['k'])) : '';
    $n   = $p ? tsvp_lizenz_nachweise($p) : [];
    $sehen = $p && ((int) $u->id === (int) $p->id || tsvp_kann_person_bearbeiten($u, $p) || tsvp_is_vorstand($u));
    if (!$sehen || !isset($n[$key])) {
        wp_die('Datei nicht gefunden.', 'Vereinsportal', ['response' => 404]);
    }
    $ft = wp_check_filetype($n[$key]['name'], tsvp_erlaubte_mimes());
    return [$n[$key]['datei'], $n[$key]['name'], $ft['type'] ?: 'application/octet-stream'];
}

function tsvp_action_lizenz_nachweis($u)
{
    global $wpdb;
    $p    = tsvp_get_benutzer(absint(tsvp_post('benutzer_id')));
    $key  = sanitize_key(tsvp_post('lizenz'));
    $selbst  = $p && (int) $p->id === (int) $u->id;
    $zurueck = $selbst && tsvp_post('von') === 'konto' ? ['bereich' => 'konto'] : ['bereich' => 'verwaltung', 'person' => $p ? $p->id : 0];
    if (!$p || !tsvp_kann_lizenz_nachweis($u, $p)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $erlaubt = [];
    foreach (tsvp_lizenzen_mit_nachweis($p) as $l) {
        $erlaubt[$l[0]] = $l;
    }
    if (!isset($erlaubt[$key])) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'keine_rechte']);
    }
    $n = tsvp_lizenz_nachweise($p);

    if (tsvp_post('loeschen')) {
        if (isset($n[$key])) {
            tsvp_delete_file($n[$key]['datei']);
            unset($n[$key]);
        }
        $wpdb->update(tsvp_t('benutzer'), ['lizenz_nachweise' => $n ? wp_json_encode($n) : null], ['id' => $p->id]);
        tsvp_redirect($zurueck + ['tsvp_msg' => 'nachweis_geloescht']);
    }

    $datei = tsvp_store_upload($_FILES['nachweis'] ?? null);
    if (!$datei) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'upload']);
    }
    if (isset($n[$key])) {
        tsvp_delete_file($n[$key]['datei']);   // alte Kopie ersetzen
    }
    $n[$key] = ['datei' => $datei['datei'], 'name' => $datei['name'], 'am' => tsvp_now(), 'von' => (int) $u->id, 'bis' => $erlaubt[$key][3]];
    $wpdb->update(tsvp_t('benutzer'), ['lizenz_nachweise' => wp_json_encode($n)], ['id' => $p->id]);

    // Lädt die Person selbst hoch, bekommt die Abteilungsleitung (sonst Vorstand) Bescheid
    if ($selbst) {
        tsvp_mail_pruefer((int) $p->abteilung_id ?: null, $p->id, 'Neue Lizenzkopie von ' . $p->name, [
            'titel'  => 'Neue Lizenzkopie hochgeladen',
            'text'   => [$p->name . ' hat eine Kopie der Lizenz hochgeladen. Bitte prüfe sie und trage bei Bedarf das neue „gültig bis“-Datum ein.'],
            'fakten' => ['Lizenz' => $erlaubt[$key][1], 'Bisher gültig bis' => $erlaubt[$key][3] !== '' ? tsvp_datum($erlaubt[$key][3]) : '–'],
            'button' => ['Person öffnen', tsvp_page_url(['bereich' => 'verwaltung', 'person' => $p->id])],
        ]);
    }
    tsvp_redirect($zurueck + ['tsvp_msg' => 'nachweis_hochgeladen']);
}

/** Abschnitt „Kopien der Lizenzen“ – in der Person (Verwaltung) und unter „Mein Konto“. */
/**
 * $im_formular: Ausgabe innerhalb des Personen-Formulars (direkt unter den Lizenzen). Die Upload-Felder
 * gehören dann über das form-Attribut zu eigenen Formularen, die nach dem Personen-Formular ausgegeben werden.
 */
function tsvp_view_lizenz_nachweise($u, $p, $im_konto = false, $im_formular = false)
{
    if (!$p || !tsvp_kann_lizenz_nachweis($u, $p)) {
        return;
    }
    $lizenzen = tsvp_lizenzen_mit_nachweis($p);
    $klasse = $im_formular ? 'tsvp-lnachweise tsvp-lnachweise--inline' : 'tsvp-card tsvp-lnachweise';
    if (!$lizenzen) {
        if ($im_konto || $im_formular) {
            return;
        }
        ?>
        <section class="<?php echo $klasse; ?>">
            <h3 class="tsvp-sec">Kopien der Lizenzen</h3>
            <p class="tsvp-muted">Für <?php echo esc_html($p->name); ?> ist keine Lizenz hinterlegt, für die eine Kopie nötig ist. Wähle oben eine Lizenz und speichere – dann kannst du hier die Kopie hochladen.</p>
        </section>
        <?php
        return;
    }
    $n = tsvp_lizenz_nachweise($p);
    ?>
    <section class="<?php echo $klasse; ?>">
        <h3 class="tsvp-sec"><?php echo $im_konto ? 'Meine Lizenzen' : 'Kopien der Lizenzen'; ?></h3>
        <p class="tsvp-muted tsvp-small"><?php echo $im_konto
            ? 'Bitte lade eine Kopie (Foto oder PDF) deiner gültigen Lizenz hoch – auch nach jeder Verlängerung. Deine Abteilungsleitung bekommt Bescheid und trägt das neue Datum ein.'
            : 'Kopie der gültigen Lizenz als PDF oder Foto. Neue Lizenz erhalten? Einfach die neue Kopie hochladen – die alte wird ersetzt.'; ?></p>
        <ul class="tsvp-lnachweise__liste">
            <?php foreach ($lizenzen as $l) :
                $k   = $l[0];
                $hat = isset($n[$k]);
                $veraltet = $hat && $l[3] !== '' && ($n[$k]['bis'] ?? '') !== '' && $n[$k]['bis'] !== $l[3]; ?>
                <li class="tsvp-lnachweis">
                    <div class="tsvp-lnachweis__info">
                        <strong><?php echo esc_html($l[1]); ?></strong>
                        <small><?php echo $l[3] !== '' ? 'gültig bis ' . esc_html(tsvp_datum($l[3])) : 'ohne Ablaufdatum'; ?></small>
                        <?php if ($hat) : ?>
                            <span class="tsvp-st tsvp-st--<?php echo $veraltet ? 'gelb' : 'gruen'; ?>"><?php echo $veraltet ? 'Kopie zu altem Datum' : 'Kopie vorhanden'; ?></span>
                            <a class="tsvp-lnachweis__datei" href="<?php echo tsvp_lizenz_nachweis_url($p, $k); ?>" target="_blank" rel="noopener"><?php echo esc_html($n[$k]['name']); ?></a>
                            <small class="tsvp-muted">hochgeladen am <?php echo esc_html(tsvp_datum_utc($n[$k]['am'], 'd.m.Y')); ?></small>
                        <?php else : ?>
                            <span class="tsvp-st tsvp-st--rot">Kopie fehlt</span>
                        <?php endif; ?>
                    </div>
                    <?php
                    // Verstecktes Formular (bei $im_formular nach dem Personen-Formular ausgegeben)
                    $fid = 'tsvp-lnw-' . sanitize_key($k);
                    ob_start(); ?>
                    <form method="post" enctype="multipart/form-data" id="<?php echo esc_attr($fid); ?>"<?php echo $im_formular ? ' hidden' : ' class="tsvp-lnachweis__form"'; ?>>
                        <?php tsvp_form_fields('lizenz_nachweis'); ?>
                        <input type="hidden" name="benutzer_id" value="<?php echo (int) $p->id; ?>">
                        <input type="hidden" name="lizenz" value="<?php echo esc_attr($k); ?>">
                        <?php if ($im_konto) : ?><input type="hidden" name="von" value="konto"><?php endif; ?>
                    <?php $kopf = ob_get_clean();
                    $fa = $im_formular ? ' form="' . esc_attr($fid) . '"' : '';
                    if ($im_formular) {
                        $GLOBALS['tsvp_lnw_forms'] = ($GLOBALS['tsvp_lnw_forms'] ?? '') . $kopf . '</form>';
                        echo '<div class="tsvp-lnachweis__form">';
                    } else {
                        echo $kopf;
                    } ?>
                        <label class="tsvp-btn tsvp-btn--sm<?php echo $hat ? '' : ' tsvp-btn--primary'; ?> tsvp-lnachweis__wahl">
                            <?php echo $hat ? 'Neue Kopie hochladen' : 'Kopie hochladen'; ?>
                            <input type="file" name="nachweis" accept=".pdf,image/*" required data-auto-submit hidden<?php echo $fa; ?>>
                        </label>
                        <?php if ($hat) : ?>
                            <button class="tsvp-linkbtn tsvp-lnachweis__weg" type="submit" name="loeschen" value="1" formnovalidate onclick="return confirm('Kopie wirklich löschen?');"<?php echo $fa; ?>>Löschen</button>
                        <?php endif; ?>
                    <?php echo $im_formular ? '</div>' : '</form>'; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php
}
