<?php
/**
 * Organigramm: Vorstand, Abteilungen mit Abteilungsleitung und Übungsleitungen –
 * automatisch aus den Personen im Portal. Sichtbar für alle Angemeldeten, nur Namen, Funktion und Foto.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Personen fürs Organigramm: aktiv, nicht gelöscht, keine Funktionskonten, keine offenen Registrierungen. */
function tsvp_orga_personen()
{
    global $wpdb;
    $rows = (array) $wpdb->get_results('SELECT * FROM ' . tsvp_t('benutzer') . ' WHERE aktiv = 1 AND geloescht = 0 AND funktionskonto = 0 ORDER BY name');
    return array_values(array_filter($rows, function ($p) {
        return !(function_exists('tsvp_ist_registrierung_offen') && tsvp_ist_registrierung_offen($p));
    }));
}

/** Typische Aufgaben je Vorstandsfunktion (kurz). */
function tsvp_orga_aufgaben()
{
    return apply_filters('tsvp_orga_aufgaben', [
        'vorsitz1'          => ['Vertritt den Verein nach außen', 'Leitet Vorstand und Mitgliederversammlung', 'Ansprechpartner für Gemeinde, Verbände und Presse'],
        'vorsitz2'          => ['Vertritt den 1. Vorsitz', 'Unterstützt bei Terminen und Projekten', 'Kümmert sich um übernommene Aufgabenbereiche'],
        'geschaeftsfuehrer' => ['Führt die laufenden Geschäfte', 'Mitglieder, Verträge und Übungsleiter', 'Organisation, Protokolle und Vereinsportal'],
        'schatzmeister'     => ['Verwaltet Finanzen und Konten', 'Beiträge, Auszahlungen und Buchführung', 'Haushaltsplan und Kassenbericht'],
        'geschaeftsstelle'  => ['Erste Anlaufstelle für Mitglieder und Anfragen', 'Mitgliederverwaltung, Post und Ablage', 'Unterstützt die Geschäftsführung im Tagesgeschäft'],
    ]);
}

function tsvp_orga_karte($p, $zeile2 = '', $klein = false, $aufgaben = [], $kontakt = false)
{
    $tel = trim((string) ($p->telefon ?? ''));
    ?>
    <div class="tsvp-orga__person<?php echo $klein ? ' is-klein' : ''; ?><?php echo $aufgaben || $kontakt ? ' mit-aufgaben' : ''; ?>">
        <?php echo tsvp_avatar($p); ?>
        <span><strong><?php echo esc_html($p->name); ?></strong><?php if ($zeile2 !== '') : ?><small><?php echo esc_html($zeile2); ?></small><?php endif; ?>
            <?php if ($kontakt && (is_email($p->email) || $tel !== '')) : ?><span class="tsvp-orga__kontakt">
                <?php if (is_email($p->email)) : ?><a href="mailto:<?php echo esc_attr($p->email); ?>"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg><span class="tsvp-orga__mail"><?php echo esc_html($p->email); ?></span></a><?php endif; ?>
                <?php if ($tel !== '') : ?><a class="tsvp-orga__tel-link" href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $tel)); ?>"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg> <?php echo esc_html($tel); ?></a><span class="tsvp-orga__tel-text"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg> <?php echo esc_html($tel); ?></span><?php endif; ?>
            </span><?php endif; ?>
            <?php if ($aufgaben) : ?><ul class="tsvp-orga__aufgaben"><?php foreach ($aufgaben as $a) : ?><li><?php echo esc_html($a); ?></li><?php endforeach; ?></ul><?php endif; ?></span>
    </div>
    <?php
}

function tsvp_view_organigramm($u)
{
    $leute = tsvp_orga_personen();
    $funk  = tsvp_vorstand_funktionen();
    $reihe = array_flip(array_keys($funk));
    $vorstand = array_values(array_filter($leute, function ($p) { return $p->rolle === 'vorstand'; }));
    usort($vorstand, function ($a, $b) use ($reihe) {
        return [$reihe[$a->funktion] ?? 99, $a->name] <=> [$reihe[$b->funktion] ?? 99, $b->name];
    });
    $abts = [];
    foreach (tsvp_abteilungen() as $aid => $aname) {
        $abts[$aid] = ['name' => $aname, 'al' => [], 'ul' => []];
    }
    foreach ($leute as $p) {
        if ($p->rolle === 'vorstand') {
            continue;
        }
        $haupt = (int) $p->abteilung_id;
        if (isset($abts[$haupt])) {
            if (in_array($p->rolle, ['abteilungsleiter', 'al_ul'], true)) {
                $abts[$haupt]['al'][] = $p;
            }
            if (in_array($p->rolle, ['uebungsleiter', 'al_ul'], true)) {
                $abts[$haupt]['ul'][] = [$p, ''];
            }
        }
        // Übungsleiter auch in weiteren Abteilungen
        foreach ((array) json_decode((string) ($p->abteilungen_weitere ?? ''), true) as $w) {
            $w = (int) $w;
            if ($w !== $haupt && isset($abts[$w])) {
                $abts[$w]['ul'][] = [$p, 'auch ' . ($abts[$haupt]['name'] ?? '')];
            }
        }
    }
    ?>
    <div class="tsvp-pagehead"><div><h2>Organigramm</h2>
        <p class="tsvp-muted">Wer im TSV Much wofür zuständig ist – automatisch aus den Personen im Vereinsportal.</p></div>
        <div class="tsvp-pagehead__actions"><button type="button" class="tsvp-btn tsvp-btn--ghost tsvp-btn--sm" data-print>Drucken / PDF</button></div></div>

    <div class="tsvp-orga">
        <section class="tsvp-orga__vorstand">
            <h3>Vorstand</h3>
            <div class="tsvp-orga__reihe">
                <?php $aufg = tsvp_orga_aufgaben();
                foreach ($vorstand as $p) {
                    tsvp_orga_karte($p, $funk[$p->funktion] ?? 'Vorstand', false, $aufg[$p->funktion] ?? [], true);
                }
                if (!$vorstand) {
                    echo '<p class="tsvp-muted">Noch niemand eingetragen.</p>';
                } ?>
            </div>
        </section>
        <?php tsvp_orga_stab_anzeigen($u, $leute); ?>
        <div class="tsvp-orga__linie" aria-hidden="true"></div>
        <section class="tsvp-orga__abteilungen">
            <?php foreach ($abts as $a) : ?>
                <div class="tsvp-orga__abt">
                    <h4><?php echo esc_html($a['name']); ?></h4>
                    <div class="tsvp-orga__rolle">Abteilungsleitung</div>
                    <?php if ($a['al']) {
                        foreach ($a['al'] as $p) {
                            tsvp_orga_karte($p, '', false, [], true);
                        }
                    } else {
                        echo '<p class="tsvp-muted tsvp-small">nicht besetzt</p>';
                    } ?>
                    <?php if ($a['ul']) : ?>
                        <div class="tsvp-orga__rolle">Übungsleitung</div>
                        <?php foreach ($a['ul'] as $x) {
                            tsvp_orga_karte($x[0], $x[1], true);
                        } ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
    </div>
    <?php
}

