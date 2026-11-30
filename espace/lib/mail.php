<?php
/* SK Beauty — courriels transactionnels */
declare(strict_types=1);

function encode_header_utf8(string $v): string
{
    return '=?UTF-8?B?' . base64_encode(trim(preg_replace('/[\r\n]+/', ' ', $v) ?? '')) . '?=';
}

function send_mail(string $to, string $subject, string $html, ?string $replyTo = null): bool
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    // Version texte : les liens gardent leur adresse (« libellé : https://… »)
    $plain = preg_replace('/<a\s[^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/is', '$2 : $1', $html) ?? $html;
    $plain = preg_replace('/<\/td>\s*<td[^>]*>/i', ' : ', $plain) ?? $plain;
    $text = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/h[1-6]|\/tr|\/li)>/i', "\n", $plain) ?? ''), ENT_QUOTES, 'UTF-8'));
    $text = preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text) ?? '') ?? '';
    $boundary = 'b_' . bin2hex(random_bytes(8));
    $from = (string) cfg('mail_from');

    $headers = 'From: ' . encode_header_utf8((string) cfg('mail_from_name')) . ' <' . $from . ">\r\n";
    if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers .= 'Reply-To: ' . $replyTo . "\r\n";
    }
    $headers .= "MIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$boundary\"\r\n";

    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text))
        . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode(mail_layout($subject, $html)))
        . "--$boundary--\r\n";

    if (cfg('mail_transport') === 'log') {
        $log = (string) cfg('mail_log');
        @file_put_contents($log, json_encode(['to' => $to, 'subject' => $subject, 'text' => $text], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
        return true;
    }
    return @mail($to, encode_header_utf8($subject), $body, $headers, '-f' . $from);
}

function mail_layout(string $title, string $inner): string
{
    $site = e(cfg('base_url'));
    return '<!doctype html><html lang="fr"><body style="margin:0;background:#F7F1EA;font-family:Arial,Helvetica,sans-serif;color:#1E140E">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F7F1EA;padding:24px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border:1px solid #DCCBB5;border-radius:12px">'
        . '<tr><td style="padding:22px 28px;border-bottom:1px solid #EADCC8;font-size:22px;font-weight:800">SK<span style="color:#C4450C">BEAUTY</span></td></tr>'
        . '<tr><td style="padding:28px;font-size:15px;line-height:1.6">' . $inner . '</td></tr>'
        . '<tr><td style="padding:18px 28px;border-top:1px solid #EADCC8;font-size:12px;color:#5E4A3C">SK Beauty · Salon de coiffure afro &amp; naturel · ' . e((string) cfg('salon_phone')) . '<br><a href="' . $site . '" style="color:#8C5A2E">' . $site . '</a></td></tr>'
        . '</table></td></tr></table></body></html>';
}

function mail_button(string $href, string $label): string
{
    return '<p style="margin:24px 0"><a href="' . e($href) . '" style="display:inline-block;background:#8C5A2E;color:#FFFFFF;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:999px">' . e($label) . '</a></p>';
}

function mail_details_table(array $a): string
{
    $rows = [
        'Numéro' => $a['ref'],
        'Prestation' => $a['service_name'],
        'Date' => fr_date($a['starts_at']),
        'Durée estimée' => duration_label((int) ((strtotime($a['ends_at']) - strtotime($a['starts_at'])) / 60)),
        'Coiffeuse' => $a['stylist_name'],
    ];
    $html = '<table cellpadding="6" style="border-collapse:collapse;width:100%;font-size:14px">';
    foreach ($rows as $k => $v) {
        $html .= '<tr><td style="color:#5E4A3C;border-bottom:1px solid #EADCC8;width:40%">' . e($k) . '</td><td style="font-weight:bold;border-bottom:1px solid #EADCC8">' . e((string) $v) . '</td></tr>';
    }
    return $html . '</table>';
}

function google_calendar_link(array $a): string
{
    $fmt = fn($d) => gmdate('Ymd\THis\Z', strtotime($d));
    return 'https://calendar.google.com/calendar/render?' . http_build_query([
        'action' => 'TEMPLATE',
        'text' => 'SK Beauty — ' . $a['service_name'],
        'dates' => $fmt($a['starts_at']) . '/' . $fmt($a['ends_at']),
        'details' => 'Rendez-vous ' . $a['ref'] . ' · ' . url('/espace/rendez-vous.php?id=' . $a['id']),
        'location' => 'SK Beauty, 2 rue Radisson, Gatineau (Mont-Bleu), QC',
    ]);
}

/* ---------- Messages ---------- */

function notify_confirmed(array $a): void
{
    $link = url('/espace/rendez-vous.php?id=' . $a['id']);
    $client = '<h1 style="font-size:22px;margin:0 0 12px">C\'est confirmé, ' . e($a['first_name']) . ' !</h1>'
        . '<p>Votre rendez-vous est réservé. Voici le récapitulatif :</p>' . mail_details_table($a)
        . ($a['paid_at'] ? '<p>Acompte réglé : <strong>' . e(money((int) $a['deposit_cents'])) . '</strong>.</p>' : '')
        . mail_button($link, 'Gérer mon rendez-vous')
        . '<p style="font-size:13px"><a href="' . e(google_calendar_link($a)) . '" style="color:#8C5A2E">Ajouter à mon agenda Google</a></p>'
        . '<p style="font-size:13px;color:#5E4A3C">Vous pouvez reporter ou annuler depuis votre espace jusqu\'à ' . setting_int('cancel_cutoff_hours') . ' h avant le rendez-vous.</p>';
    send_mail((string) $a['email'], 'Rendez-vous confirmé — ' . $a['ref'], $client, (string) cfg('salon_email'));

    $salon = '<h1 style="font-size:20px;margin:0 0 12px">Nouveau rendez-vous</h1>'
        . '<p><strong>' . e($a['first_name'] . ' ' . $a['last_name']) . '</strong> · ' . e($a['phone']) . ' · ' . e((string) $a['email']) . '</p>'
        . mail_details_table($a) . appointment_extra_html($a)
        . mail_button(url('/espace/admin/rdv.php?id=' . $a['id']), 'Voir dans l\'agenda');
    send_mail((string) cfg('salon_email'), 'Nouveau RDV ' . $a['ref'] . ' — ' . $a['service_name'], $salon, (string) $a['email']);
}

function appointment_extra_html(array $a): string
{
    $rows = array_filter([
        'Longueur' => $a['hair_length'], 'Grosseur' => $a['braid_size'], 'Mèches' => $a['hair_supply'],
        'Options' => $a['extras'], 'Précisions' => $a['notes'], 'Photo' => $a['photo_file'] ? 'Oui (voir dans l\'agenda)' : '',
    ], fn($v) => (string) $v !== '');
    if (!$rows) {
        return '';
    }
    $html = '<p style="margin:18px 0 6px;font-weight:bold">Détails demandés</p><ul style="margin:0;padding-left:18px">';
    foreach ($rows as $k => $v) {
        $html .= '<li>' . e($k) . ' : ' . nl2br(e((string) $v)) . '</li>';
    }
    return $html . '</ul>';
}

function notify_cancelled(array $a, bool $byClient, bool $refunded): void
{
    $client = '<h1 style="font-size:22px;margin:0 0 12px">Rendez-vous annulé</h1>'
        . '<p>Bonjour ' . e($a['first_name']) . ', votre rendez-vous <strong>' . e($a['ref']) . '</strong> du ' . e(fr_date($a['starts_at'])) . ' est annulé.</p>'
        . ($refunded ? '<p>Votre acompte de ' . e(money((int) $a['deposit_cents'])) . ' est remboursé sur votre carte (délai bancaire de 5 à 10 jours).</p>' : '')
        . mail_button(url('/espace/reserver.php'), 'Prendre un nouveau rendez-vous');
    send_mail((string) $a['email'], 'Rendez-vous annulé — ' . $a['ref'], $client, (string) cfg('salon_email'));
    if ($byClient) {
        $salon = '<p><strong>' . e($a['first_name'] . ' ' . $a['last_name']) . '</strong> a annulé son rendez-vous.</p>' . mail_details_table($a)
            . '<p>Acompte : ' . ($refunded ? 'remboursé automatiquement' : ($a['paid_at'] ? 'conservé (annulation tardive)' : 'non payé')) . '.</p>';
        send_mail((string) cfg('salon_email'), 'Annulation ' . $a['ref'], $salon);
    }
}

function notify_rescheduled(array $a, string $oldStart, bool $byClient): void
{
    $client = '<h1 style="font-size:22px;margin:0 0 12px">Rendez-vous déplacé</h1>'
        . '<p>Bonjour ' . e($a['first_name']) . ', votre rendez-vous a été déplacé.</p>'
        . '<p style="color:#5E4A3C">Ancienne date : ' . e(fr_date($oldStart)) . '</p>' . mail_details_table($a)
        . mail_button(url('/espace/rendez-vous.php?id=' . $a['id']), 'Voir mon rendez-vous');
    send_mail((string) $a['email'], 'Nouvelle date — ' . $a['ref'], $client, (string) cfg('salon_email'));
    if ($byClient) {
        send_mail((string) cfg('salon_email'), 'Report ' . $a['ref'], '<p><strong>' . e($a['first_name'] . ' ' . $a['last_name']) . '</strong> a déplacé son rendez-vous (avant : ' . e(fr_date($oldStart)) . ').</p>' . mail_details_table($a));
    }
}

function notify_reminder(array $a): bool
{
    $html = '<h1 style="font-size:22px;margin:0 0 12px">À bientôt, ' . e($a['first_name']) . ' !</h1>'
        . '<p>Petit rappel de votre rendez-vous chez SK Beauty :</p>' . mail_details_table($a)
        . '<p>Pensez à venir avec les cheveux démêlés' . ($a['hair_supply'] === "J'apporte mes mèches" ? ' et vos mèches' : '') . '.</p>'
        . mail_button(url('/espace/rendez-vous.php?id=' . $a['id']), 'Voir mon rendez-vous');
    return send_mail((string) $a['email'], 'Rappel : votre rendez-vous ' . fr_date($a['starts_at']), $html, (string) cfg('salon_email'));
}

function notify_welcome(array $u): void
{
    $html = '<h1 style="font-size:22px;margin:0 0 12px">Bienvenue, ' . e($u['first_name']) . ' !</h1>'
        . '<p>Votre espace SK Beauty est prêt. Vous pouvez y réserver, retrouver vos rendez-vous, les reporter ou les annuler.</p>'
        . mail_button(url('/espace/reserver.php'), 'Réserver une coiffure');
    send_mail((string) $u['email'], 'Bienvenue chez SK Beauty', $html);
}

function notify_password_reset(array $u, string $token): void
{
    $link = url('/espace/mot-de-passe.php?token=' . $token);
    $html = '<h1 style="font-size:22px;margin:0 0 12px">Nouveau mot de passe</h1>'
        . '<p>Bonjour ' . e($u['first_name']) . ', cliquez sur le bouton ci-dessous pour choisir un nouveau mot de passe. Le lien est valable 1 heure.</p>'
        . mail_button($link, 'Choisir un nouveau mot de passe')
        . '<p style="font-size:13px;color:#5E4A3C">Si vous n\'avez rien demandé, ignorez ce courriel : votre mot de passe actuel reste valable.</p>';
    send_mail((string) $u['email'], 'Réinitialisation de votre mot de passe', $html);
}

function notify_salon_alert(string $subject, string $html): void
{
    send_mail((string) cfg('salon_email'), $subject, $html);
}
