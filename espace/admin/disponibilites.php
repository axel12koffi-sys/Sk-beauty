<?php
/* Disponibilités : créneaux d'une journée, périodes bloquées, horaires de la semaine, coiffeuses. */
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/booking.php';
require dirname(__DIR__) . '/lib/availability.php';

require_admin();
$self = '/espace/admin/disponibilites.php';

if (is_post()) {
    require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $back = $self;
    try {
        /* ---------- Journée : créneaux ---------- */
        if (str_starts_with($action, 'jour_')) {
            $sid = (int) ($_POST['stylist_id'] ?? 0);
            $date = post_str('date', 10);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !q('SELECT id FROM stylists WHERE id = ? AND archived = 0', [$sid])->fetch()) {
                throw new InvalidArgumentException('Choisissez un jour et une coiffeuse.');
            }
            $back = $self . '?' . http_build_query(['jour' => $date, 'coiffeuse' => $sid]) . '#journee';
            $step = max(5, setting_int('slot_step')) * 60;
            $dayStart = strtotime($date . ' 00:00:00');
            $slots = day_slots($sid, $date);
            $picked = array_values(array_intersect(array_map('strval', (array) ($_POST['slots'] ?? [])), array_keys($slots)));

            if ($action === 'jour_bloquer' || $action === 'jour_debloquer') {
                $want = $action === 'jour_bloquer' ? 'free' : 'blocked';
                $ts = [];
                foreach ($picked as $k) {
                    if ($slots[$k]['state'] === $want) {
                        $ts[] = $slots[$k]['ts'];
                    }
                }
                if (!$ts) {
                    throw new InvalidArgumentException($want === 'free' ? 'Cochez au moins un créneau libre à bloquer.' : 'Cochez au moins un créneau bloqué à débloquer.');
                }
                foreach (merge_slots($ts, $step) as [$s, $e]) {
                    $want === 'free' ? block_range($sid, $s, $e, 'Créneau bloqué') : unblock_range($sid, $s, $e);
                }
                flash('success', count($ts) . ' créneau' . (count($ts) > 1 ? 'x' : '') . ($want === 'free' ? ' bloqué' : ' débloqué') . (count($ts) > 1 ? 's.' : '.'));
            } elseif ($action === 'jour_bloquer_tout') {
                block_range($sid, $dayStart, $dayStart + 86400, 'Journée bloquée');
                $booked = count(array_filter($slots, fn($x) => $x['state'] === 'booked'));
                flash($booked ? 'info' : 'success', 'Journée bloquée.' . ($booked ? ' Les rendez-vous déjà pris ce jour-là sont maintenus : déplacez-les ou annulez-les depuis l\'agenda si besoin.' : ''));
            } elseif ($action === 'jour_debloquer_tout') {
                unblock_range($sid, $dayStart, $dayStart + 86400);
                flash('success', 'Journée débloquée.');
            } elseif ($action === 'jour_ouvrir') {
                $t1 = post_str('start_time', 5);
                $t2 = post_str('end_time', 5);
                if (!preg_match('/^\d{2}:\d{2}$/', $t1) || !preg_match('/^\d{2}:\d{2}$/', $t2) || $t1 >= $t2) {
                    throw new InvalidArgumentException('Indiquez une heure de début et une heure de fin.');
                }
                q('INSERT INTO date_hours (stylist_id, day, start_time, end_time) VALUES (?,?,?,?)', [$sid, $date, $t1 . ':00', $t2 . ':00']);
                flash('success', 'Créneaux ajoutés de ' . $t1 . ' à ' . $t2 . '.');
            } elseif ($action === 'jour_retirer_ouverture') {
                q('DELETE FROM date_hours WHERE id = ? AND stylist_id = ?', [(int) ($_POST['opening_id'] ?? 0), $sid]);
                flash('success', 'Créneaux ajoutés retirés.');
            }

        /* ---------- Périodes bloquées ---------- */
        } elseif ($action === 'bloquer') {
            $back = $self . '#periodes';
            $sid = (int) ($_POST['stylist_id'] ?? 0) ?: null;
            $d1 = post_str('start_date', 10);
            $d2 = post_str('end_date', 10) ?: $d1;
            $allDay = !empty($_POST['all_day']);
            $start = strtotime($d1 . ' ' . ($allDay ? '00:00' : post_str('start_time', 5)));
            $end = $allDay ? strtotime($d2 . ' 00:00') + 86400 : strtotime($d2 . ' ' . post_str('end_time', 5));
            if (!$start || !$end || $end <= $start) {
                throw new InvalidArgumentException('Vérifiez les dates et heures du blocage.');
            }
            block_range($sid, $start, $end, post_str('reason', 190));
            $conflicts = (int) q("SELECT COUNT(*) FROM appointments WHERE status = 'confirmed' AND starts_at < ? AND ends_at > ?" . ($sid ? ' AND stylist_id = ?' : ''),
                array_merge([dt($end), dt($start)], $sid ? [$sid] : []))->fetchColumn();
            flash($conflicts ? 'info' : 'success', 'Période bloquée.' . ($conflicts ? " Attention : $conflicts rendez-vous déjà confirmé(s) sur cette période, à déplacer ou annuler depuis l'agenda." : ''));
        } elseif ($action === 'debloquer') {
            $back = $self . '#periodes';
            q('DELETE FROM blocks WHERE id = ?', [(int) ($_POST['block_id'] ?? 0)]);
            flash('success', 'Période débloquée : les créneaux sont de nouveau réservables.');

        /* ---------- Coiffeuses ---------- */
        } elseif ($action === 'ajouter_coiffeuse') {
            $name = post_str('name', 80);
            if (mb_strlen($name) < 2) {
                throw new InvalidArgumentException('Indiquez un nom.');
            }
            q('INSERT INTO stylists (name, sort) VALUES (?, ?)', [$name, (int) q('SELECT COALESCE(MAX(sort),0)+1 FROM stylists')->fetchColumn()]);
            $sid = (int) db()->lastInsertId();
            for ($d = 1; $d <= 6; $d++) {
                q('INSERT INTO stylist_hours (stylist_id, weekday, start_time, end_time) VALUES (?,?,?,?)', [$sid, $d, '09:00:00', '18:00:00']);
            }
            flash('success', $name . ' est ajoutée, avec les horaires du lundi au samedi, 9 h – 18 h. Ajustez-les ci-dessous.');
            $back = $self . '#c-' . $sid;
        } elseif ($action === 'horaires') {
            $sid = (int) ($_POST['stylist_id'] ?? 0);
            $st = q('SELECT * FROM stylists WHERE id = ? AND archived = 0', [$sid])->fetch();
            if (!$st) {
                throw new InvalidArgumentException('Coiffeuse introuvable.');
            }
            $back = $self . '#c-' . $sid;
            $name = post_str('name', 80) ?: $st['name'];
            $rows = [];
            foreach (array_keys(DAYS_FR) as $d) {
                if (empty($_POST['open'][$d])) {
                    continue;
                }
                $ranges = [];
                foreach ((array) ($_POST['r'][$d] ?? []) as $r) {
                    $s = (string) ($r['s'] ?? '');
                    $e = (string) ($r['e'] ?? '');
                    if ($s === '' && $e === '') {
                        continue;
                    }
                    if (!preg_match('/^\d{2}:\d{2}$/', $s) || !preg_match('/^\d{2}:\d{2}$/', $e) || $s >= $e) {
                        throw new InvalidArgumentException(DAYS_FR[$d] . ' : chaque plage doit avoir une heure de début avant l\'heure de fin.');
                    }
                    $ranges[] = [$s, $e];
                }
                sort($ranges);
                // Fusionne les plages qui se chevauchent
                $merged = [];
                foreach ($ranges as [$s, $e]) {
                    $n = count($merged);
                    if ($n && $s <= $merged[$n - 1][1]) {
                        $merged[$n - 1][1] = max($merged[$n - 1][1], $e);
                    } else {
                        $merged[] = [$s, $e];
                    }
                }
                foreach ($merged as [$s, $e]) {
                    $rows[] = [$d, $s . ':00', $e . ':00'];
                }
            }
            db()->beginTransaction();
            q('UPDATE stylists SET name = ?, active = ? WHERE id = ?', [$name, empty($_POST['active']) ? 0 : 1, $sid]);
            q('DELETE FROM stylist_hours WHERE stylist_id = ?', [$sid]);
            foreach ($rows as [$d, $s, $e]) {
                q('INSERT INTO stylist_hours (stylist_id, weekday, start_time, end_time) VALUES (?,?,?,?)', [$sid, $d, $s, $e]);
            }
            db()->commit();
            flash('success', 'Horaires de ' . $name . ' enregistrés.');
        } elseif ($action === 'supprimer_coiffeuse') {
            $sid = (int) ($_POST['stylist_id'] ?? 0);
            $st = q('SELECT * FROM stylists WHERE id = ? AND archived = 0', [$sid])->fetch();
            if (!$st) {
                throw new InvalidArgumentException('Coiffeuse introuvable.');
            }
            $upcoming = (int) q("SELECT COUNT(*) FROM appointments WHERE stylist_id = ? AND ends_at > NOW() AND status IN ('confirmed','pending_payment')", [$sid])->fetchColumn();
            if ($upcoming) {
                $back = $self . '#c-' . $sid;
                throw new InvalidArgumentException($st['name'] . ' a encore ' . $upcoming . ' rendez-vous à venir : déplacez-les vers une autre coiffeuse ou annulez-les depuis l\'agenda, puis supprimez-la.');
            }
            $history = (int) q('SELECT COUNT(*) FROM appointments WHERE stylist_id = ?', [$sid])->fetchColumn();
            if ($history) {
                // Historique conservé : la fiche disparaît de partout mais les anciens rendez-vous gardent son nom
                q('UPDATE stylists SET active = 0, archived = 1 WHERE id = ?', [$sid]);
                q('DELETE FROM stylist_hours WHERE stylist_id = ?', [$sid]);
                q('DELETE FROM date_hours WHERE stylist_id = ?', [$sid]);
                q('DELETE FROM blocks WHERE stylist_id = ?', [$sid]);
            } else {
                q('DELETE FROM stylists WHERE id = ?', [$sid]);
            }
            $left = (int) q('SELECT COUNT(*) FROM stylists WHERE active = 1 AND archived = 0')->fetchColumn();
            flash($left ? 'success' : 'info', $st['name'] . ' a été supprimée.' . ($left ? '' : ' Plus aucune coiffeuse n\'est réservable : la réservation en ligne est fermée jusqu\'à l\'ajout d\'une coiffeuse.'));
        }
    } catch (InvalidArgumentException $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        log_error('admin/disponibilites', $e);
        flash('error', 'Une erreur est survenue. Réessayez.');
    }
    redirect($back);
}

