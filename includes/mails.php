<?php
/**
 * E-Mails des Vereinsportals: einheitliches, freundliches HTML-Layout
 * (mit Textfassung für Mailprogramme ohne HTML).
 *
 * $inhalt ist entweder ein einfacher Text oder ein Array:
 *   titel     Überschrift in der Mail
 *   name      Vorname/Name für die Anrede („Hallo …,“)
 *   text      Absätze (Array von Strings)
 *   fakten    Übersicht [Bezeichnung => Wert]
 *   kommentar ['von' => Name, 'text' => Kommentar]
 *   button    [Beschriftung, URL]
 *   hinweis   kleiner Text unter dem Button
 *   ton       ok | warn | info  (Farbe des Balkens oben)
 */

if (!defined('ABSPATH')) {
    exit;
}

function tsvp_mail($to, $subject, $inhalt)
{
    if (!is_array($inhalt)) {
        $inhalt = tsvp_mail_aus_text($inhalt);
    }
    $inhalt += ['titel' => $subject];
    $html = tsvp_mail_html($inhalt);
    $text = tsvp_mail_klartext($inhalt);

    $alt = function ($mailer) use ($text) {
        $mailer->AltBody = $text;
    };
    add_action('phpmailer_init', $alt);
    $ok = wp_mail($to, $subject . ' · ' . tsvp_mail_absender(), $html, tsvp_mail_header(), (array) ($inhalt['anhaenge'] ?? []));
    remove_action('phpmailer_init', $alt);
    if (function_exists('tsvp_maillog')) {
        tsvp_maillog($to, $subject, count((array) ($inhalt['anhaenge'] ?? [])), $ok);
    }
    return $ok;
}

/** Absender-Einstellungen (Verwaltung → E-Mail). */
function tsvp_mail_einstellungen()
{
    $e = (array) get_option('tsvp_mail_einstellungen', []);
    return [
        'name'     => isset($e['name']) && $e['name'] !== '' ? $e['name'] : 'TSV Much Vereinsportal',
        'adresse'  => isset($e['adresse']) && is_email($e['adresse']) ? $e['adresse'] : 'noreply@tsv-much.de',
        'antwort'  => isset($e['antwort']) && is_email($e['antwort']) ? $e['antwort'] : '',
        'kontakt'  => isset($e['kontakt']) && is_email($e['kontakt']) ? $e['kontakt'] : 'info@tsv-much.de',
    ];
}

function tsvp_mail_header()
{
    $e = tsvp_mail_einstellungen();
    $name = str_replace(['"', "\r", "\n", '<', '>'], '', $e['name']);
    $h = ['Content-Type: text/html; charset=UTF-8', 'From: "' . $name . '" <' . $e['adresse'] . '>'];
    if ($e['antwort']) {
        $h[] = 'Reply-To: ' . $e['antwort'];
    }
    return $h;
}

function tsvp_mail_absender()
{
    return get_bloginfo('name') ?: 'Vereinsportal';
}

/** Alte Klartext-Mails: Absätze übernehmen, eine Zeile mit Link wird zum Button. */
function tsvp_mail_aus_text($text)
{
    $m = ['text' => []];
    foreach (preg_split("/\n{2,}/", trim((string) $text)) as $absatz) {
        if (preg_match('~^(.*?)(https?://\S+)\s*$~s', $absatz, $t)) {
            $m['button'] = ['Im Portal öffnen', $t[2]];
            $absatz = trim(rtrim(trim($t[1]), ':'));
        }
        if (preg_match('/^Hallo ([^,\n]+),\s*$/u', $absatz, $h)) {
            $m['name'] = $h[1];
            continue;
        }
        if ($absatz !== '') {
            $m['text'][] = $absatz;
        }
    }
    return $m;
}

