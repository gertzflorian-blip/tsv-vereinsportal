<?php
/**
 * Profilfotos: Jede Person kann unter „Mein Konto“ ein Foto hochladen (Abteilungsleitung/Vorstand auch in der Person).
 * Das Foto wird quadratisch auf 400 × 400 px zugeschnitten, als JPEG im geschützten Ordner gespeichert
 * und nur angemeldeten Nutzerinnen und Nutzern des Portals ausgeliefert.
 */
if (!defined('ABSPATH')) {
    exit;
}

function tsvp_foto_url($p)
{
    if (empty($p->foto)) {
        return '';
    }
    return esc_url(add_query_arg(['tsvp_datei' => 'foto', 'id' => (int) $p->id, 'v' => substr(md5($p->foto), 0, 8)], tsvp_page_url()));
}

/** Rundes Profilbild oder – ohne Foto – der Anfangsbuchstabe. */
function tsvp_avatar($p, $klasse = '')
{
    $url = tsvp_foto_url($p);
    $cls = 'tsvp-avatar' . ($url ? ' tsvp-avatar--foto' : '') . ($klasse ? ' ' . $klasse : '');
    if ($url) {
        return '<span class="' . esc_attr($cls) . '"><img src="' . $url . '" alt="" loading="lazy" decoding="async"></span>';
    }
    return '<span class="' . esc_attr($cls) . '">' . esc_html(mb_strtoupper(mb_substr((string) $p->name, 0, 1))) . '</span>';
}

function tsvp_kann_foto($u, $p)
{
    if (!$u || !$p || tsvp_in_ansicht($u)) {
        return false;
    }
    return (int) $u->id === (int) $p->id || tsvp_kann_person_bearbeiten($u, $p);
}

/** Auslieferung (aus tsvp_handle_download, vor den no-cache-Headern). */
function tsvp_foto_ausliefern($u, $id)
{
    $p = tsvp_get_benutzer($id);
    if (!$u || !$p || empty($p->foto)) {
        status_header(404);
        exit;
    }
    $path = tsvp_private_dir() . '/' . basename($p->foto);
    if (!is_file($path)) {
        status_header(404);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=2592000');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

function tsvp_action_foto($u)
{
    global $wpdb;
    $p = tsvp_get_benutzer(absint(tsvp_post('benutzer_id')));
    $selbst  = $p && (int) $p->id === (int) $u->id;
    $zurueck = tsvp_post('von') === 'konto' ? ['bereich' => 'konto'] : ['bereich' => 'verwaltung', 'person' => $p ? $p->id : 0];
    if (!tsvp_kann_foto($u, $p)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }

    if (tsvp_post('loeschen')) {
        tsvp_delete_file($p->foto ?? '');
        $wpdb->update(tsvp_t('benutzer'), ['foto' => ''], ['id' => $p->id]);
        tsvp_redirect($zurueck + ['tsvp_msg' => 'foto_geloescht']);
    }

    $f = $_FILES['foto'] ?? null;
    if (empty($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 20 * MB_IN_BYTES) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'foto_fehler']);
    }
    $check = wp_check_filetype_and_ext($f['tmp_name'], $f['name'], ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif']);
    if (empty($check['type'])) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'foto_fehler']);
    }
    if (!function_exists('wp_get_image_editor')) {
        require_once ABSPATH . 'wp-includes/media.php';
    }
    $editor = wp_get_image_editor($f['tmp_name']);
    if (is_wp_error($editor)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'foto_fehler']);
    }
    if (method_exists($editor, 'maybe_exif_rotate')) {
        $editor->maybe_exif_rotate();   // Handyfotos richtig herum drehen
    }
    $editor->resize(400, 400, true);
    $editor->set_quality(85);
    $ziel = bin2hex(random_bytes(16)) . '.jpg';
    $erg  = $editor->save(tsvp_private_dir() . '/' . $ziel, 'image/jpeg');
    if (is_wp_error($erg)) {
        tsvp_redirect($zurueck + ['tsvp_msg' => 'foto_fehler']);
    }
    tsvp_delete_file($p->foto ?? '');
    $wpdb->update(tsvp_t('benutzer'), ['foto' => basename($erg['path'])], ['id' => $p->id]);
    tsvp_redirect($zurueck + ['tsvp_msg' => 'foto_gespeichert']);
}

/** Bereich „Profilfoto“ (Mein Konto bzw. Person in der Verwaltung). */
function tsvp_view_foto($u, $p, $im_konto = false)
{
    if (!tsvp_kann_foto($u, $p)) {
        return;
    }
    $hat = !empty($p->foto);
    ?>
    <section class="tsvp-card tsvp-fotokarte">
        <div class="tsvp-fotokarte__bild"><?php echo tsvp_avatar($p, 'tsvp-avatar--gross'); ?></div>
        <div class="tsvp-fotokarte__text">
            <h3 class="tsvp-sec">Profilfoto</h3>
            <p class="tsvp-muted tsvp-small"><?php echo $im_konto
                ? 'Mit Foto erkennen dich Abteilungsleitung und Vorstand im Portal schneller. Das Foto sehen nur angemeldete Nutzerinnen und Nutzer des Portals.'
                : 'Das Foto sehen nur angemeldete Nutzerinnen und Nutzer des Portals.'; ?></p>
            <form method="post" enctype="multipart/form-data" class="tsvp-fotokarte__form">
                <?php tsvp_form_fields('foto'); ?>
                <input type="hidden" name="benutzer_id" value="<?php echo (int) $p->id; ?>">
                <?php if ($im_konto) : ?><input type="hidden" name="von" value="konto"><?php endif; ?>
                <label class="tsvp-btn tsvp-btn--sm<?php echo $hat ? '' : ' tsvp-btn--primary'; ?> tsvp-lnachweis__wahl">
                    <?php echo $hat ? 'Neues Foto wählen' : 'Foto hochladen'; ?>
                    <input type="file" name="foto" accept="image/*" required data-foto-zuschnitt hidden>
                </label>
                <?php if ($hat) : ?>
                    <button class="tsvp-linkbtn tsvp-lnachweis__weg" name="loeschen" value="1" formnovalidate onclick="return confirm('Foto entfernen?');">Entfernen</button>
                <?php endif; ?>
            </form>
        </div>
    </section>
    <?php
}
