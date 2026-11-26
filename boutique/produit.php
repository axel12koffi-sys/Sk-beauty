<?php
require dirname(__DIR__) . '/espace/lib/bootstrap.php';
require dirname(__DIR__) . '/espace/lib/shop.php';
require dirname(__DIR__) . '/espace/lib/layout.php';

$slug = isset($_GET['p']) && is_string($_GET['p']) ? $_GET['p'] : '';
$p = q('SELECT * FROM products WHERE slug = ? AND active = 1', [$slug])->fetch();
if (!$p) {
    http_response_code(404);
    page_header('Produit introuvable', ['public' => true, 'narrow' => true]);
    echo '<div class="empty"><p><strong>Ce produit n\'existe plus.</strong></p><a class="btn btn-dark" href="/boutique/">Voir la boutique</a></div>';
    page_footer();
    exit;
}
$out = !in_stock($p);
require_once dirname(__DIR__) . '/espace/lib/markdown.php';

page_header($p['name'], ['public' => true, 'canonical' => '/boutique/produit.php?p=' . $p['slug'], 'description' => $p['short_desc'] ?: $p['name'], 'image' => $p['image_url'] ?: null, 'og_type' => 'product']);
?>
<p class="crumbs"><a href="/boutique/">← Boutique</a></p>
<div class="product-detail">
  <div class="product-detail-img">
    <?php if ($p['image_url']): ?><img src="<?= e($p['image_url']) ?>" alt="<?= e($p['name']) ?>" width="600" height="600"><?php endif; ?>
  </div>
  <div class="product-detail-info">
    <span class="eyebrow">Boutique SK Beauty</span>
    <h1><?= e($p['name']) ?></h1>
    <p class="price-big"><?= e(money((int) $p['price_cents'])) ?></p>
    <div class="prose"><?= render_markdown((string) ($p['description'] ?: $p['short_desc'])) ?></div>
    <?php if ($out || setting('shop_open') !== '1'): ?>
      <p class="badge badge-muted">Rupture de stock</p>
    <?php else: ?>
      <form method="post" action="/boutique/" class="buy-form">
        <?= csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
        <input type="hidden" name="retour" value="/boutique/panier.php">
        <div class="field field-inline">
          <label for="qty">Quantité</label>
          <input id="qty" name="qty" type="number" min="1" max="<?= $p['stock'] === null ? 20 : min(20, (int) $p['stock']) ?>" value="1">
        </div>
        <button class="btn btn-primary" type="submit">Ajouter au panier</button>
      </form>
      <?php if ($p['stock'] !== null && (int) $p['stock'] <= 5): ?><p class="muted small">Plus que <?= (int) $p['stock'] ?> en stock.</p><?php endif; ?>
    <?php endif; ?>
    <ul class="perks">
      <li>Retrait gratuit au salon</li>
      <li>Ou à récupérer lors de votre rendez-vous</li>
      <?php if (setting('allow_shipping') === '1'): ?><li>Livraison au Canada : <?= e(money(setting_int('shipping_cents'))) ?><?= setting_int('free_shipping_cents') ? ', offerte dès ' . e(money(setting_int('free_shipping_cents'))) : '' ?></li><?php endif; ?>
    </ul>
  </div>
</div>
<?php page_footer();
