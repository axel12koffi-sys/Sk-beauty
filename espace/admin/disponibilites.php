<?php
/* Coiffeuses, horaires de la semaine et blocages (congés, pauses, rendez-vous perso). */
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/booking.php';

require_admin();
$daysFr = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 0 => 'Dimanche'];

if (is_post()) {
    require_post_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'ajouter_coiffeuse') {
            $name = post_str('name', 80);
            if (mb_strlen($name) < 2) throw new InvalidArgumentException('Indiquez un nom.');
            q('INSERT INTO stylists (name, sort) VALUES (?, ?)', [$name, (int) q('SELECT COALESCE(MAX(sort),0)+1 FROM stylists')->fetchColumn()]);
            $sid = (int) db()->lastInsertId();
            for ($d = 0; $d <= 6; $d++) {
                q('INSERT INTO stylist_hours (stylist_id, weekday, start_time, end_time) VALUES (?,?,?,?)', [$sid, $d, '09:00:00', '20:00:00']);
            }
            flash('success', $name . ' est ajoutée, avec les horaires 9 h – 20 h. Ajustez-les ci-dessous.');
        } elseif ($action === 'horaires') {
            $sid = (int) ($_POST['stylist_id'] ?? 0);
            $st = q('SELECT * FROM stylists WHERE id = ?', [$sid])->fetch();
            if (!$st) throw new InvalidArgumentException('Coiffeuse introuvable.');
            $name = post_str('name', 80) ?: $st['name'];
            q('UPDATE stylists SET name = ?, active = ? WHERE id = ?', [$name, empty($_POST['active']) ? 0 : 1, $sid]);
            db()->beginTransaction();
            q('DELETE FROM stylist_hours WHERE stylist_id = ?', [$sid]);
            foreach (array_keys($daysFr) as $d) {
                if (empty($_POST['open'][$d])) continue;
                foreach ([1, 2] as $n) {
                    $s = (string) ($_POST["start$n"][$d] ?? '');
                    $e = (string) ($_POST["end$n"][$d] ?? '');
                    if (preg_match('/^\d{2}:\d{2}$/', $s) && preg_match('/^\d{2}:\d{2}$/', $e) && $s < $e) {
                        q('INSERT INTO stylist_hours (stylist_id, weekday, start_time, end_time) VALUES (?,?,?,?)', [$sid, $d, $s . ':00', $e . ':00']);
                    }
                }
            }
            db()->commit();
            flash('success', 'Horaires de ' . $name . ' enregistrés.');
        } elseif ($action === 'bloquer') {
            $sid = (int) ($_POST['stylist_id'] ?? 0) ?: null;
            $d1 = post_str('start_date', 10);
            $d2 = post_str('end_date', 10) ?: $d1;
            $allDay = !empty($_POST['all_day']);
            $t1 = $allDay ? '00:00' : post_str('start_time', 5);
            $t2 = $allDay ? '23:59' : post_str('end_time', 5);
            $start = strtotime("$d1 $t1");
            $end = strtotime("$d2 $t2");
            if (!$start || !$end || $end <= $start) throw new InvalidArgumentException('Vérifiez les dates et heures du blocage.');
            q('INSERT INTO blocks (stylist_id, starts_at, ends_at, reason) VALUES (?,?,?,?)', [$sid, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), post_str('reason', 190)]);
            $conflicts = (int) q("SELECT COUNT(*) FROM appointments WHERE status = 'confirmed' AND starts_at < ? AND ends_at > ?" . ($sid ? ' AND stylist_id = ?' : ''),
                array_merge([date('Y-m-d H:i:s', $end), date('Y-m-d H:i:s', $start)], $sid ? [$sid] : []))->fetchColumn();
            flash($conflicts ? 'info' : 'success', 'Période bloquée.' . ($conflicts ? " Attention : $conflicts rendez-vous déjà confirmé(s) sur cette période, à déplacer ou annuler depuis l'agenda." : ''));
        } elseif ($action === 'debloquer') {
            q('DELETE FROM blocks WHERE id = ?', [(int) ($_POST['block_id'] ?? 0)]);
            flash('success', 'Blocage supprimé : les créneaux sont de nouveau réservables.');
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        flash('error', $e instanceof PDOException ? 'Une erreur est survenue.' : $e->getMessage());
    }
    redirect('/espace/admin/disponibilites.php');
}

$stylists = q('SELECT * FROM stylists ORDER BY active DESC, sort, name')->fetchAll();
$hours = [];
foreach (q('SELECT * FROM stylist_hours ORDER BY start_time')->fetchAll() as $h) {
    $hours[$h['stylist_id']][$h['weekday']][] = $h;
}
$blocks = q('SELECT b.*, st.name AS stylist_name FROM blocks b LEFT JOIN stylists st ON st.id = b.stylist_id WHERE b.ends_at > NOW() ORDER BY b.starts_at')->fetchAll();

page_header('Disponibilités', ['admin' => true]);
?>
<div class="page-head"><span class="eyebrow">Espace salon</span><h1>Disponibilités</h1>
  <p class="muted">Les clientes ne voient que les créneaux compris dans ces horaires, hors blocages et rendez-vous existants.</p></div>