function tsvp_mail_html($m)
{
    $farben = ['ok' => '#2e8b57', 'warn' => '#c0392b', 'info' => '#2b5ba5'];
    $balken = $farben[$m['ton'] ?? 'info'] ?? $farben['info'];
    $e      = function ($s) { return nl2br(esc_html((string) $s)); };
    $logo   = defined('TSVP_URL') ? TSVP_URL . 'assets/logo.png' : '';
    $verein = tsvp_mail_absender();
    $noreply = tsvp_mail_einstellungen()['antwort'] === '';
    $kontakt = tsvp_mail_einstellungen()['kontakt'];

    ob_start(); ?>
<!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;padding:0;background:#f3f6fb;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f6fb;padding:16px 8px;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1f2a37;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(16,42,84,.08);">
    <tr><td bgcolor="#2b5ba5" style="background:#2b5ba5;background-color:#2b5ba5;padding:16px 20px;">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            <?php if ($logo) : ?><td style="padding-right:12px;"><img src="<?php echo esc_url($logo); ?>" width="33" height="45" alt="TSV Much" style="display:block;width:33px;height:45px;border:0;"></td><?php endif; ?>
            <td style="color:#ffffff;font-size:16px;font-weight:600;"><?php echo esc_html($verein); ?><br><span style="font-size:13px;font-weight:400;opacity:.85;">Vereinsportal</span></td>
        </tr></table>
    </td></tr>
    <tr><td bgcolor="<?php echo $balken; ?>" style="height:4px;background:<?php echo $balken; ?>;background-color:<?php echo $balken; ?>;font-size:0;line-height:0;">&nbsp;</td></tr>
    <tr><td style="padding:24px 20px 8px;">
        <h1 style="margin:0 0 16px;font-size:21px;line-height:1.3;color:#173a6b;"><?php echo esc_html($m['titel']); ?></h1>
        <?php if (!empty($m['name'])) : ?><p style="margin:0 0 12px;font-size:15px;line-height:1.55;">Hallo <?php echo esc_html($m['name']); ?>,</p><?php endif; ?>
        <?php foreach ((array) ($m['text'] ?? []) as $absatz) : ?>
            <p style="margin:0 0 12px;font-size:15px;line-height:1.55;"><?php echo $e($absatz); ?></p>
        <?php endforeach; ?>
        <?php if (!empty($m['fakten'])) : ?>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;background:#f5f8fd;border-radius:10px;">
                <?php foreach ($m['fakten'] as $label => $wert) : if ($wert === '' || $wert === null) { continue; } ?>
                    <tr>
                        <td style="padding:9px 14px;font-size:13px;color:#5b6b7f;width:42%;vertical-align:top;"><?php echo esc_html($label); ?></td>
                        <td style="padding:9px 14px;font-size:14px;font-weight:600;color:#1f2a37;"><?php echo $e($wert); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
        <?php foreach ((array) ($m['bloecke'] ?? []) as $b) : ?>
            <?php if (!empty($b['sperre'])) : ?>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0 6px;border-collapse:separate;">
                    <tr><td bgcolor="#fdecea" style="padding:14px 16px;border-radius:10px;border:2px solid #d93b2b;background:#fdecea;background-color:#fdecea;">
                        <div style="font-size:12px;font-weight:700;letter-spacing:.08em;color:#b02a1c;">⛔ GESPERRT</div>
                        <div style="font-size:19px;line-height:1.3;font-weight:700;color:#1f2a37;margin:3px 0 6px;"><?php echo esc_html($b['sperre']['halle']); ?></div>
                        <div style="font-size:15px;font-weight:600;color:#1f2a37;"><?php echo esc_html($b['sperre']['wann']); ?></div>
                        <?php if (!empty($b['sperre']['grund'])) : ?><div style="font-size:14px;color:#5b6b7f;margin-top:2px;">Grund: <?php echo esc_html($b['sperre']['grund']); ?></div><?php endif; ?>
                    </td></tr>
                </table>
            <?php endif; ?>
            <?php if (!empty($b['titel'])) : ?><h2 style="margin:22px 0 8px;font-size:16px;color:#173a6b;"><?php echo esc_html($b['titel']); ?></h2><?php endif; ?>
            <?php if (!empty($b['text'])) : ?><p style="margin:0 0 8px;font-size:14px;line-height:1.5;color:#5b6b7f;"><?php echo $e($b['text']); ?></p><?php endif; ?>
            <?php if (!empty($b['unter'])) : ?><p style="margin:10px 0 6px;font-size:13px;font-weight:600;color:#1f2a37;"><?php echo esc_html($b['unter']); ?></p><?php endif; ?>
            <?php foreach ((array) ($b['eintraege'] ?? []) as $x) : $h = !empty($x['hervor']); ?>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 8px;border-collapse:separate;">
                    <tr><td bgcolor="<?php echo $h ? '#fff6dc' : '#f5f8fd'; ?>" style="padding:10px 12px;border-radius:8px;border-left:4px solid <?php echo $h ? '#e0a106' : '#c9d6e8'; ?>;background:<?php echo $h ? '#fff6dc' : '#f5f8fd'; ?>;background-color:<?php echo $h ? '#fff6dc' : '#f5f8fd'; ?>;">
                        <div style="font-size:14.5px;font-weight:700;color:#1f2a37;"><?php echo esc_html($x['kopf']); ?>
                            <?php if (!empty($x['zusatz'])) : ?><span style="font-weight:400;color:#5b6b7f;"> · <?php echo esc_html($x['zusatz']); ?></span><?php endif; ?></div>
                        <?php foreach ((array) ($x['zeilen'] ?? []) as $zeile) : ?><div style="font-size:13.5px;line-height:1.5;color:#3a4756;margin-top:2px;"><?php echo $e($zeile); ?></div><?php endforeach; ?>
                    </td></tr>
                </table>
            <?php endforeach; ?>
            <?php if (!empty($b['zeilen'])) : ?>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 10px;border-collapse:collapse;font-size:13.5px;">
                <?php if (!empty($b['kopf'])) : ?><tr><?php foreach ($b['kopf'] as $k) : ?><td style="padding:7px 9px;background:#eef3fa;color:#5b6b7f;font-size:12px;font-weight:600;"><?php echo esc_html($k); ?></td><?php endforeach; ?></tr><?php endif; ?>
                <?php foreach ($b['zeilen'] as $z) : $hervor = !empty($z['_hervor']); unset($z['_hervor']); ?>
                    <tr><?php foreach ($z as $zelle) : ?><td style="padding:7px 9px;border-bottom:1px solid #e6ebf2;vertical-align:top;<?php echo $hervor ? 'background:#fff3d6;font-weight:600;' : ''; ?>"><?php echo $e($zelle); ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
            </table>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!empty($m['kommentar']['text'])) : ?>
            <div style="margin:16px 0;padding:12px 14px;border-left:4px solid #e0a106;background:#fff8e6;border-radius:6px;">
                <div style="font-size:12px;color:#8a6a10;margin-bottom:4px;">Kommentar<?php echo !empty($m['kommentar']['von']) ? ' von ' . esc_html($m['kommentar']['von']) : ''; ?></div>
                <div style="font-size:14px;line-height:1.5;"><?php echo $e($m['kommentar']['text']); ?></div>
            </div>
        <?php endif; ?>
        <?php if (!empty($m['button'])) : ?>
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0 8px;"><tr><td bgcolor="#2b5ba5" style="background:#2b5ba5;background-color:#2b5ba5;border-radius:8px;">
                <a href="<?php echo esc_url($m['button'][1]); ?>" style="display:inline-block;padding:12px 22px;color:#ffffff;font-size:15px;font-weight:600;text-decoration:none;"><?php echo esc_html($m['button'][0]); ?></a>
            </td></tr></table>
        <?php endif; ?>
        <?php if (!empty($m['hinweis'])) : ?>
            <p style="margin:12px 0 0;font-size:13px;line-height:1.5;color:#5b6b7f;"><?php echo $e($m['hinweis']); ?></p>
        <?php endif; ?>
        <p style="margin:22px 0 0;font-size:15px;line-height:1.55;">Sportliche Grüße<br><?php echo esc_html($verein); ?></p>
    </td></tr>
    <tr><td style="padding:16px 20px 22px;">
        <?php if ($noreply) : ?>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 14px;border-collapse:separate;">
            <tr><td bgcolor="#fff4d6" style="padding:12px 14px;border-radius:10px;background:#fff4d6;background-color:#fff4d6;border:1px solid #f0d78c;">
                <div style="font-size:14px;font-weight:700;color:#7a5200;">✉ Bitte nicht auf diese E‑Mail antworten</div>
                <div style="font-size:13px;line-height:1.5;color:#5c4400;margin-top:3px;">Diese Nachricht wurde automatisch verschickt. Antworten an diese Adresse kommen nicht an.
                    Bei Fragen wende dich bitte an deine Abteilungsleitung oder an <a href="mailto:<?php echo esc_attr($kontakt); ?>" style="color:#7a5200;font-weight:600;"><?php echo esc_html($kontakt); ?></a>.</div>
            </td></tr>
        </table>
        <?php endif; ?>
        <p style="margin:0;font-size:12px;line-height:1.5;color:#8a97a8;border-top:1px solid #e6ebf2;padding-top:14px;">
            Diese E-Mail wurde automatisch vom Vereinsportal verschickt.
        </p>
    </td></tr>
