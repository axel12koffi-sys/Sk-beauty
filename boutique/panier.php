<?php
require dirname(__DIR__) . '/espace/lib/bootstrap.php';
require dirname(__DIR__) . '/espace/lib/shop.php';
require dirname(__DIR__) . '/espace/lib/layout.php';

if (is_post()) {
    require_post_csrf();
    foreach ((array) ($_POST['qty'] ?? []) as $pid => $qty) {
        $p = find_product((int) $pid);
        $qty = max(0, min(20, (int) $qty));
        if ($p && $qty > 0 && !in_stock($p, $qty)) {
            $qty = max(0, (int) $p['stock']);
            flash('info', 'Quantité de « ' . $p['name'] . ' » ajustée au stock disponible.');
        }
        cart_set((int) $pid, $p ? $qty : 0);
    }
    if (isset($_POST['remove'])) {
        cart_set((int) $_POST['remove'], 0);
    }
    redirect('/boutique/panier.php');
}

$lines = cart_lines();
$totals = compute_totals($lines, 'pickup');

page_header('Mon panier', ['public' => true]);
?>
<div class="page-head"><span class="eyebrow">Boutique</span><h1>Mon panier</h1></div>
<?php if (!$lines): ?>
  <div class="empty"><p><strong>Votre panier est vide.</strong></p><a class="btn btn-dark" href="/boutique/">Voir les produits</a></div>
<?php else: ?>
<form method="post" class="cart-layout">
  <?= csrf_field() ?>
  <section class="card cart-lines">
    <?php foreach ($lines as $l): $p = $l['product']; ?>
      <div class="cart-line">
        <?php if ($p['image_url']): ?><img src="<?= e($p['image_url']) ?>" alt="" width="72" height="72"><?php endif; ?>
        <div class="cart-line-main">
          <a href="/boutique/produit.php?p=<?= e($p['slug']) ?>"><strong><?= e($p['name']) ?></strong></a>
          <span class="muted small"><?= e(money((int) $p['price_cents'])) ?> l'unité</span>
        </div>
        <label class="sr-only" for="q<?= (int) $p['id'] ?>">Quantité de <?= e($p['name']) ?></label>
        <input class="qty-input" id="q<?= (int) $p['id'] ?>" name="qty[<?= (int) $p['id'] ?>]" type="number" min="0" max="20" value="<?= (int) $l['qty'] ?>">
        <strong class="cart-line-total"><?= e(money((int) $l['total'])) ?></strong>
        <button class="link-button small" type="submit" name="remove" value="<?= (int) $p['id'] ?>" aria-label="Retirer <?= e($p['name']) ?>">Retirer</button>
      </div>
    <?php endforeach; ?>
    <div><button class="btn btn-outline btn-sm" type="submit">Mettre à jour les quantités</button></div>
  </section>
  <aside class="summary">
    <h2>Récapitulatif</h2>
    <dl>
      <div><dt>Sous-total</dt><dd><?= e(money($totals['subtotal'])) ?></dd></div>
      <div><dt>Livraison</dt><dd>Selon votre choix</dd></div>
      <?php if ($totals['tax_percent'] > 0): ?><div><dt>Taxes</dt><dd>Calculées à l'étape suivante</dd></div><?php endif; ?>
    </dl>
    <a class="btn btn-gold btn-block" href="/boutique/commande.php">Passer la commande</a>
    <a class="link-arrow" href="/boutique/">Continuer mes achats</a>
  </aside>
</form>
<?php endif; ?>
<?php page_footer();