<section class="card">
  <h2 class="block-title">Bloquer une période</h2>
  <p class="help">Congé, formation, pause, rendez-vous personnel… Les créneaux concernés disparaissent de la réservation en ligne.</p>
  <form method="post" class="block-form" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="bloquer">
    <div class="field"><label for="b-stylist">Pour</label>
      <select id="b-stylist" name="stylist_id"><option value="0">Tout le salon</option>
        <?php foreach ($stylists as $st): ?><option value="<?= (int) $st['id'] ?>"><?= e($st['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="b-d1">Du</label><input id="b-d1" name="start_date" type="date" required min="<?= date('Y-m-d') ?>"></div>
    <div class="field"><label for="b-t1">à</label><input id="b-t1" name="start_time" type="time" value="09:00"></div>
    <div class="field"><label for="b-d2">Au</label><input id="b-d2" name="end_date" type="date" min="<?= date('Y-m-d') ?>"></div>
    <div class="field"><label for="b-t2">à</label><input id="b-t2" name="end_time" type="time" value="20:00"></div>
    <div class="field"><label for="b-reason">Motif <span class="opt">(interne)</span></label><input id="b-reason" name="reason" maxlength="190" placeholder="Ex. congé"></div>
    <label class="check-inline"><input type="checkbox" name="all_day" value="1"> Journées entières</label>
    <button class="btn btn-primary" type="submit">Bloquer</button>
  </form>
  <?php if ($blocks): ?>
    <table class="data-table">
      <thead><tr><th>Période</th><th>Pour</th><th>Motif</th><th><span class="sr-only">Action</span></th></tr></thead>
      <tbody>
        <?php foreach ($blocks as $b): ?>
          <tr>
            <td><?= e(fr_date($b['starts_at'])) ?> → <?= e(fr_date($b['ends_at'])) ?></td>
            <td><?= e($b['stylist_name'] ?: 'Tout le salon') ?></td>
            <td><?= e($b['reason'] ?: '—') ?></td>
            <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="debloquer"><input type="hidden" name="block_id" value="<?= (int) $b['id'] ?>"><button class="btn btn-outline btn-sm" type="submit">Supprimer</button></form></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <p class="muted small">Aucune période bloquée à venir.</p>
  <?php endif; ?>
</section>

<?php foreach ($stylists as $st): $sid = (int) $st['id']; ?>
<section class="card">
  <form method="post" class="stack" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="horaires"><input type="hidden" name="stylist_id" value="<?= $sid ?>">
    <div class="card-head">
      <div class="field field-inline"><label for="n<?= $sid ?>">Coiffeuse</label><input id="n<?= $sid ?>" name="name" value="<?= e($st['name']) ?>" maxlength="80"></div>
      <label class="check-inline"><input type="checkbox" name="active" value="1"<?= $st['active'] ? ' checked' : '' ?>> Réservable en ligne</label>
    </div>
    <div class="hours-table" role="table" aria-label="Horaires de <?= e($st['name']) ?>">
      <div class="hours-row hours-head" role="row"><span role="columnheader">Jour</span><span role="columnheader">Plage 1</span><span role="columnheader">Plage 2 <span class="opt">(facultatif)</span></span></div>
      <?php foreach ($daysFr as $d => $label):
          $ranges = $hours[$sid][$d] ?? [];
          $open = (bool) $ranges;
          $r1 = $ranges[0] ?? ['start_time' => '09:00:00', 'end_time' => '20:00:00'];
          $r2 = $ranges[1] ?? null;
      ?>
        <div class="hours-row" role="row" data-day-row>
          <label class="check-inline" role="cell"><input type="checkbox" name="open[<?= $d ?>]" value="1" data-day-toggle<?= $open ? ' checked' : '' ?>> <?= $label ?></label>
          <span class="time-range" role="cell">
            <input type="time" name="start1[<?= $d ?>]" value="<?= e(substr($r1['start_time'], 0, 5)) ?>" aria-label="<?= $label ?> début"> –
            <input type="time" name="end1[<?= $d ?>]" value="<?= e(substr($r1['end_time'], 0, 5)) ?>" aria-label="<?= $label ?> fin">
          </span>
          <span class="time-range" role="cell">
            <input type="time" name="start2[<?= $d ?>]" value="<?= e($r2 ? substr($r2['start_time'], 0, 5) : '') ?>" aria-label="<?= $label ?> début plage 2"> –
            <input type="time" name="end2[<?= $d ?>]" value="<?= e($r2 ? substr($r2['end_time'], 0, 5) : '') ?>" aria-label="<?= $label ?> fin plage 2">
          </span>
        </div>
      <?php endforeach; ?>
    </div>
    <div><button class="btn btn-primary" type="submit">Enregistrer les horaires</button></div>
  </form>
</section>
<?php endforeach; ?>

<section class="card">
  <h2 class="block-title">Ajouter une coiffeuse</h2>
  <form method="post" class="inline-form" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="ajouter_coiffeuse">
    <div class="field"><label for="new-name">Nom</label><input id="new-name" name="name" maxlength="80" required></div>
    <button class="btn btn-outline" type="submit">Ajouter</button>
  </form>
</section>
<?php page_footer(['/espace/assets/admin.js']);