</table>
</td></tr></table>
</body></html>
    <?php
    return ob_get_clean();
}

function tsvp_mail_klartext($m)
{
    $t = $m['titel'] . "\n" . str_repeat('=', min(60, mb_strlen($m['titel']))) . "\n\n";
    if (!empty($m['name'])) {
        $t .= "Hallo {$m['name']},\n\n";
    }
    foreach ((array) ($m['text'] ?? []) as $absatz) {
        $t .= $absatz . "\n\n";
    }
    foreach ((array) ($m['fakten'] ?? []) as $label => $wert) {
        if ($wert !== '' && $wert !== null) {
            $t .= $label . ': ' . $wert . "\n";
        }
    }
    if (!empty($m['fakten'])) {
        $t .= "\n";
    }
    foreach ((array) ($m['bloecke'] ?? []) as $b) {
        if (!empty($b['sperre'])) {
            $t .= 'GESPERRT: ' . $b['sperre']['halle'] . "\n" . $b['sperre']['wann'] . "\n" . (!empty($b['sperre']['grund']) ? 'Grund: ' . $b['sperre']['grund'] . "\n" : '');
        }
        if (!empty($b['titel'])) {
            $t .= $b['titel'] . "\n" . str_repeat('-', min(60, mb_strlen($b['titel']))) . "\n";
        }
        if (!empty($b['text'])) {
            $t .= $b['text'] . "\n";
        }
        foreach ((array) ($b['eintraege'] ?? []) as $x) {
            $t .= (!empty($x['hervor']) ? '» ' : '- ') . $x['kopf'] . (!empty($x['zusatz']) ? ' · ' . $x['zusatz'] : '') . "\n";
            foreach ((array) ($x['zeilen'] ?? []) as $zeile) {
                $t .= '  ' . $zeile . "\n";
            }
        }
        foreach ((array) ($b['zeilen'] ?? []) as $z) {
            $h = !empty($z['_hervor']);
            unset($z['_hervor']);
            $t .= ($h ? '» ' : '- ') . implode(' | ', array_filter(array_map('strval', $z), 'strlen')) . "\n";
        }
        $t .= "\n";
    }
    if (!empty($m['kommentar']['text'])) {
        $t .= 'Kommentar' . (!empty($m['kommentar']['von']) ? ' von ' . $m['kommentar']['von'] : '') . ":\n" . $m['kommentar']['text'] . "\n\n";
    }
    if (!empty($m['button'])) {
        $t .= $m['button'][0] . ': ' . $m['button'][1] . "\n\n";
    }
    if (!empty($m['hinweis'])) {
        $t .= $m['hinweis'] . "\n\n";
    }
    $hinweis = tsvp_mail_einstellungen()['antwort'] === ''
        ? "\n\n*** BITTE NICHT AUF DIESE E-MAIL ANTWORTEN ***\nAntworten an diese Adresse kommen nicht an. Bei Fragen: deine Abteilungsleitung oder " . tsvp_mail_einstellungen()['kontakt']
        : '';
    return $t . "Sportliche Grüße\n" . tsvp_mail_absender() . $hinweis . "\n\n—\nAutomatische E-Mail des Vereinsportals" . (empty($m['ohne_link']) ? ': ' . tsvp_page_url() : '.');
}

