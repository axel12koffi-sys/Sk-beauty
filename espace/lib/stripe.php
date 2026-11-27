<?php
/* SK Beauty — appels à l'API Stripe (sans librairie, via cURL) */
declare(strict_types=1);

function stripe_request(string $method, string $path, array $params = []): array
{
    $url = rtrim((string) cfg('stripe_api_base'), '/') . $path;
    $ch = curl_init();
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => cfg('stripe_secret_key') . ':',
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20'],
    ];
    if ($method === 'GET') {
        $opts[CURLOPT_URL] = $url . ($params ? '?' . http_build_query($params) : '');
    } else {
        $opts[CURLOPT_URL] = $url;
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        throw new RuntimeException('Stripe injoignable : ' . $err);
    }
    $data = json_decode((string) $raw, true);
    if ($code >= 400 || !is_array($data)) {
        $msg = is_array($data) ? ($data['error']['message'] ?? 'erreur inconnue') : 'réponse invalide';
        throw new RuntimeException('Stripe : ' . $msg);
    }
    return $data;
}

/** Crée une session Stripe Checkout pour l'acompte d'un rendez-vous et renvoie son URL. */
function stripe_checkout_for(array $a): string
{
    $hold = max(30, setting_int('hold_minutes'));
    $session = stripe_request('POST', '/v1/checkout/sessions', [
        'mode' => 'payment',
        'payment_method_types' => ['card'],
        'locale' => 'fr-CA',
        'customer_email' => $a['email'],
        'client_reference_id' => (string) $a['id'],
        'metadata' => ['appointment_id' => (string) $a['id'], 'ref' => $a['ref']],
        'payment_intent_data' => ['metadata' => ['appointment_id' => (string) $a['id'], 'ref' => $a['ref']]],
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'cad',
                'unit_amount' => (int) $a['deposit_cents'],
                'product_data' => [
                    'name' => 'Acompte — ' . $a['service_name'],
                    'description' => 'Rendez-vous ' . $a['ref'] . ' · ' . fr_date($a['starts_at']),
                ],
            ],
        ]],
        'success_url' => url('/espace/paiement.php?r=ok&session_id={CHECKOUT_SESSION_ID}'),
        'cancel_url' => url('/espace/paiement.php?r=annule&id=' . $a['id']),
        'expires_at' => time() + ($hold + 1) * 60,
    ]);
    q('UPDATE appointments SET stripe_session_id = ? WHERE id = ?', [$session['id'], $a['id']]);
    return (string) $session['url'];
}

function stripe_refund(string $paymentIntent): array
{
    return stripe_request('POST', '/v1/refunds', ['payment_intent' => $paymentIntent]);
}

/** Vérifie la signature d'un webhook Stripe. */
function stripe_verify_webhook(string $payload, string $header, string $secret, int $tolerance = 300): bool
{
    $ts = null;
    $sigs = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') {
            $ts = (int) $v;
        } elseif ($k === 'v1') {
            $sigs[] = $v;
        }
    }
    if (!$ts || !$sigs || abs(time() - $ts) > $tolerance) {
        return false;
    }
    $expected = hash_hmac('sha256', $ts . '.' . $payload, $secret);
    foreach ($sigs as $s) {
        if (hash_equals($expected, $s)) {
            return true;
        }
    }
    return false;
}
