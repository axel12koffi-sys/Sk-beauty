<?php
require dirname(__DIR__) . '/espace/lib/bootstrap.php';
require dirname(__DIR__) . '/espace/lib/shop.php';
require dirname(__DIR__) . '/espace/lib/layout.php';

$user = require_login();
$lines = cart_lines();
if (!$lines) {
    flash('info', 'Votre panier est vide.');
    redirect('/boutique/');
}
$appts = upcoming_appointments_for((int) $user['id']);
$modes = array_filter([
    'pickup' => setting('allow_pickup') === '1',
    'shipping' => setting('allow_shipping') === '1',
    'appointment' => setting('allow_with_appt') === '1' && $appts,
]);
$v = [
    'fulfillment' => array_key_first($modes) ?: 'pickup',
    'name' => trim($user['first_name'] . ' ' . $user['last_name']), 'address' => '', 'city' => '', 'province' => 'QC', 'postal' => '',
    'appointment_id' => (int) ($_SESSION['cart_rdv'] ?? 0) ?: (int) ($appts[0]['id'] ?? 0), 'notes' => '',
];
if (!empty($_SESSION['cart_rdv']) && isset($modes['appointment'])) {
    $v['fulfillment'] = 'appointment';
}
$errors = [];

if (is_post()) {
    require_post_csrf();
    $v['fulfillment'] = (string) ($_POST['fulfillment'] ?? '');
    foreach (['name' => 120, 'address' => 190, 'city' => 90, 'postal' => 12, 'notes' => 500] as $k => $max) {
        $v[$k] = post_str($k, $max);
    }
    $v['province'] = isset(PROVINCES[$_POST['province'] ?? '']) ? $_POST['province'] : 'QC';
    $v['appointment_id'] = (int) ($_POST['appointment_id'] ?? 0);
    $v['postal'] = strtoupper(preg_replace('/\s+/', '', $v['postal']) ?? '');

    if (!isset($modes[$v['fulfillment']])) $errors['fulfillment'] = 'Choisissez un mode de récupération.';
    if ($v['fulfillment'] === 'shipping') {
        if (mb_strlen($v['name']) < 2) $errors['name'] = 'Nom du destinataire requis.';
        if (mb_strlen($v['address']) < 5) $errors['address'] = 'Adresse requise.';
        if (mb_strlen($v['city']) < 2) $errors['city'] = 'Ville requise.';
        if (!preg_match('/^[A-Z]\d[A-Z]\d[A-Z]\d$/', $v['postal'])) $errors['postal'] = 'Code postal canadien requis (ex. J9H 1A1).';
        else $v['postal'] = substr($v['postal'], 0, 3) . ' ' . substr($v['postal'], 3);
    }
    $apptId = null;
    if ($v['fulfillment'] === 'appointment') {
        $ids = array_map('intval', array_column($appts, 'id'));
        if (!in_array($v['appointment_id'], $ids, true)) $errors['appointment_id'] = 'Choisissez un de vos rendez-vous à venir.';
        $apptId = $v['appointment_id'];
    }
    if (empty($_POST['accept'])) $errors['accept'] = 'Acceptez les conditions de vente pour continuer.';

    if (!$errors) {
        try {
            $ship = $v['fulfillment'] === 'shipping' ? $v : [];
            $id = create_order($user, $lines, $v['fulfillment'], $ship, $apptId, $v['notes']);
            $o = load_order($id);
            $url = stripe_checkout_for_order($o);
            redirect($url);
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirect('/boutique/panier.php');
        } catch (Throwable $e) {
            log_error('boutique/checkout', $e);
            flash('error', 'Le paiement n\'a pas pu démarrer. Réessayez dans un instant.');
            redirect('/boutique/commande.php');
        }
    }
}

$totalsBy = [];
foreach (array_keys($modes) as $m) {
    $totalsBy[$m] = compute_totals($lines, $m);
}
$t = $totalsBy[$v['fulfillment']] ?? compute_totals($lines, 'pickup');

page_header('Commande', ['public' => true]);
?>
<p class="crumbs"><a href="/boutique/panier.php">← Mon panier</a></p>
<div class="page-head"><span class="eyebrow">Boutique</span><h1>Finaliser ma commande</h1></div>

