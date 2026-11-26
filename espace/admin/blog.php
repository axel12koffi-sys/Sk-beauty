<?php
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';

require_admin();
$editId = get_int('id');
$isNew = isset($_GET['nouveau']);

if (is_post()) {
    require_post_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if (($_POST['action'] ?? '') === 'supprimer') {
            q('DELETE FROM posts WHERE id = ?', [$id]);
            flash('success', 'Article supprimé.');
            redirect('/espace/admin/blog.php');
        }
        $title = post_str('title', 160);
        $body = trim((string) ($_POST['body'] ?? ''));
        if (mb_strlen($title) < 3) throw new InvalidArgumentException('Indiquez un titre.');
        if (mb_strlen($body) < 20) throw new InvalidArgumentException('Le texte de l\'article est trop court.');
        $publish = ($_POST['status'] ?? 'draft') === 'published';
        $cover = store_public_image($_FILES['cover'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'blog');
        $existing = $id ? q('SELECT * FROM posts WHERE id = ?', [$id])->fetch() : null;
        $publishedAt = $existing['published_at'] ?? null;
        if ($publish && !$publishedAt) {
            $publishedAt = date('Y-m-d H:i:s');
        }
        $data = [$title, post_str('excerpt', 300), mb_substr($body, 0, 60000), $publish ? 'published' : 'draft', $publishedAt];
        if ($existing) {
            q('UPDATE posts SET title = ?, excerpt = ?, body = ?, status = ?, published_at = ?' . ($cover ? ', cover_url = ?' : '') . ' WHERE id = ?',
                array_merge($data, $cover ? [$cover] : [], [$id]));
        } else {
            $slug = slugify($title);
            $base = $slug;
            for ($n = 2; q('SELECT id FROM posts WHERE slug = ?', [$slug])->fetch(); $n++) {
                $slug = $base . '-' . $n;
            }
            q('INSERT INTO posts (title, excerpt, body, status, published_at, cover_url, slug) VALUES (?,?,?,?,?,?,?)', array_merge($data, [$cover, $slug]));
            $id = (int) db()->lastInsertId();
        }
        flash('success', $publish ? 'Article publié.' : 'Brouillon enregistré.');
        redirect('/espace/admin/blog.php?id=' . $id);
    } catch (Throwable $e) {
        flash('error', $e instanceof PDOException ? 'Une erreur est survenue.' : $e->getMessage());
        redirect('/espace/admin/blog.php' . ($id ? '?id=' . $id : '?nouveau'));
    }
}

$edit = $editId ? q('SELECT * FROM posts WHERE id = ?', [$editId])->fetch() : null;
$posts = q('SELECT id, slug, title, status, published_at, updated_at FROM posts ORDER BY COALESCE(published_at, updated_at) DESC')->fetchAll();

page_header('Blog', ['admin' => true]);
?>
<div class="page-head page-head-row">
  <div><span class="eyebrow">Espace salon</span><h1>Blog</h1></div>
  <a class="btn btn-primary" href="/espace/admin/blog.php?nouveau">Écrire un article</a>
</div>

<?php if ($edit || $isNew): $p = $edit ?: ['id' => 0, 'title' => '', 'excerpt' => '', 'body' => '', 'status' => 'draft', 'cover_url' => null, 'slug' => '']; ?>
<form method="post" enctype="multipart/form-data" class="card stack" novalidate>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
  <div class="card-head">
    <h2 class="block-title"><?= $p['id'] ? 'Modifier l\'article' : 'Nouvel article' ?></h2>
    <?php if ($p['id']): ?><a class="link-arrow" href="/blog/article.php?a=<?= e($p['slug']) ?>" target="_blank">Voir <?= $p['status'] === 'published' ? 'en ligne' : 'l\'aperçu' ?> →</a><?php endif; ?>
  </div>
  <div class="field"><label for="title">Titre</label><input id="title" name="title" maxlength="160" required value="<?= e($p['title']) ?>" placeholder="Ex. 5 conseils pour faire durer vos knotless braids"></div>
  <div class="field"><label for="excerpt">Résumé <span class="opt">(affiché dans la liste et sur Google, 300 caractères max.)</span></label><textarea id="excerpt" name="excerpt" rows="2" maxlength="300"><?= e($p['excerpt']) ?></textarea></div>
  <div class="field"><label for="cover">Image de couverture</label><input id="cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp">
    <?php if ($p['cover_url']): ?><img class="thumb thumb-wide" src="<?= e($p['cover_url']) ?>" alt="Couverture actuelle"><?php endif; ?></div>
  <div class="field">
    <label for="body">Texte</label>
    <textarea id="body" name="body" rows="18" class="editor"><?= e($p['body']) ?></textarea>
    <span class="help">Une ligne vide entre les paragraphes · <code>## Titre</code> · <code>### Sous-titre</code> · <code>**gras**</code> · <code>*italique*</code> · <code>- liste</code> · <code>[texte du lien](https://…)</code></span>
  </div>
  <fieldset>
    <legend>Statut</legend>
    <div class="chip-row">
      <div class="choice"><input type="radio" name="status" id="st-d" value="draft"<?= $p['status'] !== 'published' ? ' checked' : '' ?>><label for="st-d">Brouillon</label></div>
      <div class="choice"><input type="radio" name="status" id="st-p" value="published"<?= $p['status'] === 'published' ? ' checked' : '' ?>><label for="st-p">Publié sur le site</label></div>
    </div>
  </fieldset>
  <div class="btn-row"><button class="btn btn-primary" type="submit">Enregistrer</button><a class="btn btn-outline" href="/espace/admin/blog.php">Fermer</a></div>
</form>
<?php if ($p['id']): ?>
  <form method="post" data-confirm="Supprimer définitivement cet article ?" class="danger-zone"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="supprimer">
    <button class="btn btn-danger-outline btn-sm" type="submit">Supprimer l'article</button></form>
<?php endif; ?>
<?php endif; ?>

<section class="card">
  <?php if (!$posts): ?>
    <div class="empty"><p><strong>Aucun article pour le moment.</strong></p><p class="muted">Des conseils d'entretien attirent des clientes depuis Google.</p><a class="btn btn-dark" href="/espace/admin/blog.php?nouveau">Écrire le premier article</a></div>
  <?php else: ?>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Titre</th><th>Statut</th><th>Date</th><th><span class="sr-only">Action</span></th></tr></thead>
    <tbody><?php foreach ($posts as $p): ?>
      <tr><td><strong><?= e($p['title']) ?></strong></td>
        <td><?= $p['status'] === 'published' ? '<span class="badge badge-ok">Publié</span>' : '<span class="badge badge-muted">Brouillon</span>' ?></td>
        <td><?= e(fr_date($p['published_at'] ?: $p['updated_at'], false)) ?></td>
        <td><a class="btn btn-outline btn-sm" href="/espace/admin/blog.php?id=<?= (int) $p['id'] ?>">Modifier</a></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php page_footer();