/* ------------------------------------------------------------------
 * Stabsstelle Geschäftsstellenleitung (der Geschäftsführung zugeordnet, nicht im Vorstand)
 * ------------------------------------------------------------------ */

function tsvp_orga_stab()
{
    return wp_parse_args((array) get_option('tsvp_orga_stab', []), ['person_id' => 0, 'name' => '', 'email' => '', 'telefon' => '']);
}

function tsvp_orga_stab_anzeigen($u, $leute)
{
    $st = tsvp_orga_stab();
    $p = null;
    foreach ($leute as $x) {
        if ((int) $x->id === (int) $st['person_id']) {
            $p = $x;
        }
    }
    if (!$p && $st['name'] !== '') {
        $p = (object) ['id' => 0, 'name' => $st['name'], 'email' => $st['email'], 'telefon' => $st['telefon'], 'foto' => ''];
    }
    $vorstand = tsvp_is_vorstand($u) && !tsvp_in_ansicht($u);
    if (!$p && !$vorstand) {
        return;
    } ?>
    <div class="tsvp-orga__stabzeile">
        <div class="tsvp-orga__stab">
            <div class="tsvp-orga__rolle">Stabsstelle der Geschäftsführung</div>
            <?php if ($p) {
                tsvp_orga_karte($p, 'Geschäftsstellenleitung', false, tsvp_orga_aufgaben()['geschaeftsstelle'] ?? [], true);
            } else {
                echo '<p class="tsvp-muted tsvp-small">Geschäftsstellenleitung noch nicht eingetragen.</p>';
            } ?>
            <?php if ($vorstand) : ?>
                <details class="tsvp-orga__stabform">
                    <summary>Geschäftsstellenleitung festlegen</summary>
                    <form method="post" class="tsvp-form">
                        <?php tsvp_form_fields('orga_stab_speichern'); ?>
                        <label>Person aus dem Portal<select name="person_id">
                            <option value="0">– keine / nicht im Portal –</option>
                            <?php foreach ($leute as $x) : ?><option value="<?php echo (int) $x->id; ?>"<?php selected((int) $st['person_id'], (int) $x->id); ?>><?php echo esc_html($x->name); ?></option><?php endforeach; ?>
                        </select></label>
                        <p class="tsvp-small tsvp-muted">Hat die Person keinen Zugang zum Portal, stattdessen hier eintragen:</p>
                        <div class="tsvp-grid tsvp-grid--3">
                            <label>Name<input type="text" name="name" value="<?php echo esc_attr($st['name']); ?>"></label>
                            <label>E-Mail<input type="email" name="email" value="<?php echo esc_attr($st['email']); ?>"></label>
                            <label>Telefon / Handy<input type="tel" name="telefon" value="<?php echo esc_attr($st['telefon']); ?>"></label>
                        </div>
                        <button type="submit" class="tsvp-btn tsvp-btn--sm">Speichern</button>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function tsvp_action_orga_stab_speichern($u)
{
    if (!tsvp_is_vorstand($u) || tsvp_in_ansicht($u)) {
        tsvp_redirect(['tsvp_msg' => 'keine_rechte']);
    }
    $mail = sanitize_email(tsvp_post('email'));
    update_option('tsvp_orga_stab', [
        'person_id' => absint(tsvp_post('person_id')),
        'name'      => sanitize_text_field(tsvp_post('name')),
        'email'     => is_email($mail) ? $mail : '',
        'telefon'   => tsvp_telefon_sauber(tsvp_post('telefon')),
    ], false);
    tsvp_redirect(['bereich' => 'organigramm', 'tsvp_msg' => 'gespeichert']);
}
