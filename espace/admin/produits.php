<?php
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/shop.php';

require_admin();
$editId = get_int('id');
$isNew = isset($_GET['nouveau']);

if (is_post()) {
    require_post_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'delete') {
        $prod = $id ? q('SELECT * FROM products WHERE id = ?', [$id])->fetch() : null;
        if (!$prod) {
            flash('error', 'Produit introuvable.');
            redirect('/espace/admin/produits.php');
        }
        try {
            // Les commandes passées gardent le nom et le prix du produit (order_items.name).
            q('UPDATE order_items SET product_id = NULL WHERE product_id = ?', [$id]);
            q('DELETE FROM products WHERE id = ?', [$id]);
            $img = (string) $prod['image_url'];
            if (preg_match('#^/medias/produits/[a-f0-9]{24}\.(jpg|png|webp)$#', $img)
                && !q('SELECT id FROM products WHERE image_url = ?', [$img])->fetch()) {
                @unlink(media_dir() . substr($img, strlen('/medias')));
            }
            flash('success', '« ' . $prod['name'] . ' » supprimé.');
        } catch (Throwable $e) {
            log_error('admin/produits/suppression', $e);
            flash('error', 'La suppression a échoué. Vous pouvez masquer le produit à la place.');
        }
        redirect('/espace/admin/produits.php');
    }
    $back = '/espace/admin/produits.php' . ($id ? '?id=' . $id : '?nouveau');
    try {
        $name = post_str('name', 120);
        $price = (int) round((float) str_replace(',', '.', (string) ($_POST['price'] ?? '0')) * 100);
        $stockRaw = trim((string) ($_POST['stock'] ?? ''));
        $stock = $stockRaw === '' ? null : max(0, (int) $stockRaw);
        if (mb_strlen($name) < 2) throw new InvalidArgumentException('Indiquez le nom du produit.');
        if ($price <= 0 || $price > 100000) throw new InvalidArgumentException('Indiquez un prix valide.');
        $image = store_public_image($_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'produits');
        $fields = [$name, post_str('short_desc', 255), post_str('description', 5000), $price, $stock, empty($_POST['active']) ? 0 : 1];
        if ($id) {
            q('UPDATE products SET name = ?, short_desc = ?, description = ?, price_cents = ?, stock = ?, active = ?' . ($image ? ', image_url = ?' : '') . ' WHERE id = ?',
                array_merge($fields, $image ? [$image] : [], [$id]));
        } else {
            $slug = slugify($name);
            $base = $slug;
            for ($n = 2; q('SELECT id FROM products WHERE slug = ?', [$slug])->fetch(); $n++) {
                $slug = $base . '-' . $n;
            }
            q('INSERT INTO products (name, short_desc, description, price_cents, stock, active, image_url, slug, sort) VALUES (?,?,?,?,?,?,?,?,?)',
                array_merge($fields, [$image, $slug, (int) q('SELECT COALESCE(MAX(sort),0)+1 FROM products')->fetchColumn()]));
            $id = (int) db()->lastInsertId();
        }
        flash('success', '« ' . $name . ' » enregistré.');
        redirect('/espace/admin/produits.php');
    } catch (Throwable $e) {
        flash('error', $e instanceof PDOException ? 'Une erreur est survenue.' : $e->getMessage());
        redirect($back);
    }
}

