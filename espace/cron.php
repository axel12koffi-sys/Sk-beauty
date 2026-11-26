<?php
/* Tâches planifiées (toutes les 15 minutes) :
 *   - libère les créneaux en attente de paiement expirés
 *   - envoie les rappels avant les rendez-vous
 * cPanel > Tâches cron :  php /home/skbeauty/public_html/espace/cron.php
 * (ou par URL : https://www.skbeautysalon.com/espace/cron.php?key=CRON_KEY) */
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/booking.php';

if (PHP_SAPI !== 'cli') {
    $key = (string) ($_GET['key'] ?? '');
    if (cfg('cron_key') === '' || !hash_equals((string) cfg('cron_key'), $key)) {
        http_response_code(403);
        exit('Interdit');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$hold = max(5, setting_int('hold_minutes'));
$expired = q("UPDATE appointments SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = 'Paiement non effectué (expiré)'
              WHERE status = 'pending_payment' AND created_at < NOW() - INTERVAL " . ($hold + 5) . " MINUTE")->rowCount();

try {
    $expired += q("UPDATE orders SET status = 'cancelled', cancelled_at = NOW() WHERE status = 'pending_payment' AND created_at < NOW() - INTERVAL 70 MINUTE")->rowCount();
} catch (Throwable $e) {
    // tables boutique pas encore créées
}

$hours = max(1, setting_int('reminder_hours'));
$due = q("SELECT id FROM appointments WHERE status = 'confirmed' AND reminder_sent_at IS NULL
          AND starts_at > NOW() AND starts_at <= NOW() + INTERVAL $hours HOUR")->fetchAll();
$sent = 0;
foreach ($due as $row) {
    $a = load_appointment((int) $row['id']);
    if ($a && notify_reminder($a)) {
        q('UPDATE appointments SET reminder_sent_at = NOW() WHERE id = ?', [$a['id']]);
        $sent++;
    }
}
echo date('Y-m-d H:i') . " · paiements expirés : $expired · rappels envoyés : $sent\n";
