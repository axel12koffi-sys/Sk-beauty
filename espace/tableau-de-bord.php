<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/booking.php';
require __DIR__ . '/lib/shop.php';

$user = require_login();
$hold = setting_int('hold_minutes');

$base = 'SELECT a.*, s.name AS service_name, st.name AS stylist_name FROM appointments a
         JOIN services s ON s.id = a.service_id JOIN stylists st ON st.id = a.stylist_id WHERE a.user_id = ? ';
$upcoming = q($base . "AND a.ends_at >= NOW() AND (a.status = 'confirmed' OR (a.status = 'pending_payment' AND a.created_at > NOW() - INTERVAL $hold MINUTE)) ORDER BY a.starts_at", [$user['id']])->fetchAll();
try {
    $orders = q("SELECT * FROM orders WHERE user_id = ? AND (status <> 'pending_payment' OR created_at > NOW() - INTERVAL 60 MINUTE) ORDER BY created_at DESC LIMIT 20", [$user['id']])->fetchAll();
} catch (Throwable $e) {
    $orders = [];
}
$past = q($base . "AND (a.ends_at < NOW() OR a.status IN ('cancelled','completed','no_show')) AND a.status <> 'pending_payment' ORDER BY a.starts_at DESC LIMIT 30", [$user['id']])->fetchAll();

page_header('Mes rendez-vous');
?>
<div class="page-head page-head-row">
  <div>
    <span class="eyebrow">Bonjour <?= e($user['first_name']) ?></span>
    <h1>Mes rendez-vous</h1>
  </div>
  <a class="btn btn-primary" href="/espace/reserver.php">Réserver une coiffure</a>
</div>

<section class="block">
  <h2 class="block-title">À venir</h2>
  <?php if (!$upcoming): ?>
    <div class="empty">
      <p><strong>Aucun rendez-vous à venir.</strong></p>
      <p class="muted">Choisissez votre prochaine coiffure, ça prend deux minutes.</p>
      <a class="btn btn-dark" href="/espace/reserver.php">Réserver</a>
    </div>
  <?php else: ?>
    <div class="appt-list">
      <?php foreach ($upcoming as $a): ?>
        <a class="appt-card" href="/espace/rendez-vous.php?id=<?= (int) $a['id'] ?>">
          <span class="appt-date">
            <strong><?= (int) date('j', strtotime($a['starts_at'])) ?></strong>
            <span><?= e(mb_substr(fr_date($a['starts_at'], false), 0, 3)) ?> · <?= e(fr_time($a['starts_at'])) ?></span>
          </span>
          <span class="appt-main">
            <span class="appt-title"><?= e($a['service_name']) ?></span>
            <span class="muted"><?= e(fr_date($a['starts_at'])) ?> · avec <?= e($a['stylist_name']) ?></span>
          </span>
          <span class="appt-side"><?= status_badge($a['status']) ?><span class="appt-more" aria-hidden="true">→</span></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="block">
  <div class="block-head"><h2 class="block-title">Mes commandes</h2><a class="link-arrow" href="/boutique/">Boutique →</a></div>
  <?php if (!$orders): ?>
    <p class="muted">Aucune commande. Nos huiles et chantilly de karité sont disponibles <a href="/boutique/">dans la boutique</a>.</p>
  <?php else: ?>
    <div class="appt-list appt-list-compact">
      <?php foreach ($orders as $o): ?>
        <a class="appt-card" href="/espace/commande.php?id=<?= (int) $o['id'] ?>">
          <span class="appt-main">
            <span class="appt-title"><?= e($o['ref']) ?> · <?= e(money((int) $o['total_cents'])) ?></span>
            <span class="muted"><?= e(fr_date($o['created_at'], false)) ?> · <?= e(FULFILLMENT[$o['fulfillment']]) ?></span>
          </span>
          <span class="appt-side"><?= order_status_badge($o['status']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($past): ?>
<section class="block">
  <h2 class="block-title">Historique des rendez-vous</h2>
  <div class="appt-list appt-list-compact">
    <?php foreach ($past as $a): ?>
      <a class="appt-card" href="/espace/rendez-vous.php?id=<?= (int) $a['id'] ?>">
        <span class="appt-main">
          <span class="appt-title"><?= e($a['service_name']) ?></span>
          <span class="muted"><?= e(fr_date($a['starts_at'])) ?></span>
        </span>
        <span class="appt-side"><?= status_badge($a['status']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php page_footer();
