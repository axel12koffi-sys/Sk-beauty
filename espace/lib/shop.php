<?php
/* SK Beauty — boutique : panier, commandes, paiement Stripe, courriels */
declare(strict_types=1);

require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/stripe.php';

const ORDER_STATUS = [
    'pending_payment' => 'En attente de paiement',
    'paid' => 'Payée · en préparation',
    'ready' => 'Prête à récupérer',
    'shipped' => 'Expédiée',
    'completed' => 'Terminée',
    'cancelled' => 'Annulée',
];
const FULFILLMENT = [
    'pickup' => 'Retrait au salon',
    'shipping' => 'Livraison par la poste',
    'appointment' => 'À récupérer lors de mon rendez-vous',
];
const PROVINCES = ['QC' => 'Québec', 'ON' => 'Ontario', 'NB' => 'Nouveau-Brunswick', 'NS' => 'Nouvelle-Écosse', 'PE' => 'Île-du-Prince-Édouard',
    'NL' => 'Terre-Neuve-et-Labrador', 'MB' => 'Manitoba', 'SK' => 'Saskatchewan', 'AB' => 'Alberta', 'BC' => 'Colombie-Britannique',
    'YT' => 'Yukon', 'NT' => 'Territoires du Nord-Ouest', 'NU' => 'Nunavut'];

function order_status_badge(string $s): string
{
    $cls = ['pending_payment' => 'warn', 'paid' => 'warn', 'ready' => 'ok', 'shipped' => 'ok', 'completed' => 'muted', 'cancelled' => 'muted'][$s] ?? 'muted';
    return '<span class="badge badge-' . $cls . '">' . e(ORDER_STATUS[$s] ?? $s) . '</span>';
}

function find_product(int $id): ?array
{
    return q('SELECT * FROM products WHERE id = ? AND active = 1', [$id])->fetch() ?: null;
}

function in_stock(array $p, int $qty = 1): bool
{
    return $p['stock'] === null || (int) $p['stock'] >= $qty;
}

/* ---------- Panier (en session) ---------- */
function cart(): array
{
    $c = $_SESSION['cart'] ?? [];
    return is_array($c) ? $c : [];
}

function cart_set(int $productId, int $qty): void
{
    $c = cart();
    if ($qty <= 0) {
        unset($c[$productId]);
    } else {
        $c[$productId] = min(20, $qty);
    }
    $_SESSION['cart'] = $c;
}

function cart_count(): int
{
    return array_sum(cart());
}

/** Lignes du panier avec les produits à jour (ignore les produits retirés). */
function cart_lines(): array
{
    $lines = [];
    foreach (cart() as $pid => $qty) {
        $p = find_product((int) $pid);
        if (!$p) {
            cart_set((int) $pid, 0);
            continue;
        }
        $lines[] = ['product' => $p, 'qty' => (int) $qty, 'total' => (int) $p['price_cents'] * (int) $qty];
    }
    return $lines;
}

function compute_totals(array $lines, string $fulfillment): array
{
    $sub = array_sum(array_column($lines, 'total'));
    $ship = 0;
    if ($fulfillment === 'shipping') {
        $free = setting_int('free_shipping_cents');
        $ship = ($free > 0 && $sub >= $free) ? 0 : setting_int('shipping_cents');
    }
    $taxPct = (float) str_replace(',', '.', setting('tax_percent'));
    $tax = (int) round(($sub + $ship) * $taxPct / 100);
    return ['subtotal' => $sub, 'shipping' => $ship, 'tax' => $tax, 'total' => $sub + $ship + $tax, 'tax_percent' => $taxPct];
}

