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
    ]);
}

function tsvp_orga_karte($p, $zeile2 = '', $klein = false, $aufgaben = [])
{
    ?>
    <div class="tsvp-orga__person<?php echo $klein ? ' is-klein' : ''; ?><?php echo $aufgaben ? ' mit-aufgaben' : ''; ?>">
        <?php echo tsvp_avatar($p); ?>
        <span><strong><?php echo esc_html($p->name); ?></strong><?php if ($zeile2 !== '') : ?><small><?php echo esc_html($zeile2); ?></small><?php endif; ?>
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
                    tsvp_orga_karte($p, $funk[$p->funktion] ?? 'Vorstand', false, $aufg[$p->funktion] ?? []);
                }
                if (!$vorstand) {
                    echo '<p class="tsvp-muted">Noch niemand eingetragen.</p>';
                } ?>
            </div>
        </section>
        <div class="tsvp-orga__linie" aria-hidden="true"></div>
        <section class="tsvp-orga__abteilungen">
            <?php foreach ($abts as $a) : ?>
                <div class="tsvp-orga__abt">
                    <h4><?php echo esc_html($a['name']); ?></h4>
                    <div class="tsvp-orga__rolle">Abteilungsleitung</div>
                    <?php if ($a['al']) {
                        foreach ($a['al'] as $p) {
                            tsvp_orga_karte($p);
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