$stylists = admin_stylists();
$hours = [];
foreach (q('SELECT * FROM stylist_hours ORDER BY start_time')->fetchAll() as $h) {
    $hours[$h['stylist_id']][$h['weekday']][] = $h;
}
$blocks = q('SELECT b.*, st.name AS stylist_name FROM blocks b LEFT JOIN stylists st ON st.id = b.stylist_id WHERE b.ends_at > NOW() ORDER BY b.starts_at')->fetchAll();

// Journée affichée
$day = isset($_GET['jour']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['jour']) && strtotime($_GET['jour']) ? (string) $_GET['jour'] : date('Y-m-d');
$daySid = get_int('coiffeuse');
$ids = array_map('intval', array_column($stylists, 'id'));
if (!in_array($daySid, $ids, true)) {
    $daySid = $ids[0] ?? 0;
}
$slots = $daySid ? day_slots($daySid, $day) : [];
$openings = $daySid ? q('SELECT * FROM date_hours WHERE stylist_id = ? AND day = ? ORDER BY start_time', [$daySid, $day])->fetchAll() : [];
$weekly = $daySid ? ($hours[$daySid][(int) date('w', strtotime($day))] ?? []) : [];
$counts = array_count_values(array_column($slots, 'state'));
$dayLabel = fr_date($day . ' 00:00:00', false);
$dq = fn(string $d, int $s) => $self . '?' . http_build_query(['jour' => $d, 'coiffeuse' => $s]) . '#journee';

