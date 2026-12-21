<?php
/**
 * Aufnahmeanträge: Angaben korrigieren (nur Vorstand).
 * Das unterschriebene PDF bleibt der Originalantrag; jede Änderung wird im Antrag protokolliert.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Bearbeitbare Felder: Bereich → [Schlüssel => [Bezeichnung, Typ]]. */
function tsvp_aufnahme_edit_felder()
{
    $adresse = [
        'vorname'  => ['Vorname', 'text'],
        'name'     => ['Nachname', 'text'],
        'gebDatum' => ['Geburtsdatum', 'date'],
        'gebOrt'   => ['Geburtsort', 'text'],
        'strasse'  => ['Straße', 'text'],
        'plz'      => ['PLZ', 'text'],
        'ort'      => ['Ort', 'text'],
    ];
    return [
        'person' => $adresse + ['email' => ['E-Mail', 'email'], 'telefon' => ['Telefon', 'tel']],
        'kind'   => $adresse,
        'sepa'   => ['inhaber' => ['Kontoinhaber', 'text'], 'bank' => ['Bank', 'text'], 'iban' => ['IBAN', 'text'], 'bic' => ['BIC', 'text']],
    ];
}

function tsvp_aufnahme_edit_bereich_titel($b)
{
    return ['person' => 'Persönliche Daten', 'kind' => 'Kind', 'sepa' => 'SEPA-Lastschrift'][$b] ?? $b;
}

function tsvp_aufnahme_darf_bearbeiten($u)
{
    return tsvp_is_vorstand($u) && !tsvp_in_ansicht($u);
}

/** Hat der Antrag Kinderdaten (wie in der Detailansicht)? */
function tsvp_aufnahme_mit_kind($e)
{
    $k = (array) ($e['daten']['kind'] ?? []);
    return !empty($e['hat_kind']) || trim((string) ($k['vorname'] ?? '') . ($k['name'] ?? '') . ($k['gebDatum'] ?? '')) !== ''
        || in_array('Eltern / Kind Turnen', (array) ($e['sportarten'] ?? []), true);
}

