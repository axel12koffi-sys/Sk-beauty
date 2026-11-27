<?php
/* Retour de Stripe Checkout, et relance du paiement d'un rendez-vous en attente. */
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/booking.php';
require __DIR__ . '/lib/shop.php';

$user = require_login();

// Relancer le paiement (POST depuis la fiche du rendez-vous)
if (is_post()) {
    require_post_csrf();
    $a = load_appointment((int) ($_POST['id'] ?? 0));
    if (!$a || (int) $a['user_id'] !== (int) $user['id']) {
        http_response_code(404);
        exit('Rendez-vous introuvable.');
    }
    $holdOk = strtotime($a['created_at']) > time() - setting_int('hold_minutes') * 60;
    if ($a['status'] !== 'pending_payment' || !$holdOk) {
        flash('error', 'Ce créneau n\'est plus réservé. Choisissez un nouveau créneau.');
        redirect('/espace/reserver.php?service=' . (int) $a['service_id']);
    }
    try {
        redirect(stripe_checkout_for($a));
    } catch (Throwable $e) {
        log_error('paiement/relance', $e);
        flash('error', 'Le paiement n\'a pas pu démarrer. Réessayez dans un instant.');
        redirect('/espace/rendez-vous.php?id=' . $a['id']);
    }
}

$r = $_GET['r'] ?? '';
if ($r === 'ok') {
    $sid = isset($_GET['session_id']) && is_string($_GET['session_id']) ? preg_replace('/[^A-Za-z0-9_]/', '', $_GET['session_id']) : '';
    $a = $sid ? q('SELECT id, user_id FROM appointments WHERE stripe_session_id = ?', [$sid])->fetch() : null;
    $order = (!$a && $sid) ? q('SELECT id, user_id FROM orders WHERE stripe_session_id = ?', [$sid])->fetch() : null;
    if ($order && (int) $order['user_id'] === (int) $user['id']) {
        try {
            if (confirm_order_from_session(stripe_request('GET', '/v1/checkout/sessions/' . $sid))) {
                $_SESSION['cart'] = [];
                unset($_SESSION['cart_rdv']);
                flash('success', 'Merci ! Votre commande est payée. Un courriel de confirmation vous a été envoyé.');
            } else {
                flash('info', 'Paiement en cours de validation. Votre commande sera confirmée dans quelques instants.');
            }
        } catch (Throwable $e) {
            flash('info', 'Paiement en cours de validation. Votre commande sera confirmée dans quelques instants.');
        }
        redirect('/espace/commande.php?id=' . (int) $order['id']);
    }
    if (!$a || (int) $a['user_id'] !== (int) $user['id']) {
        flash('error', 'Paiement introuvable. Si vous avez été débitée, contactez le salon.');
        redirect('/espace/tableau-de-bord.php');
    }
    try {
        $session = stripe_request('GET', '/v1/checkout/sessions/' . $sid);
        if (confirm_from_checkout_session($session)) {
            flash('success', 'Paiement reçu : votre rendez-vous est confirmé ! Un courriel de confirmation vous a été envoyé.');
        } else {
            flash('info', 'Paiement en cours de validation. Votre rendez-vous sera confirmé dans quelques instants.');
        }
    } catch (Throwable $e) {
        flash('info', 'Paiement en cours de validation. Votre rendez-vous sera confirmé dans quelques instants.');
    }
    redirect('/espace/rendez-vous.php?id=' . (int) $a['id']);
}

if ($r === 'annule') {
    $id = get_int('id');
    flash('info', 'Paiement interrompu. Votre créneau reste réservé ' . setting_int('hold_minutes') . ' minutes : vous pouvez reprendre le paiement.');
    redirect('/espace/rendez-vous.php?id=' . $id);
}

redirect('/espace/tableau-de-bord.php');