page_header('Disponibilités', ['admin' => true]);
?>
<div class="page-head">
  <span class="eyebrow">Espace salon</span>
  <h1>Disponibilités</h1>
  <p class="muted">Les clientes ne voient que les créneaux libres : compris dans les horaires, hors blocages et rendez-vous existants.</p>
</div>

<nav class="chip-row photo-toc" aria-label="Sections">
  <a class="chip-link" href="#journee">Gérer une journée</a>
  <a class="chip-link" href="#periodes">Périodes bloquées</a>
  <a class="chip-link" href="#horaires">Horaires de la semaine</a>
  <a class="chip-link" href="#ajouter">Ajouter une coiffeuse</a>
</nav>

<?php if (!$stylists): ?>
  <div class="alert alert-info">Aucune coiffeuse : ajoutez-en une en bas de la page pour ouvrir la réservation.</div>
<?php else: ?>

<!-- ---------- Journée ---------- -->
<section class="card stack" id="journee">
  <div class="page-head-row">
    <div>
      <h2 class="block-title">Gérer une journée</h2>
      <p class="muted small">Cochez des créneaux pour les bloquer ou les débloquer, ou ajoutez des créneaux en dehors des horaires habituels.</p>
    </div>
  </div>

  <form method="get" class="day-nav" action="<?= $self ?>#journee">
    <?php if (count($stylists) > 1): ?>
      <div class="field"><label for="j-sty">Coiffeuse</label>
        <select id="j-sty" name="coiffeuse" data-autosubmit><?php foreach ($stylists as $st): ?><option value="<?= (int) $st['id'] ?>"<?= (int) $st['id'] === $daySid ? ' selected' : '' ?>><?= e($st['name']) ?></option><?php endforeach; ?></select></div>
    <?php else: ?>
      <input type="hidden" name="coiffeuse" value="<?= $daySid ?>">
    <?php endif; ?>
    <div class="field"><label for="j-day">Jour</label><input id="j-day" type="date" name="jour" value="<?= e($day) ?>" data-autosubmit></div>
    <div class="day-arrows">
      <a class="btn btn-outline btn-sm" href="<?= e($dq(date('Y-m-d', strtotime($day . ' -1 day')), $daySid)) ?>" aria-label="Jour précédent">←</a>
      <a class="btn btn-outline btn-sm" href="<?= e($dq(date('Y-m-d'), $daySid)) ?>">Aujourd'hui</a>
      <a class="btn btn-outline btn-sm" href="<?= e($dq(date('Y-m-d', strtotime($day . ' +1 day')), $daySid)) ?>" aria-label="Jour suivant">→</a>
    </div>
    <noscript><button class="btn btn-outline btn-sm" type="submit">Afficher</button></noscript>
  </form>

  <h3 class="day-title"><?= e(ucfirst($dayLabel)) ?></h3>
  <p class="muted small">
    Horaires habituels : <?= $weekly ? e(implode(', ', array_map(fn($h) => substr($h['start_time'], 0, 5) . '–' . substr($h['end_time'], 0, 5), $weekly))) : 'fermé ce jour-là' ?>
    <?php if ($slots): ?> · <?= (int) ($counts['free'] ?? 0) ?> libre(s), <?= (int) ($counts['blocked'] ?? 0) ?> bloqué(s), <?= (int) ($counts['booked'] ?? 0) ?> réservé(s)<?php endif; ?>
  </p>

  <?php if ($slots): ?>
  <form method="post" class="stack" data-slot-form>
    <?= csrf_field() ?>
    <input type="hidden" name="stylist_id" value="<?= $daySid ?>"><input type="hidden" name="date" value="<?= e($day) ?>">
    <div class="slot-legend" aria-hidden="true"><span class="lg lg-free">Libre</span><span class="lg lg-blocked">Bloqué</span><span class="lg lg-booked">Réservé</span><span class="lg lg-past">Passé</span></div>
    <div class="slot-grid" role="group" aria-label="Créneaux du <?= e($dayLabel) ?>">
      <?php foreach ($slots as $k => $sl): $st8 = $sl['state']; $id = 'sl-' . str_replace(':', '', $k); ?>
        <?php if ($st8 === 'booked'): $a = $sl['info']; ?>
          <a class="slot-chip is-booked" href="/espace/admin/rdv.php?id=<?= (int) $a['id'] ?>" title="<?= e($a['first_name'] . ' ' . $a['last_name'] . ' · ' . $a['service_name']) ?>">
            <strong><?= e($k) ?></strong><span><?= e($a['first_name']) ?></span></a>
        <?php elseif ($st8 === 'past'): ?>
          <span class="slot-chip is-past"><strong><?= e($k) ?></strong><span>Passé</span></span>
        <?php else: ?>
          <span class="slot-chip is-<?= $st8 ?>">
            <input type="checkbox" name="slots[]" value="<?= e($k) ?>" id="<?= $id ?>" data-state="<?= $st8 ?>">
            <label for="<?= $id ?>"><strong><?= e($k) ?></strong><span><?= $st8 === 'free' ? 'Libre' : 'Bloqué' ?></span></label>
          </span>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <div class="btn-row">
      <button class="btn btn-primary" type="submit" name="action" value="jour_bloquer">Bloquer la sélection</button>
      <button class="btn btn-outline" type="submit" name="action" value="jour_debloquer">Débloquer la sélection</button>
      <span class="form-hint" data-slot-count aria-live="polite"></span>
    </div>
    <div class="btn-row">
      <button class="btn btn-outline btn-sm" type="submit" name="action" value="jour_bloquer_tout" data-confirm="Bloquer toute la journée du <?= e($dayLabel) ?> ?">Bloquer toute la journée</button>
      <?php if (($counts['blocked'] ?? 0) > 0): ?>
        <button class="btn btn-outline btn-sm" type="submit" name="action" value="jour_debloquer_tout">Débloquer toute la journée</button>
      <?php endif; ?>
    </div>
  </form>
  <?php else: ?>
    <p class="alert alert-info">Aucun créneau ce jour-là<?= $weekly ? ' (horaires trop courts pour un créneau)' : ' : la coiffeuse ne travaille pas ce jour de la semaine' ?>. Vous pouvez ajouter des créneaux exceptionnels ci-dessous.</p>
  <?php endif; ?>

  <div class="sub-block">
    <h3 class="block-subtitle">Ajouter des créneaux ce jour-là</h3>
    <p class="help">Ouverture exceptionnelle, en plus des horaires habituels (ex. un dimanche, ou plus tard le soir).</p>
    <form method="post" class="inline-form" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="jour_ouvrir">
      <input type="hidden" name="stylist_id" value="<?= $daySid ?>"><input type="hidden" name="date" value="<?= e($day) ?>">
      <div class="field"><label for="o-s">De</label><input id="o-s" type="time" name="start_time" value="10:00" required></div>
      <div class="field"><label for="o-e">À</label><input id="o-e" type="time" name="end_time" value="16:00" required></div>
      <button class="btn btn-outline" type="submit">Ajouter les créneaux</button>
    </form>
    <?php if ($openings): ?>
      <ul class="plain-list">
        <?php foreach ($openings as $o): ?>
          <li>Créneaux ajoutés de <strong><?= e(substr($o['start_time'], 0, 5)) ?></strong> à <strong><?= e(substr($o['end_time'], 0, 5)) ?></strong>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="jour_retirer_ouverture">
              <input type="hidden" name="stylist_id" value="<?= $daySid ?>"><input type="hidden" name="date" value="<?= e($day) ?>"><input type="hidden" name="opening_id" value="<?= (int) $o['id'] ?>">
              <button class="btn btn-outline btn-sm" type="submit">Retirer</button></form></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>

