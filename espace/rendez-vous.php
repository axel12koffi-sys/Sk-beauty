<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/booking.php';
require __DIR__ . '/lib/shop.php';

$user = require_login();
$a = load_appointment(get_int('id') ?: (int) ($_POST['id'] ?? 0));
if (!$a || (int) $a['user_id'] !== (int) $user['id']) {
    http_response_code(404);
    page_header('Rendez-vous introuvable', ['narrow' => true]);
    echo '<div class="empty"><p><strong>Rendez-vous introuvable.</strong></p><a class="btn btn-dark" href="/espace/tableau-de-bord.php">Mes rendez-vous</a></div>';
    page_footer();
    exit;
}

$cutoff = setting_int('cancel_cutoff_hours');
$beforeCutoff = hours_until($a) >= $cutoff;

if (is_post() && ($_POST['action'] ?? '') === 'annuler') {
    require_post_csrf();
    if (!can_client_cancel($a)) {
        flash('error', 'Ce rendez-vous ne peut plus être annulé en ligne. Contactez le salon.');
    } else {
        $refund = $beforeCutoff && setting('refund_before_cutoff') === '1';
        $refunded = cancel_appointment($a, 'Annulé par la cliente', $refund, true);
        flash('success', 'Rendez-vous annulé.' . ($refunded ? ' Votre acompte est remboursé (5 à 10 jours ouvrables).' : ''));
    }
    redirect('/espace/rendez-vous.php?id=' . $a['id']);
}

$holdLeft = (int) ceil((strtotime($a['created_at']) + setting_int('hold_minutes') * 60 - time()) / 60);
$pendingValid = $a['status'] === 'pending_payment' && $holdLeft > 0;
$duration = (int) ((strtotime($a['ends_at']) - strtotime($a['starts_at'])) / 60);
try {
    $linkedOrders = q("SELECT id, ref, status FROM orders WHERE appointment_id = ? AND status IN ('paid','ready','completed')", [$a['id']])->fetchAll();
} catch (Throwable $e) {
    $linkedOrders = [];
}

page_header('Rendez-vous ' . $a['ref']);
?>
<p class="crumbs"><a href="/espace/tableau-de-bord.php">← Mes rendez-vous</a></p>
<div class="page-head page-head-row">
  <div>
    <span class="eyebrow">Rendez-vous <?= e($a['ref']) ?></span>
    <h1><?= e($a['service_name']) ?></h1>
    <p class="lead-date"><?= e(fr_date($a['starts_at'])) ?></p>
  </div>
  <div><?= status_badge($a['status']) ?></div>
</div>

<div class="detail-layout">
  <section class="card">
    <?php if ($pendingValid): ?>
      <div class="alert alert-warn">
        <strong>Acompte à régler.</strong> Votre créneau est gardé encore <?= $holdLeft ?> minute<?= $holdLeft > 1 ? 's' : '' ?>.
      </div>
      <form method="post" action="/espace/paiement.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
        <button class="btn btn-primary" type="submit">Payer l'acompte de <?= e(money((int) $a['deposit_cents'])) ?></button>
      </form>
    <?php elseif ($a['status'] === 'pending_payment'): ?>
      <div class="alert alert-info">Le délai de paiement est dépassé : ce créneau a été libéré.</div>
      <a class="btn btn-primary" href="/espace/reserver.php?service=<?= (int) $a['service_id'] ?>">Choisir un nouveau créneau</a>
    <?php endif; ?>

    <dl class="recap">
      <div><dt>Date</dt><dd><?= e(fr_date($a['starts_at'])) ?></dd></div>
      <div><dt>Durée estimée</dt><dd><?= e(duration_label($duration)) ?></dd></div>
      <div><dt>Coiffeuse</dt><dd><?= e($a['stylist_name']) ?></dd></div>
      <div><dt>Prix indicatif</dt><dd><?= e($a['price_label'] ?: '—') ?></dd></div>
      <div><dt>Acompte</dt><dd><?= $a['paid_at'] ? e(money((int) $a['deposit_cents'])) . ' payé' . ($a['refunded_at'] ? ' · remboursé' : '') : ((int) $a['deposit_cents'] ? 'Non payé' : 'Aucun') ?></dd></div>
      <?php foreach (['Longueur' => 'hair_length', 'Grosseur' => 'braid_size', 'Mèches' => 'hair_supply', 'Options' => 'extras'] as $label => $k): if ($a[$k] !== ''): ?>
        <div><dt><?= e($label) ?></dt><dd><?= e($a[$k]) ?></dd></div>
      <?php endif; endforeach; ?>
      <?php if ($a['notes']): ?><div class="full"><dt>Précisions</dt><dd><?= nl2br(e($a['notes'])) ?></dd></div><?php endif; ?>
    </dl>
    <?php if ($a['photo_file']): ?>
      <p><a href="/espace/photo.php?id=<?= (int) $a['id'] ?>" target="_blank">Voir ma photo d'inspiration</a></p>
    <?php endif; ?>
    <?php foreach ($linkedOrders as $lo): ?>
      <div class="alert alert-info">Produits à récupérer pendant ce rendez-vous : <a href="/espace/commande.php?id=<?= (int) $lo['id'] ?>">commande <?= e($lo['ref']) ?></a>.</div>
    <?php endforeach; ?>
  </section>

  <aside class="card card-actions">
    <h2 class="block-title">Gérer</h2>
    <?php if ($a['status'] === 'confirmed' && hours_until($a) > 0): ?>
      <?php if (can_client_change($a)): ?>
        <a class="btn btn-outline btn-block" href="/espace/reporter.php?id=<?= (int) $a['id'] ?>">Changer la date</a>
      <?php else: ?>
        <p class="muted small">Le report en ligne est possible jusqu'à <?= $cutoff ?> h avant. Pour un changement de dernière minute, contactez le salon.</p>
      <?php endif; ?>
      <form method="post" data-confirm="<?= e($beforeCutoff ? 'Annuler ce rendez-vous ? Votre acompte sera remboursé.' : 'Annuler ce rendez-vous ? À moins de ' . $cutoff . ' h, l\'acompte n\'est pas remboursé.') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="annuler">
        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
        <button class="btn btn-danger-outline btn-block" type="submit">Annuler le rendez-vous</button>
      </form>
      <p class="muted small"><?= $beforeCutoff && setting('refund_before_cutoff') === '1'
          ? 'Annulation avant le ' . e(fr_date(date('Y-m-d H:i:s', strtotime($a['starts_at']) - $cutoff * 3600))) . ' : acompte remboursé.'
          : 'À moins de ' . $cutoff . ' h du rendez-vous, l\'acompte est conservé.' ?></p>
      <a class="link-arrow" href="<?= e(google_calendar_link($a)) ?>" target="_blank" rel="noopener">Ajouter à Google Agenda</a>
      <a class="link-arrow" href="/boutique/?rdv=<?= (int) $a['id'] ?>">Ajouter un produit à récupérer ce jour-là</a>
    <?php elseif ($pendingValid): ?>
      <form method="post" data-confirm="Libérer ce créneau ?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="annuler">
        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
        <button class="btn btn-danger-outline btn-block" type="submit">Libérer ce créneau</button>
      </form>
    <?php else: ?>
      <a class="btn btn-dark btn-block" href="/espace/reserver.php?service=<?= (int) $a['service_id'] ?>">Reprendre ce rendez-vous</a>
    <?php endif; ?>
    <p class="muted small">Une question ? <a href="https://wa.me/18196353783">WhatsApp</a> ou <?= e((string) cfg('salon_phone')) ?>.</p>
  </aside>
</div>
<?php page_footer();