function upcoming_appointments_for(int $userId): array
{
    return q("SELECT a.id, a.starts_at, s.name AS service_name FROM appointments a JOIN services s ON s.id = a.service_id
              WHERE a.user_id = ? AND a.status = 'confirmed' AND a.starts_at > NOW() ORDER BY a.starts_at", [$userId])->fetchAll();
}

/* ---------- Commandes ---------- */
function load_order(int $id): ?array
{
    $o = q('SELECT o.*, u.first_name, u.last_name, u.email, u.phone FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$id])->fetch();
    if (!$o) {
        return null;
    }
    $o['items'] = q('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetchAll();
    $o['appointment'] = $o['appointment_id'] ? q('SELECT a.id, a.starts_at, a.ref, s.name AS service_name FROM appointments a JOIN services s ON s.id = a.service_id WHERE a.id = ?', [$o['appointment_id']])->fetch() : null;
    return $o;
}

function create_order(array $user, array $lines, string $fulfillment, array $ship, ?int $appointmentId, string $notes): int
{
    if (!$lines) {
        throw new InvalidArgumentException('Votre panier est vide.');
    }
    foreach ($lines as $l) {
        if (!in_stock($l['product'], $l['qty'])) {
            throw new InvalidArgumentException('Stock insuffisant pour « ' . $l['product']['name'] . ' ». Ajustez la quantité.');
        }
    }
    $t = compute_totals($lines, $fulfillment);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('INSERT INTO orders (user_id, fulfillment, appointment_id, ship_name, ship_address, ship_city, ship_province, ship_postal, subtotal_cents, shipping_cents, tax_cents, total_cents, notes)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $user['id'], $fulfillment, $appointmentId,
            $ship['name'] ?? '', $ship['address'] ?? '', $ship['city'] ?? '', $ship['province'] ?? '', $ship['postal'] ?? '',
            $t['subtotal'], $t['shipping'], $t['tax'], $t['total'], mb_substr($notes, 0, 500),
        ]);
        $id = (int) $pdo->lastInsertId();
        foreach ($lines as $l) {
            q('INSERT INTO order_items (order_id, product_id, name, unit_price_cents, qty) VALUES (?,?,?,?,?)',
                [$id, $l['product']['id'], $l['product']['name'], $l['product']['price_cents'], $l['qty']]);
        }
        q('UPDATE orders SET ref = ? WHERE id = ?', [sprintf('CMD-%s-%04d', date('ymd'), $id % 10000), $id]);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function stripe_checkout_for_order(array $o): string
{
    $items = [];
    foreach ($o['items'] as $it) {
        $items[] = ['quantity' => (int) $it['qty'], 'price_data' => ['currency' => 'cad', 'unit_amount' => (int) $it['unit_price_cents'], 'product_data' => ['name' => $it['name']]]];
    }
    if ((int) $o['shipping_cents'] > 0) {
        $items[] = ['quantity' => 1, 'price_data' => ['currency' => 'cad', 'unit_amount' => (int) $o['shipping_cents'], 'product_data' => ['name' => 'Livraison par la poste']]];
    }
    if ((int) $o['tax_cents'] > 0) {
        $items[] = ['quantity' => 1, 'price_data' => ['currency' => 'cad', 'unit_amount' => (int) $o['tax_cents'], 'product_data' => ['name' => 'Taxes']]];
    }
    $session = stripe_request('POST', '/v1/checkout/sessions', [
        'mode' => 'payment',
        'payment_method_types' => ['card'],
        'locale' => 'fr-CA',
        'customer_email' => $o['email'],
        'client_reference_id' => 'order-' . $o['id'],
        'metadata' => ['type' => 'order', 'order_id' => (string) $o['id'], 'ref' => $o['ref']],
        'payment_intent_data' => ['metadata' => ['type' => 'order', 'order_id' => (string) $o['id'], 'ref' => $o['ref']]],
        'line_items' => $items,
        'success_url' => url('/espace/paiement.php?r=ok&session_id={CHECKOUT_SESSION_ID}'),
        'cancel_url' => url('/espace/commande.php?id=' . $o['id'] . '&annule=1'),
        'expires_at' => time() + 60 * 60,
    ]);
    q('UPDATE orders SET stripe_session_id = ? WHERE id = ?', [$session['id'], $o['id']]);
    return (string) $session['url'];
}

/** Marque une commande payée (idempotent) : stock décrémenté, panier vidé, courriels. */
function mark_order_paid(int $id, ?string $paymentIntent): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = q("UPDATE orders SET status = 'paid', paid_at = NOW(), stripe_payment_intent = COALESCE(?, stripe_payment_intent), cancelled_at = NULL
                 WHERE id = ? AND status IN ('pending_payment','cancelled') AND paid_at IS NULL", [$paymentIntent, $id]);
        $changed = $st->rowCount() > 0;
        if ($changed) {
            foreach (q('SELECT product_id, qty FROM order_items WHERE order_id = ?', [$id])->fetchAll() as $it) {
                q('UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ? AND stock IS NOT NULL', [$it['qty'], $it['product_id']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    if ($changed) {
        notify_order_paid(load_order($id));
    }
    return true;
}

function confirm_order_from_session(array $session): bool
{
    $id = (int) ($session['metadata']['order_id'] ?? 0);
    if (!$id || ($session['payment_status'] ?? '') !== 'paid') {
        return false;
    }
    $pi = is_array($session['payment_intent'] ?? null) ? $session['payment_intent']['id'] : ($session['payment_intent'] ?? null);
    return mark_order_paid($id, $pi ? (string) $pi : null);
}

function cancel_order(array $o, bool $refund): bool
{
    $refunded = false;
    if ($refund && $o['paid_at'] && !$o['refunded_at'] && $o['stripe_payment_intent']) {
        stripe_refund((string) $o['stripe_payment_intent']);
        $refunded = true;
    }
    q("UPDATE orders SET status = 'cancelled', cancelled_at = NOW(), refunded_at = IF(?, NOW(), refunded_at) WHERE id = ?", [$refunded ? 1 : 0, $o['id']]);
    if ($o['paid_at']) {
        // remise en stock
        foreach ($o['items'] as $it) {
            q('UPDATE products SET stock = stock + ? WHERE id = ? AND stock IS NOT NULL', [$it['qty'], $it['product_id']]);
        }
        send_mail((string) $o['email'], 'Commande annulée — ' . $o['ref'],
            '<h1 style="font-size:22px;margin:0 0 12px">Commande annulée</h1><p>Bonjour ' . e($o['first_name']) . ', votre commande <strong>' . e($o['ref']) . '</strong> est annulée.</p>'
            . ($refunded ? '<p>Le montant de ' . e(money((int) $o['total_cents'])) . ' est remboursé sur votre carte (5 à 10 jours ouvrables).</p>' : ''), (string) cfg('salon_email'));
    }
    return $refunded;
}

/* ---------- Courriels ---------- */
function order_table_html(array $o): string
{
    $h = '<table cellpadding="6" style="border-collapse:collapse;width:100%;font-size:14px">';
    foreach ($o['items'] as $it) {
        $h .= '<tr><td style="border-bottom:1px solid #EADCC8">' . e($it['name']) . ' × ' . (int) $it['qty'] . '</td><td align="right" style="border-bottom:1px solid #EADCC8">' . e(money((int) $it['unit_price_cents'] * (int) $it['qty'])) . '</td></tr>';
    }
    if ((int) $o['shipping_cents']) {
        $h .= '<tr><td>Livraison</td><td align="right">' . e(money((int) $o['shipping_cents'])) . '</td></tr>';
    }
    if ((int) $o['tax_cents']) {
        $h .= '<tr><td>Taxes</td><td align="right">' . e(money((int) $o['tax_cents'])) . '</td></tr>';
    }
    return $h . '<tr><td><strong>Total payé</strong></td><td align="right"><strong>' . e(money((int) $o['total_cents'])) . '</strong></td></tr></table>';
}

function fulfillment_text(array $o): string
{
    if ($o['fulfillment'] === 'shipping') {
        return 'Livraison à : ' . $o['ship_name'] . ', ' . $o['ship_address'] . ', ' . $o['ship_city'] . ' (' . $o['ship_province'] . ') ' . $o['ship_postal'];
    }
    if ($o['fulfillment'] === 'appointment' && $o['appointment']) {
        return 'À récupérer lors de votre rendez-vous du ' . fr_date($o['appointment']['starts_at']);
    }
    return 'Retrait au salon : nous vous prévenons dès que la commande est prête.';
}

function notify_order_paid(array $o): void
{
    $client = '<h1 style="font-size:22px;margin:0 0 12px">Merci pour votre commande, ' . e($o['first_name']) . ' !</h1>'
        . '<p>Commande <strong>' . e($o['ref']) . '</strong> payée.</p>' . order_table_html($o)
        . '<p>' . e(fulfillment_text($o)) . '</p>'
        . mail_button(url('/espace/commande.php?id=' . $o['id']), 'Suivre ma commande');
    send_mail((string) $o['email'], 'Commande confirmée — ' . $o['ref'], $client, (string) cfg('salon_email'));
    $salon = '<h1 style="font-size:20px;margin:0 0 12px">Nouvelle commande ' . e($o['ref']) . '</h1>'
        . '<p><strong>' . e($o['first_name'] . ' ' . $o['last_name']) . '</strong> · ' . e($o['phone']) . ' · ' . e((string) $o['email']) . '</p>'
        . order_table_html($o) . '<p><strong>' . e(FULFILLMENT[$o['fulfillment']]) . '</strong><br>' . e(fulfillment_text($o)) . '</p>'
        . ($o['notes'] ? '<p>Note : ' . e($o['notes']) . '</p>' : '')
        . mail_button(url('/espace/admin/commandes.php?id=' . $o['id']), 'Préparer la commande');
    send_mail((string) cfg('salon_email'), 'Nouvelle commande ' . $o['ref'] . ' — ' . money((int) $o['total_cents']), $salon, (string) $o['email']);
}

function notify_order_status(array $o): void
{
    if ($o['status'] === 'ready') {
        $msg = $o['fulfillment'] === 'appointment' && $o['appointment']
            ? 'Votre commande est prête : elle vous attend pour votre rendez-vous du ' . fr_date($o['appointment']['starts_at']) . '.'
            : 'Votre commande est prête : vous pouvez passer la récupérer au salon.';
        $subject = 'Commande prête — ' . $o['ref'];
    } elseif ($o['status'] === 'shipped') {
        $msg = 'Votre commande est partie !' . ($o['tracking'] ? ' Numéro de suivi : ' . $o['tracking'] . '.' : '');
        $subject = 'Commande expédiée — ' . $o['ref'];
    } else {
        return;
    }
    send_mail((string) $o['email'], $subject, '<h1 style="font-size:22px;margin:0 0 12px">Bonne nouvelle, ' . e($o['first_name']) . ' !</h1><p>' . e($msg) . '</p>'
        . order_table_html($o) . mail_button(url('/espace/commande.php?id=' . $o['id']), 'Voir ma commande'), (string) cfg('salon_email'));
}