<!-- ---------- Périodes ---------- -->
<section class="card" id="periodes">
  <h2 class="block-title">Bloquer une période</h2>
  <p class="help">Congé, formation, fermeture… Les créneaux concernés disparaissent de la réservation en ligne.</p>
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
  <h3 class="block-subtitle">Périodes bloquées à venir</h3>
  <?php if ($blocks): ?>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Période</th><th>Pour</th><th>Motif</th><th><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
        <?php foreach ($blocks as $b): ?>
          <tr>
            <td><?= e(fr_date($b['starts_at'])) ?> → <?= e(fr_date($b['ends_at'])) ?></td>
            <td><?= e($b['stylist_name'] ?: 'Tout le salon') ?></td>
            <td><?= e($b['reason'] ?: '—') ?></td>
            <td><div class="btn-row nowrap">
              <a class="btn btn-outline btn-sm" href="<?= e($dq(date('Y-m-d', max(time(), strtotime($b['starts_at']))), (int) ($b['stylist_id'] ?: $daySid))) ?>">Voir les créneaux</a>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="debloquer"><input type="hidden" name="block_id" value="<?= (int) $b['id'] ?>">
                <button class="btn btn-primary btn-sm" type="submit">Débloquer</button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="help">« Débloquer » rouvre toute la période. Pour ne rouvrir que quelques créneaux, utilisez « Voir les créneaux ».</p>
  <?php else: ?>
    <p class="muted small">Aucune période bloquée à venir.</p>
  <?php endif; ?>
