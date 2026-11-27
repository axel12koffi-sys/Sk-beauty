<?php
/* Suivi d'une commande par la cliente (et reprise du paiement si interrompu). */
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/shop.php';
require __DIR__ . '/lib/layout.php';

$user = require_login();
$o = load_order(get_int('id') ?: (int) ($_POST['id'] ?? 0));
if (!$o || (int) $o['user_id'] !== (int) $user['id']) {
    http_response_code(404);
    exit('Commande introuvable.');
}

if (is_post()) {
    require_post_csrf();
    if ($o['status'] === 'pending_payment' && strtotime($o['created_at']) > time() - 3600) {
        try {
            redirect(stripe_checkout_for_order($o));
        } catch (Throwable $e) {
            log_error('commande/relance', $e);
            flash('error', 'Le paiement n\'a pas pu démarrer. Réessayez dans un instant.');
        }
    } else {
        flash('error', 'Cette commande a expiré : recommencez depuis la boutique.');
    }
    redirect('/espace/commande.php?id=' . $o['id']);
}
if (!empty($_GET['annule'])) {
    flash('info', 'Paiement interrompu. Vous pouvez le reprendre ci-dessous.');
    redirect('/espace/commande.php?id=' . $o['id']);
}

page_header('Commande ' . $o['ref']);
?>
<p class="crumbs"><a href="/espace/tableau-de-bord.php">← Mon espace</a></p>
<div class="page-head page-head-row">
  <div>
    <span class="eyebrow">Commande <?= e($o['ref']) ?></span>
    <h1><?= e(FULFILLMENT[$o['fulfillment']]) ?></h1>
    <p class="lead-date">Passée le <?= e(fr_date($o['created_at'])) ?></p>
  </div>
  <div><?= order_status_badge($o['status']) ?></div>
</div>
<div class="detail-layout">
  <section class="card">
    <?php if ($o['status'] === 'pending_payment'): ?>
      <div class="alert alert-warn"><strong>Paiement non finalisé.</strong></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
        <button class="btn btn-primary" type="submit">Payer <?= e(money((int) $o['total_cents'])) ?></button></form>
    <?php endif; ?>
    <dl class="recap">
      <?php foreach ($o['items'] as $it): ?>
        <div><dt><?= e($it['name']) ?> × <?= (int) $it['qty'] ?></dt><dd><?= e(money((int) $it['unit_price_cents'] * (int) $it['qty'])) ?></dd></div>
      <?php endforeach; ?>
      <?php if ((int) $o['shipping_cents']): ?><div><dt>Livraison</dt><dd><?= e(money((int) $o['shipping_cents'])) ?></dd></div><?php endif; ?>
      <?php if ((int) $o['tax_cents']): ?><div><dt>Taxes</dt><dd><?= e(money((int) $o['tax_cents'])) ?></dd></div><?php endif; ?>
      <div><dt>Total</dt><dd><?= e(money((int) $o['total_cents'])) ?><?= $o['refunded_at'] ? ' · remboursé' : '' ?></dd></div>
    </dl>
  </section>
  <aside class="card card-actions">
    <h2 class="block-title">Récupération</h2>
    <p><?= e(fulfillment_text($o)) ?></p>
    <?php if ($o['tracking']): ?><p>Numéro de suivi : <strong><?= e($o['tracking']) ?></strong></p><?php endif; ?>
    <?php if ($o['appointment']): ?><a class="link-arrow" href="/espace/rendez-vous.php?id=<?= (int) $o['appointment']['id'] ?>">Voir le rendez-vous</a><?php endif; ?>
    <p class="muted small">Une question ? <a href="https://wa.me/18196353783">WhatsApp</a> ou <?= e((string) cfg('salon_phone')) ?>.</p>
  </aside>
</div>
<?php page_footer();