<form method="post" class="booking-layout" novalidate id="order-form">
  <?= csrf_field() ?>
  <section class="booking-main stack-lg">
    <fieldset>
      <legend>Comment souhaitez-vous récupérer votre commande ?</legend>
      <div class="choice-grid">
        <?php foreach (FULFILLMENT as $k => $label): if (!isset($modes[$k])) continue; ?>
          <div class="choice card-choice">
            <input type="radio" name="fulfillment" id="f-<?= $k ?>" value="<?= $k ?>"<?= $v['fulfillment'] === $k ? ' checked' : '' ?>
                   data-shipping="<?= (int) $totalsBy[$k]['shipping'] ?>" data-tax="<?= (int) $totalsBy[$k]['tax'] ?>" data-total="<?= (int) $totalsBy[$k]['total'] ?>">
            <label for="f-<?= $k ?>">
              <span class="svc-name"><?= e($label) ?></span>
              <span class="sub"><?= $k === 'shipping' ? ($totalsBy[$k]['shipping'] ? e(money($totalsBy[$k]['shipping'])) . ' · Canada' : 'Livraison offerte') : 'Gratuit' ?></span>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
      <?= field_error($errors, 'fulfillment') ?>
      <?php if (setting('allow_with_appt') === '1' && !$appts): ?>
        <p class="help">Vous pourrez aussi récupérer vos produits lors d'un rendez-vous : <a href="/espace/reserver.php">réservez une coiffure</a> d'abord.</p>
      <?php endif; ?>
    </fieldset>

    <?php if (isset($modes['appointment'])): ?>
    <fieldset class="mode-block" data-mode="appointment">
      <legend>Lors de quel rendez-vous ?</legend>
      <div class="field">
        <label for="appointment_id" class="sr-only">Rendez-vous</label>
        <select id="appointment_id" name="appointment_id"<?= invalid_attr($errors, 'appointment_id') ?>>
          <?php foreach ($appts as $a): ?><option value="<?= (int) $a['id'] ?>"<?= (int) $a['id'] === $v['appointment_id'] ? ' selected' : '' ?>><?= e(fr_date($a['starts_at'])) ?> · <?= e($a['service_name']) ?></option><?php endforeach; ?>
        </select>
        <?= field_error($errors, 'appointment_id') ?>
      </div>
    </fieldset>
    <?php endif; ?>

    <?php if (isset($modes['shipping'])): ?>
    <fieldset class="mode-block" data-mode="shipping">
      <legend>Adresse de livraison (Canada)</legend>
      <div class="fields-2">
        <div class="field"><label for="name">Nom du destinataire</label><input id="name" name="name" autocomplete="name" value="<?= e($v['name']) ?>"<?= invalid_attr($errors, 'name') ?>><?= field_error($errors, 'name') ?></div>
        <div class="field"><label for="address">Adresse</label><input id="address" name="address" autocomplete="street-address" value="<?= e($v['address']) ?>"<?= invalid_attr($errors, 'address') ?>><?= field_error($errors, 'address') ?></div>
        <div class="field"><label for="city">Ville</label><input id="city" name="city" autocomplete="address-level2" value="<?= e($v['city']) ?>"<?= invalid_attr($errors, 'city') ?>><?= field_error($errors, 'city') ?></div>
        <div class="field"><label for="province">Province</label>
          <select id="province" name="province" autocomplete="address-level1"><?php foreach (PROVINCES as $c => $n): ?><option value="<?= $c ?>"<?= $v['province'] === $c ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="postal">Code postal</label><input id="postal" name="postal" autocomplete="postal-code" placeholder="J9H 1A1" value="<?= e($v['postal']) ?>"<?= invalid_attr($errors, 'postal') ?>><?= field_error($errors, 'postal') ?></div>
      </div>
    </fieldset>
    <?php endif; ?>

    <div class="field">
      <label for="notes">Note pour le salon <span class="opt">(facultatif)</span></label>
      <textarea id="notes" name="notes" rows="2" maxlength="500"><?= e($v['notes']) ?></textarea>
    </div>
    <div class="consent">
      <div class="row">
        <input id="accept" name="accept" type="checkbox" value="1"<?= invalid_attr($errors, 'accept') ?>>
        <label for="accept">J'accepte les <a href="/conditions.html#boutique" target="_blank">conditions de vente</a>.</label>
      </div>
      <?= field_error($errors, 'accept') ?>
    </div>
  </section>

  <aside class="summary">
    <h2>Ma commande</h2>
    <dl>
      <?php foreach ($lines as $l): ?><div><dt><?= e($l['product']['name']) ?> × <?= (int) $l['qty'] ?></dt><dd><?= e(money((int) $l['total'])) ?></dd></div><?php endforeach; ?>
      <div><dt>Livraison</dt><dd id="o-ship"><?= e(money($t['shipping'])) ?></dd></div>
      <?php if ($t['tax_percent'] > 0): ?><div><dt>Taxes</dt><dd id="o-tax"><?= e(money($t['tax'])) ?></dd></div><?php endif; ?>
    </dl>
    <div class="fee"><span>Total</span><strong id="o-total"><?= e(money($t['total'])) ?></strong></div>
    <button class="btn btn-gold btn-block" type="submit">Payer avec Stripe</button>
    <p class="help-box"><span>Paiement sécurisé par Stripe. Vous suivez ensuite votre commande depuis votre espace.</span></p>
  </aside>
</form>
<?php page_footer(['/espace/assets/boutique.js']);