</section>

<!-- ---------- Horaires ---------- -->
<h2 class="section-title" id="horaires">Horaires de la semaine</h2>
<?php foreach ($stylists as $st): $sid = (int) $st['id']; ?>
<section class="card" id="c-<?= $sid ?>">
  <form method="post" class="stack" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="horaires"><input type="hidden" name="stylist_id" value="<?= $sid ?>">
    <div class="card-head">
      <div class="field field-inline"><label for="n<?= $sid ?>">Coiffeuse</label><input id="n<?= $sid ?>" name="name" value="<?= e($st['name']) ?>" maxlength="80"></div>
      <label class="check-inline"><input type="checkbox" name="active" value="1"<?= $st['active'] ? ' checked' : '' ?>> Réservable en ligne</label>
    </div>
    <div class="hours-list">
      <?php foreach (DAYS_FR as $d => $label):
          $ranges = $hours[$sid][$d] ?? [];
          $open = (bool) $ranges;
          if (!$ranges) {
              $ranges = [['start_time' => '09:00:00', 'end_time' => '18:00:00']];
          }
      ?>
        <div class="hours-day" data-day-row>
          <label class="check-inline day-name"><input type="checkbox" name="open[<?= $d ?>]" value="1" data-day-toggle<?= $open ? ' checked' : '' ?>> <?= $label ?></label>
          <div class="ranges" data-ranges data-day="<?= $d ?>">
            <?php foreach ($ranges as $i => $r): ?>
              <div class="range-row" data-range>
                <input type="time" name="r[<?= $d ?>][<?= $i ?>][s]" value="<?= e(substr($r['start_time'], 0, 5)) ?>" aria-label="<?= $label ?> : début de la plage <?= $i + 1 ?>">
                <span aria-hidden="true">–</span>
                <input type="time" name="r[<?= $d ?>][<?= $i ?>][e]" value="<?= e(substr($r['end_time'], 0, 5)) ?>" aria-label="<?= $label ?> : fin de la plage <?= $i + 1 ?>">
                <button type="button" class="icon-btn" data-remove-range aria-label="Retirer cette plage">×</button>
              </div>
            <?php endforeach; ?>
            <button type="button" class="link-btn" data-add-range>+ Ajouter une plage</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="help">Exemple : 9:00–12:00 et 13:00–19:00 pour une pause le midi. Une case décochée = jour non travaillé.</p>
    <div class="btn-row"><button class="btn btn-primary" type="submit">Enregistrer les horaires</button></div>
  </form>
  <form method="post" class="danger-zone" data-confirm="Supprimer <?= e($st['name']) ?> ? Ses horaires et blocages seront effacés. Les rendez-vous passés gardent son nom.">
    <?= csrf_field() ?><input type="hidden" name="action" value="supprimer_coiffeuse"><input type="hidden" name="stylist_id" value="<?= $sid ?>">
    <button class="btn btn-danger-outline btn-sm" type="submit">Supprimer <?= e($st['name']) ?></button>
    <span class="help">Pour une absence temporaire, décochez plutôt « Réservable en ligne » ou bloquez une période.</span>
  </form>
</section>
<?php endforeach; ?>
<?php endif; ?>

<section class="card" id="ajouter">
  <h2 class="block-title">Ajouter une coiffeuse</h2>
  <form method="post" class="inline-form" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="ajouter_coiffeuse">
    <div class="field"><label for="new-name">Nom</label><input id="new-name" name="name" maxlength="80" required></div>
    <button class="btn btn-primary" type="submit">Ajouter</button>
  </form>
</section>
<?php page_footer(['/espace/assets/admin.js']);