$products = q('SELECT p.*, (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = p.id AND o.paid_at IS NOT NULL AND o.refunded_at IS NULL) AS sold
               FROM products p ORDER BY p.active DESC, p.sort, p.name')->fetchAll();
$edit = $editId ? q('SELECT * FROM products WHERE id = ?', [$editId])->fetch() : null;

page_header('Produits', ['admin' => true]);
?>
<div class="page-head page-head-row">
  <div><span class="eyebrow">Espace salon</span><h1>Produits de la boutique</h1></div>
  <a class="btn btn-primary" href="/espace/admin/produits.php?nouveau">Ajouter un produit</a>
</div>

<?php if ($edit || $isNew): $p = $edit ?: ['id' => 0, 'name' => '', 'short_desc' => '', 'description' => '', 'price_cents' => 0, 'stock' => null, 'active' => 1, 'image_url' => null]; ?>
<form method="post" enctype="multipart/form-data" class="card stack" novalidate>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
  <h2 class="block-title"><?= $p['id'] ? 'Modifier « ' . e($p['name']) . ' »' : 'Nouveau produit' ?></h2>
  <div class="fields-2">
    <div class="field"><label for="name">Nom</label><input id="name" name="name" maxlength="120" required value="<?= e($p['name']) ?>"></div>
    <div class="field"><label for="price">Prix ($)</label><input id="price" name="price" type="number" min="0.5" step="0.01" required value="<?= $p['price_cents'] ? e(number_format($p['price_cents'] / 100, 2, '.', '')) : '' ?>"></div>
    <div class="field"><label for="stock">Stock <span class="opt">(vide = illimité)</span></label><input id="stock" name="stock" type="number" min="0" step="1" value="<?= $p['stock'] === null ? '' : (int) $p['stock'] ?>"></div>
    <div class="field"><label for="image">Photo <span class="opt">(carrée de préférence)</span></label><input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp"></div>
  </div>
  <?php if ($p['image_url']): ?><img class="thumb" src="<?= e($p['image_url']) ?>" alt="Photo actuelle"><?php endif; ?>
  <div class="field"><label for="short_desc">Accroche <span class="opt">(une phrase, affichée dans la liste)</span></label><input id="short_desc" name="short_desc" maxlength="255" value="<?= e($p['short_desc']) ?>"></div>
  <div class="field"><label for="description">Description complète</label><textarea id="description" name="description" rows="6"><?= e((string) $p['description']) ?></textarea>
    <span class="help">Mise en forme : **gras**, lignes commençant par « - » pour une liste, une ligne vide entre les paragraphes.</span></div>
  <label class="check-inline"><input type="checkbox" name="active" value="1"<?= $p['active'] ? ' checked' : '' ?>> En vente sur la boutique</label>
  <div class="btn-row"><button class="btn btn-primary" type="submit">Enregistrer</button><a class="btn btn-outline" href="/espace/admin/produits.php">Annuler</a></div>
</form>
<?php if ($p['id']): ?>
<form method="post" class="card stack" data-confirm="Supprimer définitivement « <?= e($p['name']) ?> » ? Cette action est irréversible. (Pour le retirer temporairement, décochez plutôt « En vente sur la boutique ».)">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="delete">
  <h2 class="block-title">Supprimer ce produit</h2>
  <p class="muted">Le produit disparaît de la boutique et des paniers. Les commandes déjà passées restent visibles avec son nom et son prix.</p>
  <div class="btn-row"><button class="btn btn-danger-outline" type="submit">Supprimer le produit</button></div>
</form>
<?php endif; ?>
<?php endif; ?>

<section class="card">
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Produit</th><th>Prix</th><th>Stock</th><th>Vendus</th><th>Statut</th><th><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
      <?php foreach ($products as $p): ?>
        <tr>
          <td><span class="cell-product"><?php if ($p['image_url']): ?><img src="<?= e($p['image_url']) ?>" alt="" width="40" height="40"><?php endif; ?><strong><?= e($p['name']) ?></strong></span></td>
          <td><?= e(money((int) $p['price_cents'])) ?></td>
          <td><?= $p['stock'] === null ? 'Illimité' : ((int) $p['stock'] === 0 ? '<span class="badge badge-bad">Épuisé</span>' : (int) $p['stock']) ?></td>
          <td><?= (int) $p['sold'] ?></td>
          <td><?= $p['active'] ? '<span class="badge badge-ok">En vente</span>' : '<span class="badge badge-muted">Masqué</span>' ?></td>
          <td><div class="btn-row nowrap">
            <a class="btn btn-outline btn-sm" href="/espace/admin/produits.php?id=<?= (int) $p['id'] ?>">Modifier</a>
            <form method="post" data-confirm="Supprimer définitivement « <?= e($p['name']) ?> » ? Cette action est irréversible.">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="delete">
              <button class="btn btn-danger-outline btn-sm" type="submit" aria-label="Supprimer <?= e($p['name']) ?>">Supprimer</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php page_footer();
