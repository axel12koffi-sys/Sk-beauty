<?php
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/booking.php';

require_admin();

$ref = isset($_GET['semaine']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['semaine']) ? strtotime($_GET['semaine']) : time();
$weekStart = strtotime('monday this week', $ref);
$weekEnd = $weekStart + 7 * 86400;
$stylistFilter = get_int('coiffeuse');
$showCancelled = !empty($_GET['annules']);
$stylists = q('SELECT * FROM stylists WHERE archived = 0 ORDER BY active DESC, sort, name')->fetchAll();
$hold = setting_int('hold_minutes');

$params = [date('Y-m-d H:i:s', $weekStart), date('Y-m-d H:i:s', $weekEnd)];
$where = 'a.starts_at >= ? AND a.starts_at < ?';
if ($stylistFilter) {
    $where .= ' AND a.stylist_id = ?';
    $params[] = $stylistFilter;
}
$where .= $showCancelled ? '' : " AND (a.status IN ('confirmed','completed','no_show') OR (a.status = 'pending_payment' AND a.created_at > NOW() - INTERVAL $hold MINUTE))";
$appts = q("SELECT a.*, u.first_name, u.last_name, u.phone, s.name AS service_name, st.name AS stylist_name
            FROM appointments a JOIN users u ON u.id = a.user_id JOIN services s ON s.id = a.service_id JOIN stylists st ON st.id = a.stylist_id
            WHERE $where ORDER BY a.starts_at", $params)->fetchAll();
$blocks = q('SELECT b.*, st.name AS stylist_name FROM blocks b LEFT JOIN stylists st ON st.id = b.stylist_id WHERE b.starts_at < ? AND b.ends_at > ? ORDER BY b.starts_at',
    [date('Y-m-d H:i:s', $weekEnd), date('Y-m-d H:i:s', $weekStart)])->fetchAll();

$byDay = [];
foreach ($appts as $a) {
    $byDay[date('Y-m-d', strtotime($a['starts_at']))][] = $a;
}

$stats = [
    'today' => (int) q("SELECT COUNT(*) FROM appointments WHERE DATE(starts_at) = CURDATE() AND status IN ('confirmed','completed')")->fetchColumn(),
    'week' => count(array_filter($appts, fn($a) => in_array($a['status'], ['confirmed', 'completed'], true))),
    'deposits' => (int) q("SELECT COALESCE(SUM(deposit_cents),0) FROM appointments WHERE paid_at IS NOT NULL AND refunded_at IS NULL AND payment_method = 'stripe' AND paid_at >= ?", [date('Y-m-01 00:00:00')])->fetchColumn(),
    'upcoming' => (int) q("SELECT COUNT(*) FROM appointments WHERE starts_at > NOW() AND status = 'confirmed'")->fetchColumn(),
];
$qs = fn(array $o) => '?' . http_build_query(array_filter(array_merge(['semaine' => date('Y-m-d', $weekStart), 'coiffeuse' => $stylistFilter ?: null, 'annules' => $showCancelled ? 1 : null], $o)));
$daysFr = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

page_header('Agenda', ['admin' => true]);
?>
<div class="page-head page-head-row">
  <div>
    <span class="eyebrow">Espace salon</span>
    <h1>Agenda</h1>
  </div>
  <a class="btn btn-primary" href="/espace/admin/nouveau-rdv.php">Ajouter un rendez-vous</a>
</div>

<div class="stats">
  <div class="stat"><span class="stat-num"><?= $stats['today'] ?></span><span class="stat-label">Rendez-vous aujourd'hui</span></div>
  <div class="stat"><span class="stat-num"><?= $stats['week'] ?></span><span class="stat-label">Cette semaine</span></div>
  <div class="stat"><span class="stat-num"><?= $stats['upcoming'] ?></span><span class="stat-label">À venir (confirmés)</span></div>
  <div class="stat"><span class="stat-num"><?= e(money($stats['deposits'])) ?></span><span class="stat-label">Acomptes en ligne ce mois-ci</span></div>
</div>

<div class="toolbar">
  <div class="week-nav">
    <a class="btn btn-outline btn-sm" href="<?= e($qs(['semaine' => date('Y-m-d', $weekStart - 7 * 86400)])) ?>" aria-label="Semaine précédente">←</a>
    <strong><?= e((int) date('j', $weekStart) . ' – ' . fr_date(date('Y-m-d', $weekEnd - 86400), false)) ?></strong>
    <a class="btn btn-outline btn-sm" href="<?= e($qs(['semaine' => date('Y-m-d', $weekEnd)])) ?>" aria-label="Semaine suivante">→</a>
    <a class="btn btn-outline btn-sm" href="<?= e($qs(['semaine' => date('Y-m-d')])) ?>">Aujourd'hui</a>
  </div>
  <form method="get" class="filters-inline">
    <input type="hidden" name="semaine" value="<?= e(date('Y-m-d', $weekStart)) ?>">
    <label class="sr-only" for="coiffeuse">Coiffeuse</label>
    <select id="coiffeuse" name="coiffeuse" data-autosubmit>
      <option value="0">Toutes les coiffeuses</option>
      <?php foreach ($stylists as $st): ?><option value="<?= (int) $st['id'] ?>"<?= $stylistFilter === (int) $st['id'] ? ' selected' : '' ?>><?= e($st['name']) ?></option><?php endforeach; ?>
    </select>
    <label class="check-inline"><input type="checkbox" name="annules" value="1" data-autosubmit<?= $showCancelled ? ' checked' : '' ?>> Afficher les annulés</label>
  </form>
</div>

<div class="agenda">
  <?php for ($i = 0; $i < 7; $i++):
      $dayTs = $weekStart + $i * 86400;
      $key = date('Y-m-d', $dayTs);
      $isToday = $key === date('Y-m-d');
      $dayBlocks = array_filter($blocks, fn($b) => strtotime($b['starts_at']) < $dayTs + 86400 && strtotime($b['ends_at']) > $dayTs);
  ?>
    <section class="agenda-day<?= $isToday ? ' is-today' : '' ?>">
      <h2 class="agenda-day-title"><?= $daysFr[$i] ?> <span><?= (int) date('j', $dayTs) ?></span><?= $isToday ? ' <em>aujourd\'hui</em>' : '' ?></h2>
      <?php foreach ($dayBlocks as $b): ?>
        <div class="agenda-block">Indisponible <?= e(date('Y-m-d', strtotime($b['starts_at'])) === $key ? fr_time($b['starts_at']) : '') ?><?= date('Y-m-d', strtotime($b['ends_at'])) === $key ? ' – ' . e(fr_time($b['ends_at'])) : '' ?> · <?= e($b['stylist_name'] ?: 'tout le salon') ?><?= $b['reason'] ? ' · ' . e($b['reason']) : '' ?></div>
      <?php endforeach; ?>
      <?php if (empty($byDay[$key])): ?>
        <p class="agenda-empty">Aucun rendez-vous</p>
      <?php else: foreach ($byDay[$key] as $a): ?>
        <a class="agenda-item status-<?= e($a['status']) ?>" href="/espace/admin/rdv.php?id=<?= (int) $a['id'] ?>">
          <span class="agenda-time"><?= e(fr_time($a['starts_at'])) ?><small><?= e(fr_time($a['ends_at'])) ?></small></span>
          <span class="agenda-body">
            <strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong>
            <span><?= e($a['service_name']) ?></span>
            <span class="muted small"><?= e($a['stylist_name']) ?> · <?= e($a['phone']) ?></span>
          </span>
          <span class="agenda-side">
            <?= status_badge($a['status']) ?>
            <?php if ($a['paid_at'] && !$a['refunded_at']): ?><span class="badge badge-paid">Acompte payé</span><?php endif; ?>
          </span>
        </a>
      <?php endforeach; endif; ?>
    </section>
  <?php endfor; ?>
</div>
<?php page_footer();
