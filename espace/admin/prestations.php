<?php
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';

require_admin();

if (is_post()) {
    require_post_csrf();
    if (($_POST['action'] ?? '') === 'supprimer') {
        $sv = q('SELECT * FROM services WHERE id = ? AND archived = 0', [(int) ($_POST['id'] ?? 0)])->fetch();
        if ($sv) {
            $used = (int) q('SELECT COUNT(*) FROM appointments WHERE service_id = ?', [$sv['id']])->fetchColumn();
            if ($used) {
                // Des rendez-vous y font référence : on la retire de partout en gardant l'historique
                q('UPDATE services SET active = 0, archived = 1 WHERE id = ?', [$sv['id']]);
            } else {
                q('DELETE FROM services WHERE id = ?', [$sv['id']]);
            }
            flash('success', '« ' . $sv['name'] . ' » supprimée.' . ($used ? ' Les rendez-vous déjà pris pour cette prestation sont conservés.' : ''));
        }
        redirect('/espace/admin/prestations.php' . ($sv ? '#cat-' . $sv['category'] : ''));
    }
    $cat = (string) ($_POST['category'] ?? '');
    $name = post_str('name', 120);
    $price = post_str('price_label', 60);
    $dur = max(15, min(720, (int) ($_POST['duration_min'] ?? 0)));
    $active = empty($_POST['active']) ? 0 : 1;
    if (!isset(CATEGORIES[$cat]) || mb_strlen($name) < 2) {
        flash('error', 'Indiquez une catégorie et un nom.');
    } elseif (($_POST['action'] ?? '') === 'ajouter') {
        q('INSERT INTO services (category, name, price_label, duration_min, active, sort) VALUES (?,?,?,?,1,?)', [$cat, $name, $price, $dur, (int) q('SELECT COALESCE(MAX(sort),0)+1 FROM services')->fetchColumn()]);
        flash('success', $name . ' ajoutée.');
    } else {
        q('UPDATE services SET category = ?, name = ?, price_label = ?, duration_min = ?, active = ? WHERE id = ?', [$cat, $name, $price, $dur, $active, (int) ($_POST['id'] ?? 0)]);
        flash('success', $name . ' mise à jour.');
    }
    redirect('/espace/admin/prestations.php#cat-' . $cat);
}

$services = q("SELECT * FROM services WHERE archived = 0 ORDER BY FIELD(category, 'femmes', 'enfants', 'hommes'), sort, name")->fetchAll();
$byCat = [];
foreach ($services as $s) {
    $byCat[$s['category']][] = $s;
}

function cat_select(string $id, string $selected): string
{
    $h = '<select id="' . e($id) . '" name="category">';
    foreach (CATEGORIES as $k => $l) {
        $h .= '<option value="' . e($k) . '"' . ($k === $selected ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return $h . '</select>';
}

page_header('Prestations', ['admin' => true]);
?>
<div class="page-head"><span class="eyebrow">Espace salon</span><h1>Prestations</h1>
  <p class="muted">La <strong>durée</strong> sert à calculer les créneaux : prévoyez le temps réel, préparation comprise. Le prix est affiché à titre indicatif.</p></div>

<?php foreach (CATEGORIES as $cat => $label): ?>
<section class="card" id="cat-<?= e($cat) ?>">
  <h2 class="block-title"><?= e($label) ?></h2>
  <div class="svc-rows">
    <div class="svc-row svc-head" aria-hidden="true"><span>Nom</span><span>Catégorie</span><span>Prix affiché</span><span>Durée (min)</span><span>En ligne</span><span></span><span></span></div>
    <?php foreach ($byCat[$cat] ?? [] as $s): $id = (int) $s['id']; ?>
      <form method="post" class="svc-row<?= $s['active'] ? '' : ' is-off' ?>" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="modifier"><input type="hidden" name="id" value="<?= $id ?>">
        <label class="sr-only" for="sn<?= $id ?>">Nom</label><input id="sn<?= $id ?>" name="name" value="<?= e($s['name']) ?>" maxlength="120">
        <label class="sr-only" for="sc<?= $id ?>">Catégorie</label><?= cat_select('sc' . $id, $s['category']) ?>
        <label class="sr-only" for="sp<?= $id ?>">Prix affiché</label><input id="sp<?= $id ?>" name="price_label" value="<?= e($s['price_label']) ?>" maxlength="60" placeholder="dès 80 $">
        <label class="sr-only" for="sd<?= $id ?>">Durée en minutes</label><input id="sd<?= $id ?>" name="duration_min" type="number" min="15" max="720" step="15" value="<?= (int) $s['duration_min'] ?>">
        <label class="check-inline"><input type="checkbox" name="active" value="1"<?= $s['active'] ? ' checked' : '' ?>><span class="sr-only">Réservable en ligne</span></label>
        <button class="btn btn-outline btn-sm" type="submit">Enregistrer</button>
        <button class="btn btn-danger-outline btn-sm" type="submit" name="action" value="supprimer" formnovalidate data-confirm="Supprimer la prestation « <?= e($s['name']) ?> » ? Pour la retirer temporairement, décochez plutôt « En ligne ».">Supprimer</button>
      </form>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>

<section class="card">
  <h2 class="block-title">Ajouter une prestation</h2>
  <form method="post" class="svc-row svc-new" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="ajouter">
    <div class="field"><label for="new-n">Nom</label><input id="new-n" name="name" maxlength="120" required></div>
    <div class="field"><label for="new-c">Catégorie</label><?= cat_select('new-c', 'femmes') ?></div>
    <div class="field"><label for="new-p">Prix affiché</label><input id="new-p" name="price_label" maxlength="60" placeholder="dès 80 $"></div>
    <div class="field"><label for="new-d">Durée (min)</label><input id="new-d" name="duration_min" type="number" min="15" max="720" step="15" value="120"></div>
    <button class="btn btn-primary" type="submit">Ajouter</button>
  </form>
</section>
<?php page_footer(['/espace/assets/admin.js']);
