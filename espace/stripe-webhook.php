<?php
/* Webhook Stripe : confirme les rendez-vous payés même si la cliente ferme la page.
 * À déclarer dans Stripe > Développeurs > Webhooks :
 *   URL : https://www.skbeautysalon.com/espace/stripe-webhook.php
 *   Événements : checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.expired
 */
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/booking.php';
require __DIR__ . '/lib/shop.php';

$payload = (string) file_get_contents('php://input');
$sig = (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
if (!stripe_verify_webhook($payload, $sig, (string) cfg('stripe_webhook_secret'))) {
    http_response_code(400);
    exit('Signature invalide');
}
$event = json_decode($payload, true);
$obj = $event['data']['object'] ?? [];

// Défense en profondeur : on ne fait pas confiance au contenu du message.
// La session est relue directement chez Stripe avec la clé secrète du site.
$sessionId = is_string($obj['id'] ?? null) ? preg_replace('/[^A-Za-z0-9_]/', '', $obj['id']) : '';
if (!str_starts_with($sessionId, 'cs_')) {
    http_response_code(200);
    exit('ignoré');
}
try {
    $obj = stripe_request('GET', '/v1/checkout/sessions/' . $sessionId);
} catch (Throwable $e) {
    error_log('[SK webhook] session illisible : ' . $e->getMessage());
    http_response_code(500); // Stripe réessaiera plus tard
    exit('Erreur');
}
// L'événement doit correspondre à l'état réel de la session
$type = (string) ($event['type'] ?? '');
if ($type === 'checkout.session.expired' && ($obj['status'] ?? '') !== 'expired') {
    http_response_code(200);
    exit('ignoré');
}

try {
    switch ($event['type'] ?? '') {
        case 'checkout.session.completed':
        case 'checkout.session.async_payment_succeeded':
            if (($obj['metadata']['type'] ?? '') === 'order') {
                confirm_order_from_session($obj);
            } else {
                confirm_from_checkout_session($obj);
            }
            break;
        case 'checkout.session.expired':
            if (($obj['metadata']['type'] ?? '') === 'order') {
                q("UPDATE orders SET status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND status = 'pending_payment'", [(int) ($obj['metadata']['order_id'] ?? 0)]);
                break;
            }
            $id = (int) ($obj['metadata']['appointment_id'] ?? 0);
            if ($id) {
                q("UPDATE appointments SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = 'Paiement non effectué (expiré)' WHERE id = ? AND status = 'pending_payment'", [$id]);
            }
            break;
    }
} catch (Throwable $e) {
    error_log('[SK webhook] ' . $e->getMessage());
    http_response_code(500);
    exit('Erreur');
}
http_response_code(200);
echo 'ok';
