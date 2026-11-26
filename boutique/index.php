<?php
require dirname(__DIR__) . '/espace/lib/bootstrap.php';
require dirname(__DIR__) . '/espace/lib/shop.php';
require dirname(__DIR__) . '/espace/lib/layout.php';

if (is_post()) {
    require_post_csrf();
    $p = find_product((int) ($_POST['product_id'] ?? 0));
    $qty = max(1, min(20, (int) ($_POST['qty'] ?? 1)));
    if (!$p || setting('shop_open') !== '1') {
        flash('error', 'Ce produit n\'est plus disponible.');
    } else {
        $newQty = (cart()[$p['id']] ?? 0) + $qty;
        if (!in_stock($p, $newQty)) {
            flash('error', 'Stock insuffisant pour « ' . $p['name'] . ' » (' . (int) $p['stock'] . ' disponible' . ((int) $p['stock'] > 1 ? 's' : '') . ').');
        } else {
            cart_set((int) $p['id'], $newQty);
            flash('success', '« ' . $p['name'] . ' » ajouté au panier.');
        }
    }
    redirect(safe_return($_POST['retour'] ?? null, '/boutique/'));
}

if (get_int('rdv')) {
    $_SESSION['cart_rdv'] = get_int('rdv'); // produit à récupérer lors de ce rendez-vous
    flash('info', 'Ajoutez vos produits : vous pourrez les récupérer pendant votre rendez-vous.');
    redirect('/boutique/');
}
$products = q('SELECT * FROM products WHERE active = 1 ORDER BY sort, name')->fetchAll();

page_header('Boutique', ['public' => true, 'canonical' => '/boutique/', 'description' => 'Huiles et chantilly de karité SK Beauty pour cheveux afro et naturels. Retrait au salon, livraison au Canada ou à récupérer lors de votre rendez-vous.']);
?>
<div class="page-head page-head-row">
  <div>
    <span class="eyebrow">Boutique</span>
    <h1>Le soin SK Beauty, chez vous.</h1>
    <p class="muted">Retrait au salon, livraison au Canada ou à récupérer lors de votre prochain rendez-vous.</p>
  </div>
  <?php if (cart_count()): ?><a class="btn btn-dark" href="/boutique/panier.php">Voir mon panier (<?= cart_count() ?>)</a><?php endif; ?>
</div>

<?php if (setting('shop_open') !== '1'): ?>
  <div class="alert alert-info">La boutique en ligne est momentanément fermée. Les produits restent disponibles au salon.</div>
<?php elseif (!$products): ?>
  <div class="empty"><p><strong>Les produits arrivent bientôt.</strong></p><p class="muted">En attendant, ils sont disponibles au salon.</p></div>
<?php else: ?>
<div class="product-grid">
  <?php foreach ($products as $p): $out = !in_stock($p); ?>
    <article class="product-card">
      <a class="product-img" href="/boutique/produit.php?p=<?= e($p['slug']) ?>">
        <?php if ($p['image_url']): ?><img src="<?= e($p['image_url']) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="600" height="600"><?php endif; ?>
        <?php if ($out): ?><span class="badge badge-muted product-flag">Rupture de stock</span><?php endif; ?>
      </a>
      <div class="product-info">
        <h2><a href="/boutique/produit.php?p=<?= e($p['slug']) ?>"><?= e($p['name']) ?></a></h2>
        <p class="muted small"><?= e($p['short_desc']) ?></p>
        <div class="product-buy">
          <span class="amount"><?= e(money((int) $p['price_cents'])) ?></span>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
            <input type="hidden" name="qty" value="1">
            <button class="btn btn-outline btn-sm" type="submit"<?= $out ? ' disabled' : '' ?>>Ajouter au panier</button>
          </form>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_footer();
