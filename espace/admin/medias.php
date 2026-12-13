<?php
/* Médiathèque : toutes les photos du salon, réutilisables sur le site. */
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/media.php';

require_admin();

if (is_post()) {
    require_post_csrf();
    $action = isset($_POST['delete_id']) ? 'delete' : (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'upload') {
            $files = uploaded_files('photos');
            if (!$files) {
                throw new InvalidArgumentException('Choisissez au moins une photo.');
            }
            if (count($files) > 30) {
                throw new InvalidArgumentException('30 photos maximum par envoi.');
            }
            $ok = 0;
            $errors = [];
            foreach ($files as $f) {
                try {
                    media_store_upload($f);
                    $ok++;
                } catch (InvalidArgumentException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            if ($ok) {
                flash('success', $ok . ' photo' . ($ok > 1 ? 's ajoutées' : ' ajoutée') . ' à la médiathèque.');
            }
            if ($errors) {
                flash('error', implode(' ', $errors));
            }
        } elseif ($action === 'save') {
            foreach ((array) ($_POST['alt'] ?? []) as $id => $alt) {
                q('UPDATE media SET alt = ? WHERE id = ?', [mb_substr(trim((string) $alt), 0, 190), (int) $id]);
            }
            flash('success', 'Descriptions enregistrées.');
        } elseif ($action === 'delete') {
            $m = media_find((int) ($_POST['delete_id'] ?? 0));
            if (!$m) {
                throw new InvalidArgumentException('Photo introuvable.');
            }
            $uses = media_usage($m);
            if ($uses) {
                throw new InvalidArgumentException('Cette photo est utilisée (' . implode(', ', $uses) . '). Remplacez-la d\'abord à cet endroit.');
            }
            media_delete($m);
            flash('success', 'Photo supprimée de la médiathèque.');
        }
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        log_error('admin/medias', $e);
        flash('error', 'Une erreur est survenue. Réessayez.');
    }
    redirect('/espace/admin/medias.php');
}

$media = media_all();
page_header('Médiathèque', ['admin' => true]);
?>
<div class="page-head page-head-row">
  <div>
    <span class="eyebrow">Espace salon</span>
    <h1>Médiathèque</h1>
    <p class="muted">Toutes les photos du salon. Ajoutez-les ici, puis placez-les sur le site depuis <a href="/espace/admin/photos.php">Photos du site</a>.</p>
  </div>
  <a class="btn btn-outline" href="/espace/admin/photos.php">Photos du site →</a>
</div>

<form method="post" enctype="multipart/form-data" class="card stack" data-upload-form>
  <?= csrf_field() ?><input type="hidden" name="action" value="upload">
  <h2 class="block-title">Ajouter des photos</h2>
  <div class="field">
    <label for="photos">Photos <span class="opt">(plusieurs à la fois possible · JPG, PNG ou WEBP)</span></label>
    <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required data-resize>
    <span class="help">Les photos de téléphone sont automatiquement réduites avant l'envoi.</span>
  </div>
  <div class="btn-row"><button class="btn btn-primary" type="submit">Envoyer</button><span class="form-hint" data-upload-status aria-live="polite"></span></div>
</form>

<?php if (!$media): ?>
  <section class="card"><p class="muted">Aucune photo pour l'instant.</p></section>
<?php else: ?>
<form method="post" class="card stack">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="page-head-row">
    <h2 class="block-title"><?= count($media) ?> photo<?= count($media) > 1 ? 's' : '' ?></h2>
    <button class="btn btn-primary btn-sm" type="submit">Enregistrer les descriptions</button>
  </div>
  <p class="help">La description est lue par Google et par les lecteurs d'écran. Décrivez la coiffure en quelques mots.</p>
  <div class="media-grid">
    <?php foreach ($media as $m): $uses = media_usage($m); ?>
      <figure class="media-item">
        <a href="<?= e($m['url']) ?>"><img src="<?= e($m['thumb_url']) ?>" alt="" loading="lazy"></a>
        <figcaption>
          <label class="sr-only" for="alt-<?= (int) $m['id'] ?>">Description</label>
          <input id="alt-<?= (int) $m['id'] ?>" name="alt[<?= (int) $m['id'] ?>]" maxlength="190" placeholder="Description de la photo" value="<?= e($m['alt']) ?>">
          <span class="media-meta"><?= $m['width'] ? (int) $m['width'] . ' × ' . (int) $m['height'] : '' ?><?= $m['builtin'] ? ' · photo d\'origine' : '' ?></span>
          <?php if ($uses): ?>
            <span class="badge badge-ok" title="<?= e(implode(' · ', $uses)) ?>">Utilisée · <?= count($uses) ?></span>
          <?php else: ?>
            <button class="btn btn-danger-outline btn-sm" type="submit" name="delete_id" value="<?= (int) $m['id'] ?>" formaction="/espace/admin/medias.php" data-confirm="Supprimer définitivement cette photo ?" data-delete-media>Supprimer</button>
          <?php endif; ?>
        </figcaption>
      </figure>
    <?php endforeach; ?>
  </div>
</form>
<?php endif; ?>
<?php page_footer(['/espace/assets/admin.js']);