function tsvp_action_aufnahme_bearbeiten($u)
{
    $id = sanitize_text_field(tsvp_post('aid'));
    $e  = tsvp_aufnahme_get($id);
    if (!$e || !tsvp_aufnahme_darf_bearbeiten($u)) {
        tsvp_aufnahme_zurueck($id, 'keine_rechte');
    }
    $neu = [];
    foreach (tsvp_aufnahme_edit_felder() as $bereich => $felder) {
        if ($bereich === 'kind' && !tsvp_aufnahme_mit_kind($e)) {
            continue;
        }
        foreach ($felder as $k => $f) {
            $roh = isset($_POST['f'][$bereich][$k]) ? wp_unslash((string) $_POST['f'][$bereich][$k]) : null;
            if ($roh === null) {
                continue;
            }
            $v = trim(sanitize_text_field($roh));
            if ($f[1] === 'email') {
                $v = sanitize_email($v);
            } elseif ($f[1] === 'date') {
                $v = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
            } elseif ($k === 'iban') {
                $v = strtoupper(preg_replace('/\s+/', '', $v));
                if ($v !== '' && !tsvp_iban_valid($v)) {
                    tsvp_redirect(['bereich' => 'aufnahmen', 'aid' => $id, 'bearbeiten' => 1, 'tsvp_msg' => 'iban']);
                }
            } elseif ($k === 'bic') {
                $v = strtoupper(preg_replace('/\s+/', '', $v));
            } elseif ($k === 'plz') {
                $v = preg_replace('/\s+/', '', $v);
            }
            $neu[$bereich][$k] = $v;
        }
    }
    $mitglied_ab = tsvp_post('mitglied_beginn');
    $mitglied_ab = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $mitglied_ab) ? $mitglied_ab : null;

    $geaendert = [];
    $ok = tsvp_aufnahme_aendern($id, function (&$e) use ($neu, $mitglied_ab, $u, &$geaendert) {
        $alt_name = trim(($e['daten']['person']['vorname'] ?? '') . ' ' . ($e['daten']['person']['name'] ?? ''));
        foreach ($neu as $bereich => $werte) {
            foreach ($werte as $k => $v) {
                $vorher = (string) ($e['daten'][$bereich][$k] ?? '');
                if ($k === 'iban') {
                    $vorher = strtoupper(preg_replace('/\s+/', '', $vorher));
                }
                if ($vorher === $v) {
                    continue;
                }
                $e['daten'][$bereich][$k] = $v;
                $label = tsvp_aufnahme_edit_felder()[$bereich][$k][0];
                $als_text = function ($w) use ($bereich, $k) {
                    return tsvp_aufnahme_edit_felder()[$bereich][$k][1] === 'date' && $w !== '' ? tsvp_aufnahme_datum($w) : $w;
                };
                // Bankdaten nicht im Klartext protokollieren
                $geaendert[] = ['feld' => tsvp_aufnahme_edit_bereich_titel($bereich) . ': ' . $label,
                    'alt' => $k === 'iban' ? ($vorher !== '' ? '…' . substr($vorher, -4) : '') : $als_text($vorher),
                    'neu' => $k === 'iban' ? ($v !== '' ? '…' . substr($v, -4) : '') : $als_text($v)];
            }
        }
        if ($mitglied_ab && $mitglied_ab !== ($e['mitglied_beginn'] ?? '')) {
            $geaendert[] = ['feld' => 'Mitglied ab', 'alt' => tsvp_aufnahme_datum((string) ($e['mitglied_beginn'] ?? '')), 'neu' => tsvp_aufnahme_datum($mitglied_ab)];
            $e['mitglied_beginn'] = $mitglied_ab;
        }
        if (!$geaendert) {
            return;
        }
        // Angezeigter Name und Kontakt folgen den korrigierten Angaben
        $neu_name = trim(($e['daten']['person']['vorname'] ?? '') . ' ' . ($e['daten']['person']['name'] ?? ''));
        if ($neu_name !== '' && (($e['name'] ?? '') === '' || trim((string) $e['name']) === $alt_name)) {
            $e['name'] = $neu_name;
        }
        if (isset($e['email']) && isset($e['daten']['person']['email'])) {
            $e['email'] = $e['daten']['person']['email'];
        }
        if (isset($e['telefon']) && isset($e['daten']['person']['telefon'])) {
            $e['telefon'] = $e['daten']['person']['telefon'];
        }
        $e['bearbeitet'][] = ['am' => date('c'), 'von' => $u->name, 'felder' => $geaendert];
    });
    if (!$ok) {
        tsvp_aufnahme_zurueck($id, 'aufnahme_fehler');
    }
    tsvp_aufnahme_zurueck($id, $geaendert ? 'aufnahme_korrigiert' : 'aufnahme_unveraendert');
}

