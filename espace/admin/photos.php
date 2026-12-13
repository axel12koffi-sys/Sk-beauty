<?php
/* Photos du site : choisir ou remplacer la photo de chaque section, et gérer la page Galerie. */
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/media.php';

require_admin();
$self = '/espace/admin/photos.php';

if (is_post()) {
    require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $back = $self;
    try {
        if ($action === 'slot') {
            $slot = (string) ($_POST['slot'] ?? '');
            if (!isset(SITE_SLOTS[$slot])) {
                throw new InvalidArgumentException('Emplacement inconnu.');
            }
            $back = $self . '?choisir=' . rawurlencode($slot);
            $files = uploaded_files('photo');
            $mediaId = $files ? media_store_upload($files[0]) : (int) ($_POST['media_id'] ?? 0);
            if (!$mediaId || !media_find($mediaId)) {
                throw new InvalidArgumentException('Choisissez une photo ou envoyez-en une nouvelle.');
            }
            q('INSERT INTO site_images (slot, media_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE media_id = VALUES(media_id)', [$slot, $mediaId]);
            [$sec, $label] = SITE_SLOTS[$slot];
            flash('success', 'Photo mise à jour : ' . SLOT_SECTIONS[$sec][0] . ' · ' . $label . '.');
            $back = $self . '#' . $sec;
        } elseif ($action === 'reset') {
            $slot = (string) ($_POST['slot'] ?? '');
            q('DELETE FROM site_images WHERE slot = ?', [$slot]);
            flash('success', 'Photo d\'origine rétablie.');
            $back = $self . '#' . (SITE_SLOTS[$slot][0] ?? '');
        } elseif ($action === 'gallery_add') {
            $back = $self . '?ajouter=galerie';
            $cat = isset(GALLERY_CATS[$_POST['cat'] ?? '']) ? $_POST['cat'] : 'tresses';
            $ids = array_map('intval', (array) ($_POST['media_ids'] ?? []));
            $errors = [];
            foreach (uploaded_files('photos') as $f) {
                try {
                    $ids[] = media_store_upload($f);
                } catch (InvalidArgumentException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            $ids = array_values(array_unique(array_filter($ids, fn($id) => $id > 0 && media_find($id))));
            if (!$ids) {
                throw new InvalidArgumentException($errors ? implode(' ', $errors) : 'Choisissez au moins une photo.');
            }
            // Les nouvelles photos passent en tête de la galerie
            q('UPDATE gallery_items SET sort = sort + ?', [count($ids)]);
            foreach ($ids as $i => $id) {
                q('INSERT INTO gallery_items (media_id, cat, caption, sort) VALUES (?,?,?,?)', [$id, $cat, '', $i + 1]);
            }
            flash('success', count($ids) . ' photo' . (count($ids) > 1 ? 's ajoutées' : ' ajoutée') . ' à la galerie.');
            if ($errors) {
                flash('error', implode(' ', $errors));
            }
            $back = $self . '#galerie';
        } elseif ($action === 'gallery_save') {
            $back = $self . '#galerie';
            $items = array_column(q('SELECT id, sort FROM gallery_items ORDER BY sort, id')->fetchAll(), 'id');
            foreach ((array) ($_POST['item'] ?? []) as $id => $row) {
                $cat = isset(GALLERY_CATS[$row['cat'] ?? '']) ? $row['cat'] : 'tresses';
                q('UPDATE gallery_items SET cat = ?, caption = ? WHERE id = ?', [$cat, mb_substr(trim((string) ($row['caption'] ?? '')), 0, 120), (int) $id]);
            }
            if (isset($_POST['remove'])) {
                q('DELETE FROM gallery_items WHERE id = ?', [(int) $_POST['remove']]);
                flash('success', 'Photo retirée de la galerie (elle reste dans la médiathèque).');
            } elseif (isset($_POST['move'])) {
                [$id, $dir] = array_pad(explode(':', (string) $_POST['move']), 2, '');
                $pos = array_search((int) $id, array_map('intval', $items), true);
                $to = $dir === 'up' ? $pos - 1 : $pos + 1;
                if ($pos !== false && isset($items[$to])) {
                    [$items[$pos], $items[$to]] = [$items[$to], $items[$pos]];
                }
                $back = $self . '#g-' . (int) $id;
            } else {
                flash('success', 'Galerie enregistrée.');
            }
            foreach (array_values($items) as $i => $id) {
                q('UPDATE gallery_items SET sort = ? WHERE id = ?', [$i + 1, (int) $id]);
            }
        }
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        log_error('admin/photos', $e);
        flash('error', 'Une erreur est survenue. Réessayez.');
    }
    redirect($back);
}

$choose = (string) ($_GET['choisir'] ?? '');
$addGallery = ($_GET['ajouter'] ?? '') === 'galerie';
$customs = slot_customs();

/* ---------- Choisir une photo pour un emplacement / ajouter à la galerie ---------- */
if (isset(SITE_SLOTS[$choose]) || $addGallery) {
    $media = media_all();
    if ($addGallery) {
        $inGallery = array_map('intval', array_column(q('SELECT media_id FROM gallery_items')->fetchAll(), 'media_id'));
        page_header('Ajouter à la galerie', ['admin' => true]);
    } else {
        [$sec, $label, , , $format] = SITE_SLOTS[$choose];
        [$curUrl, , , $curId] = slot_image($choose, $customs);
        page_header('Changer une photo', ['admin' => true]);
    }
    ?>
    <p class="crumbs"><a href="<?= $self ?>#<?= $addGallery ? 'galerie' : e($sec) ?>">← Photos du site</a></p>
    <div class="page-head">
      <span class="eyebrow"><?= $addGallery ? 'Page Galerie' : e(SLOT_SECTIONS[$sec][0]) ?></span>
      <h1><?= $addGallery ? 'Ajouter des photos à la galerie' : 'Changer : ' . e($label) ?></h1>
      <?php if (!$addGallery): ?><p class="muted">Format conseillé : <?= e($format) ?>. La photo est recadrée automatiquement.</p><?php endif; ?>
    </div>
    <form method="post" enctype="multipart/form-data" class="stack-lg" data-upload-form>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $addGallery ? 'gallery_add' : 'slot' ?>">
      <?php if (!$addGallery): ?><input type="hidden" name="slot" value="<?= e($choose) ?>"><?php endif; ?>

      <section class="card stack">
        <h2 class="block-title"><?= $addGallery ? 'Envoyer de nouvelles photos' : 'Envoyer une nouvelle photo' ?></h2>
        <div class="field">
          <label for="up"><?= $addGallery ? 'Photos' : 'Photo' ?> <span class="opt">(JPG, PNG ou WEBP — elle est aussi ajoutée à la médiathèque)</span></label>
          <input id="up" name="<?= $addGallery ? 'photos[]' : 'photo' ?>" type="file" accept="image/jpeg,image/png,image/webp"<?= $addGallery ? ' multiple' : '' ?> data-resize>
        </div>
        <?php if ($addGallery): ?>
          <div class="field">
            <label for="cat">Style</label>
            <select id="cat" name="cat"><?php foreach (GALLERY_CATS as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select>
            <span class="help">Vous pourrez changer le style et ajouter une légende ensuite.</span>
          </div>
        <?php endif; ?>
      </section>

      <section class="card stack">
        <h2 class="block-title"><?= $addGallery ? '… ou cochez des photos de la médiathèque' : '… ou choisissez dans la médiathèque' ?></h2>
        <?php if (!$media): ?>
          <p class="muted">La médiathèque est vide.</p>
        <?php else: ?>
          <div class="media-grid media-pick">
            <?php foreach ($media as $m): $id = (int) $m['id']; ?>
              <div class="media-choice">
                <?php if ($addGallery): ?>
                  <input type="checkbox" name="media_ids[]" value="<?= $id ?>" id="m<?= $id ?>">
                <?php else: ?>
                  <input type="radio" name="media_id" value="<?= $id ?>" id="m<?= $id ?>"<?= ($curId === $id || (!$curId && $m['url'] === $curUrl)) ? ' checked' : '' ?>>
                <?php endif; ?>
                <label for="m<?= $id ?>">
                  <img src="<?= e($m['thumb_url']) ?>" alt="" loading="lazy">
                  <span class="media-meta"><?= e($m['alt'] ?: 'Sans description') ?><?= $addGallery && in_array($id, $inGallery, true) ? ' · déjà dans la galerie' : '' ?></span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <div class="form-nav">
        <a class="btn btn-outline" href="<?= $self ?>">Annuler</a>
        <div class="right"><span class="form-hint" data-upload-status aria-live="polite"></span>
          <button class="btn btn-primary" type="submit"><?= $addGallery ? 'Ajouter à la galerie' : 'Utiliser cette photo' ?></button></div>
      </div>
    </form>
    <?php
    page_footer(['/espace/assets/admin.js']);
    exit;
}

/* ---------- Vue d'ensemble ---------- */
$gallery = gallery_items();
page_header('Photos du site', ['admin' => true]);
?>
<div class="page-head page-head-row">
  <div>
    <span class="eyebrow">Espace salon</span>
    <h1>Photos du site</h1>
    <p class="muted">Remplacez la photo de chaque section de l'accueil et gérez la page Galerie. Les changements sont visibles immédiatement.</p>
  </div>
  <a class="btn btn-outline" href="/espace/admin/medias.php">Médiathèque →</a>
</div>

<nav class="chip-row photo-toc" aria-label="Sections">
  <?php foreach (SLOT_SECTIONS as $key => [$title]): ?><a class="chip-link" href="#<?= e($key) ?>"><?= e(str_replace('Accueil — ', '', $title)) ?></a><?php endforeach; ?>
  <a class="chip-link" href="#galerie">Page Galerie</a>
</nav>

<?php foreach (SLOT_SECTIONS as $key => [$title, $hint]): ?>
  <section class="card stack" id="<?= e($key) ?>">
    <div class="page-head-row">
      <div><h2 class="block-title"><?= e($title) ?></h2><p class="muted small"><?= e($hint) ?></p></div>
      <a class="link-arrow" href="/<?= $key === 'hero' ? '' : '#' . e($key) ?>">Voir sur le site</a>
    </div>
    <div class="slot-grid">
      <?php foreach (SITE_SLOTS as $slot => [$sec, $label, , , $format]): if ($sec !== $key) continue; [$url, $alt, $custom, , $thumb] = slot_image($slot, $customs); ?>
        <figure class="slot-card">
          <img src="<?= e($thumb) ?>" alt="<?= e($alt) ?>" loading="lazy">
          <figcaption>
            <strong><?= e($label) ?></strong>
            <span class="media-meta"><?= $custom ? 'Photo personnalisée' : 'Photo d\'origine' ?> · <?= e($format) ?></span>
            <div class="btn-row nowrap">
              <a class="btn btn-primary btn-sm" href="<?= $self ?>?choisir=<?= e($slot) ?>">Changer</a>
              <?php if ($custom): ?>
                <form method="post" data-confirm="Remettre la photo d'origine ?"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="slot" value="<?= e($slot) ?>">
                  <button class="btn btn-outline btn-sm" type="submit">Rétablir</button></form>
              <?php endif; ?>
            </div>
          </figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>

<section class="card stack" id="galerie">
  <div class="page-head-row">
    <div><h2 class="block-title">Page Galerie</h2><p class="muted small"><?= count($gallery) ?> photo<?= count($gallery) > 1 ? 's' : '' ?> · la première de la liste s'affiche en premier.</p></div>
    <div class="btn-row"><a class="link-arrow" href="/galerie.html">Voir sur le site</a><a class="btn btn-primary btn-sm" href="<?= $self ?>?ajouter=galerie">Ajouter des photos</a></div>
  </div>
  <?php if (!$gallery): ?>
    <p class="muted">La galerie est vide. Ajoutez des photos pour qu'elle s'affiche.</p>
  <?php else: ?>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="gallery_save">
    <button class="sr-only" type="submit" tabindex="-1" aria-hidden="true">Enregistrer</button>
    <ol class="gallery-admin">
      <?php foreach ($gallery as $i => $g): $id = (int) $g['id']; ?>
        <li id="g-<?= $id ?>">
          <img src="<?= e($g['thumb_url']) ?>" alt="" loading="lazy">
          <div class="g-fields">
            <label class="sr-only" for="cap-<?= $id ?>">Légende</label>
            <input id="cap-<?= $id ?>" name="item[<?= $id ?>][caption]" maxlength="120" placeholder="Légende (ex. Knotless braids)" value="<?= e($g['caption']) ?>">
            <label class="sr-only" for="cat-<?= $id ?>">Style</label>
            <select id="cat-<?= $id ?>" name="item[<?= $id ?>][cat]"><?php foreach (GALLERY_CATS as $k => $v): ?><option value="<?= e($k) ?>"<?= $g['cat'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
          </div>
          <div class="g-actions">
            <button class="btn btn-outline btn-sm" type="submit" name="move" value="<?= $id ?>:up" aria-label="Monter"<?= $i === 0 ? ' disabled' : '' ?>>↑</button>
            <button class="btn btn-outline btn-sm" type="submit" name="move" value="<?= $id ?>:down" aria-label="Descendre"<?= $i === count($gallery) - 1 ? ' disabled' : '' ?>>↓</button>
            <button class="btn btn-danger-outline btn-sm" type="submit" name="remove" value="<?= $id ?>" data-confirm="Retirer cette photo de la galerie ? Elle reste dans la médiathèque.">Retirer</button>
          </div>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="btn-row"><button class="btn btn-primary" type="submit">Enregistrer les légendes et styles</button></div>
  </form>
  <?php endif; ?>
</section>
<?php page_footer(['/espace/assets/admin.js']);