/* ------------------------------------------------------------------ */
/* Texte für Statusänderungen                                          */
/* ------------------------------------------------------------------ */

/**
 * Mail an die Person, die etwas eingereicht hat, wenn sich der Status ändert.
 * $art: abrechnung | antrag | kurs
 */
function tsvp_mail_status($art, $row, $neu, $u, $kommentar, $link, $fakten)
{
    $was = ['abrechnung' => 'Abrechnung', 'antrag' => 'Auszahlungsantrag', 'kurs' => 'Kursabrechnung'][$art];
    $dein = $art === 'antrag' ? 'Dein' : 'Deine';
    $texte = [
        'freigegeben' => ['ok', "$dein $was wurde freigegeben",
            $art === 'kurs'
                ? 'gute Nachrichten: Deine Kursabrechnung wurde geprüft und freigegeben. Der Vorstand verbucht die Einnahmen.'
                : 'gute Nachrichten: Deine Abrechnung wurde geprüft und freigegeben. Der Vorstand kümmert sich jetzt um die Auszahlung.'],
        'eingereicht' => ['ok', "$dein $was wurde befürwortet",
            'deine Abteilungsleitung hat deinen Antrag geprüft und befürwortet. Er liegt jetzt beim Vorstand zur Genehmigung.'],
        'genehmigt'   => ['ok', "$dein $was wurde genehmigt",
            'gute Nachrichten: Der Vorstand hat deinen Antrag genehmigt. Die Auszahlung folgt in Kürze.'],
        'ausgezahlt'  => ['ok', "$dein $was wurde ausgezahlt",
            'der Betrag wurde überwiesen und sollte in den nächsten Tagen auf deinem Konto sein. Vielen Dank für deinen Einsatz!'],
        'verbucht'    => ['ok', "$dein $was wurde verbucht",
            'die Einnahmen deines Kurses sind verbucht – damit ist alles erledigt. Vielen Dank!'],
        'abgelehnt'   => ['warn', "$dein $was wurde zurückgegeben",
            'leider konnte ' . ($art === 'antrag' ? 'dein Antrag' : 'deine ' . $was) . ' so nicht angenommen werden. Den Grund findest du unten. '
            . 'Du kannst ' . ($art === 'antrag' ? 'ihn' : 'sie') . ' im Portal korrigieren und neu einreichen. Bei Fragen melde dich gern bei ' . $u->name . '.'],
    ];
    list($ton, $titel, $text) = $texte[$neu] ?? ['info', "$dein $was: neuer Status", 'der Status hat sich geändert.'];
    if (trim((string) $kommentar) === '') {
        $text = str_replace('Den Grund findest du unten. ', '', $text);
    }

    tsvp_mail($row->person_email, $titel, [
        'titel'     => $titel,
        'name'      => $row->person,
        'text'      => [$text],
        'fakten'    => $fakten + ['Bearbeitet von' => $u->name],
        'kommentar' => ['von' => $u->name, 'text' => $kommentar],
        'button'    => [$was . ' ansehen', $link],
        'ton'       => $ton,
    ]);
}

/** Eingangsbestätigung an die einreichende Person. */
function tsvp_mail_eingang($u, $titel, $text, $fakten, $link, $knopf)
{
    if (empty($u->email)) {
        return;
    }
    tsvp_mail($u->email, $titel, [
        'titel'   => $titel,
        'name'    => $u->name,
        'text'    => (array) $text,
        'fakten'  => $fakten,
        'button'  => [$knopf, $link],
        'hinweis' => 'Du bekommst automatisch eine E-Mail, sobald sich etwas tut.',
        'ton'     => 'ok',
    ]);
}