/** Formular statt der Anzeige (Detailansicht mit ?bearbeiten=1). */
function tsvp_aufnahme_bearbeiten_form($u, $e)
{
    $d = (array) ($e['daten'] ?? []);
    $titel = trim((string) ($e['name'] ?? '')) ?: 'Aufnahmeantrag';
    ?>
    <div class="tsvp-pagehead"><div><h2><?php echo esc_html($titel); ?> bearbeiten</h2>
        <p class="tsvp-muted">Nur falsche Angaben korrigieren. Das unterschriebene PDF bleibt der Originalantrag; jede Änderung wird mit Datum und Namen im Antrag vermerkt.</p></div></div>
    <form method="post" class="tsvp-card tsvp-aufedit">
        <?php tsvp_form_fields('aufnahme_bearbeiten'); ?><input type="hidden" name="aid" value="<?php echo esc_attr($e['id']); ?>">
        <?php foreach (tsvp_aufnahme_edit_felder() as $bereich => $felder) :
            if ($bereich === 'kind' && !tsvp_aufnahme_mit_kind($e)) {
                continue;
            }
            $werte = (array) ($d[$bereich] ?? []); ?>
            <h3 class="tsvp-sec"><?php echo esc_html(tsvp_aufnahme_edit_bereich_titel($bereich)); ?></h3>
            <?php if ($bereich === 'kind') : ?><p class="tsvp-small tsvp-muted">Anschrift leer lassen, wenn sie wie beim Elternteil ist.</p><?php endif; ?>
            <div class="tsvp-aufedit__grid">
                <?php foreach ($felder as $k => $f) :
                    $v = (string) ($werte[$k] ?? '');
                    if ($k === 'iban' && $v !== '') {
                        $v = tsvp_iban_format(strtoupper(preg_replace('/\s+/', '', $v)));
                    }
                    $breit = in_array($k, ['strasse', 'ort', 'email', 'inhaber', 'iban'], true); ?>
                    <label class="tsvp-field<?php echo $breit ? ' is-breit' : ''; ?>"><span><?php echo esc_html($f[0]); ?></span>
                        <input type="<?php echo esc_attr($f[1]); ?>" name="f[<?php echo esc_attr($bereich); ?>][<?php echo esc_attr($k); ?>]" value="<?php echo esc_attr($v); ?>"<?php
                            echo $k === 'iban' ? ' autocomplete="off" spellcheck="false" style="font-variant-numeric: tabular-nums"' : ''; ?><?php
                            echo $k === 'plz' ? ' inputmode="numeric" maxlength="5"' : ''; ?>>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <h3 class="tsvp-sec">Mitgliedschaft</h3>
        <div class="tsvp-aufedit__grid">
            <label class="tsvp-field"><span>Mitglied ab</span><input type="date" name="mitglied_beginn" value="<?php echo esc_attr((string) ($e['mitglied_beginn'] ?? '')); ?>"></label>
        </div>
        <div class="tsvp-actions tsvp-aufedit__aktionen">
            <a class="tsvp-btn tsvp-btn--ghost" href="<?php echo esc_url(tsvp_link(['bereich' => 'aufnahmen', 'aid' => $e['id']])); ?>">Abbrechen</a>
            <button class="tsvp-btn tsvp-btn--primary" type="submit">Änderungen speichern</button>
        </div>
    </form>
    <?php
}

/** Protokoll der Korrekturen unter den Angaben. */
function tsvp_aufnahme_bearbeitet_liste($e)
{
    $log = (array) ($e['bearbeitet'] ?? []);
    if (!$log) {
        return;
    }
    ?>
    <details class="tsvp-aufedit__log">
        <summary>Korrigiert: <?php echo count($log) === 1 ? '1 Änderung' : count($log) . ' Änderungen'; ?> · zuletzt am <?php echo esc_html(tsvp_aufnahme_zeit(end($log)['am'] ?? '')); ?> Uhr von <?php echo esc_html(end($log)['von'] ?? ''); ?></summary>
        <ul>
            <?php foreach (array_reverse($log) as $l) : ?>
                <li><strong><?php echo esc_html(tsvp_aufnahme_zeit($l['am'] ?? '')); ?> · <?php echo esc_html($l['von'] ?? ''); ?></strong>
                    <?php foreach ((array) ($l['felder'] ?? []) as $f) : ?>
                        <div><?php echo esc_html($f['feld']); ?>: <span class="tsvp-muted"><?php echo esc_html($f['alt'] !== '' ? $f['alt'] : '–'); ?></span> → <?php echo esc_html($f['neu'] !== '' ? $f['neu'] : '–'); ?></div>
                    <?php endforeach; ?></li>
            <?php endforeach; ?>
        </ul>
    </details>
    <?php
}
