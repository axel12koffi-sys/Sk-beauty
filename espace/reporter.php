<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/booking.php';

$user = require_login();
$a = load_appointment(get_int('id') ?: (int) ($_POST['id'] ?? 0));
if (!$a || (int) $a['user_id'] !== (int) $user['id']) {
    http_response_code(404);
    exit('Rendez-vous introuvable.');
}
if (!can_client_change($a) || $a['status'] !== 'confirmed') {
    flash('error', 'Ce rendez-vous ne peut plus être déplacé en ligne. Contactez le salon.');
    redirect('/espace/rendez-vous.php?id=' . $a['id']);
}

if (is_post()) {
    require_post_csrf();
    $date = post_str('date', 10);
    $time = post_str('time', 5);
    try {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
            throw new InvalidArgumentException('Choisissez un jour et une heure.');
        }
        reschedule_appointment($a, $date, $time, null, false, true);
        flash('success', 'C\'est fait : votre rendez-vous est déplacé. Un courriel de confirmation vous a été envoyé.');
        redirect('/espace/rendez-vous.php?id=' . $a['id']);
    } catch (Throwable $e) {
        flash('error', $e instanceof PDOException ? 'Une erreur est survenue. Réessayez.' : $e->getMessage());
        redirect('/espace/reporter.php?id=' . $a['id']);
    }
}

page_header('Changer la date');
?>
<p class="crumbs"><a href="/espace/rendez-vous.php?id=<?= (int) $a['id'] ?>">← Retour au rendez-vous</a></p>
<div class="page-head">
  <span class="eyebrow"><?= e($a['service_name']) ?> · avec <?= e($a['stylist_name']) ?></span>
  <h1>Changer la date</h1>
  <p class="muted">Actuellement : <strong><?= e(fr_date($a['starts_at'])) ?></strong>. Votre acompte est conservé pour la nouvelle date.</p>
</div>
<form method="post" class="card">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
  <div class="slot-picker" data-auto data-appt="<?= (int) $a['id'] ?>" data-submit="#btn-move"></div>
  <div class="form-nav">
    <a class="btn btn-outline" href="/espace/rendez-vous.php?id=<?= (int) $a['id'] ?>">Garder la date actuelle</a>
    <button class="btn btn-primary" id="btn-move" type="submit">Confirmer la nouvelle date</button>
  </div>
</form>
<?php page_footer(['/espace/assets/slots.js']);
