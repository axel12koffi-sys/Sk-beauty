<?php
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/booking.php';

require_admin();
$a = load_appointment(get_int('id') ?: (int) ($_POST['id'] ?? 0));
if (!$a) {
    http_response_code(404);
    exit('Rendez-vous introuvable.');
}
$back = '/espace/admin/rdv.php?id=' . $a['id'];

if (is_post()) {
    require_post_csrf();
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'statut':
                $new = (string) ($_POST['status'] ?? '');
                if (in_array($new, ['confirmed', 'completed', 'no_show'], true)) {
                    q('UPDATE appointments SET status = ? WHERE id = ?', [$new, $a['id']]);
                    flash('success', 'Statut mis à jour : ' . STATUS_LABELS[$new] . '.');
                }
                break;
            case 'paye_salon':
                q("UPDATE appointments SET paid_at = NOW(), payment_method = 'salon', status = IF(status = 'pending_payment', 'confirmed', status) WHERE id = ? AND paid_at IS NULL", [$a['id']]);
                flash('success', 'Acompte noté comme réglé au salon.');
                break;
            case 'annuler':
                $refunded = cancel_appointment($a, post_str('reason', 190) ?: 'Annulé par le salon', !empty($_POST['refund']), false);
                flash('success', 'Rendez-vous annulé.' . ($refunded ? ' Acompte remboursé.' : '') . ' La cliente a été prévenue par courriel.');
                break;
            case 'deplacer':
                $date = post_str('date', 10);
                $time = post_str('time', 5);
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
                    throw new InvalidArgumentException('Choisissez un jour et une heure.');
                }
                reschedule_appointment($a, $date, $time, ((int) ($_POST['stylist_id'] ?? 0)) ?: null, true, false);
                flash('success', 'Rendez-vous déplacé. La cliente a été prévenue par courriel.');
                break;
            case 'notes':
                q('UPDATE users SET admin_notes = ? WHERE id = ?', [post_str('admin_notes', 2000), $a['user_id']]);
                flash('success', 'Note enregistrée.');
                break;
        }
    } catch (Throwable $e) {
        flash('error', $e instanceof PDOException ? 'Une erreur est survenue.' : $e->getMessage());
    }
    redirect($back);
}

$client = q('SELECT * FROM users WHERE id = ?', [$a['user_id']])->fetch();
$history = q("SELECT a.id, a.starts_at, a.status, s.name AS service_name FROM appointments a JOIN services s ON s.id = a.service_id
              WHERE a.user_id = ? AND a.id <> ? ORDER BY a.starts_at DESC LIMIT 8", [$a['user_id'], $a['id']])->fetchAll();
$stylists = active_stylists();
$active = in_array($a['status'], ['confirmed', 'pending_payment'], true);
$duration = (int) ((strtotime($a['ends_at']) - strtotime($a['starts_at'])) / 60);

page_header('RDV ' . $a['ref'], ['admin' => true]);
?>
<p class="crumbs"><a href="/espace/admin/?semaine=<?= e(date('Y-m-d', strtotime($a['starts_at']))) ?>">← Agenda</a></p>
<div class="page-head page-head-row">
  <div>
    <span class="eyebrow"><?= e($a['ref']) ?> · réservé <?= $a['created_by'] === 'admin' ? 'par le salon' : 'en ligne' ?></span>
    <h1><?= e($a['first_name'] . ' ' . $a['last_name']) ?></h1>
    <p class="lead-date"><?= e($a['service_name']) ?> · <?= e(fr_date($a['starts_at'])) ?></p>
  </div>
  <div class="badges"><?= status_badge($a['status']) ?><?php if ($a['paid_at']): ?><span class="badge badge-paid"><?= $a['refunded_at'] ? 'Remboursé' : 'Acompte ' . ($a['payment_method'] === 'salon' ? 'au salon' : 'en ligne') ?></span><?php endif; ?></div>
</div>

<div class="detail-layout">
  <div class="stack-lg">
    <section class="card">
      <h2 class="block-title">Rendez-vous</h2>
      <dl class="recap">
        <div><dt>Date</dt><dd><?= e(fr_date($a['starts_at'])) ?> – <?= e(fr_time($a['ends_at'])) ?></dd></div>
        <div><dt>Durée</dt><dd><?= e(duration_label($duration)) ?></dd></div>
        <div><dt>Coiffeuse</dt><dd><?= e($a['stylist_name']) ?></dd></div>
        <div><dt>Prix indicatif</dt><dd><?= e($a['price_label'] ?: '—') ?></dd></div>
        <div><dt>Acompte</dt><dd><?= (int) $a['deposit_cents'] ? e(money((int) $a['deposit_cents'])) . ($a['paid_at'] ? ' · payé le ' . e(fr_date($a['paid_at'])) : ' · non payé') : 'Aucun' ?></dd></div>
        <?php foreach (['Longueur' => 'hair_length', 'Grosseur' => 'braid_size', 'Mèches' => 'hair_supply', 'Options' => 'extras'] as $label => $k): ?>
          <div><dt><?= e($label) ?></dt><dd><?= e($a[$k] ?: '—') ?></dd></div>
        <?php endforeach; ?>
        <div class="full"><dt>Précisions</dt><dd><?= $a['notes'] ? nl2br(e($a['notes'])) : '—' ?></dd></div>
        <?php if ($a['cancel_reason']): ?><div class="full"><dt>Annulation</dt><dd><?= e($a['cancel_reason']) ?><?= $a['cancelled_at'] ? ' · ' . e(fr_date($a['cancelled_at'])) : '' ?></dd></div><?php endif; ?>
      </dl>
      <?php if ($a['photo_file']): ?>
        <a href="/espace/photo.php?id=<?= (int) $a['id'] ?>" target="_blank"><img class="inspo" src="/espace/photo.php?id=<?= (int) $a['id'] ?>" alt="Photo d'inspiration de la cliente"></a>
      <?php endif; ?>
    </section>

    <?php if ($active): ?>
    <section class="card">
      <h2 class="block-title">Déplacer</h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="deplacer">
        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
        <?php if (count($stylists) > 1): ?>
          <div class="field field-inline">
            <label for="stylist_id">Coiffeuse</label>
            <select id="stylist_id" name="stylist_id">
              <?php foreach ($stylists as $st): ?><option value="<?= (int) $st['id'] ?>"<?= (int) $st['id'] === (int) $a['stylist_id'] ? ' selected' : '' ?>><?= e($st['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="slot-picker" data-auto data-admin="1" data-appt="<?= (int) $a['id'] ?>" data-submit="#btn-move"<?= count($stylists) > 1 ? ' data-stylist-input="#stylist_id"' : '' ?>></div>
        <button class="btn btn-primary" id="btn-move" type="submit">Déplacer et prévenir la cliente</button>
      </form>
    </section>
    <?php endif; ?>
  </div>

  <aside class="stack-lg">
    <section class="card card-actions">
      <h2 class="block-title">Actions</h2>
      <?php if (!$a['paid_at'] && $active && (int) $a['deposit_cents']): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="paye_salon"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <button class="btn btn-outline btn-block" type="submit">Acompte réglé au salon</button></form>
      <?php endif; ?>
      <?php if (in_array($a['status'], ['confirmed', 'no_show', 'completed'], true)): ?>
        <form method="post" class="btn-group"><?= csrf_field() ?><input type="hidden" name="action" value="statut"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <?php if ($a['status'] !== 'completed'): ?><button class="btn btn-dark btn-sm" name="status" value="completed" type="submit">Marquer terminé</button><?php endif; ?>
          <?php if ($a['status'] !== 'no_show'): ?><button class="btn btn-outline btn-sm" name="status" value="no_show" type="submit">Absente</button><?php endif; ?>
          <?php if ($a['status'] !== 'confirmed'): ?><button class="btn btn-outline btn-sm" name="status" value="confirmed" type="submit">Remettre en confirmé</button><?php endif; ?>
        </form>
      <?php endif; ?>
      <?php if ($active): ?>
        <form method="post" class="stack" data-confirm="Annuler ce rendez-vous et prévenir la cliente ?">
          <?= csrf_field() ?><input type="hidden" name="action" value="annuler"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <div class="field">
            <label for="reason">Motif (envoyé à la cliente)</label>
            <input id="reason" name="reason" maxlength="190" placeholder="Ex. coiffeuse indisponible">
          </div>
          <?php if ($a['paid_at'] && $a['payment_method'] === 'stripe'): ?>
            <label class="check-inline"><input type="checkbox" name="refund" value="1" checked> Rembourser l'acompte (<?= e(money((int) $a['deposit_cents'])) ?>)</label>
          <?php endif; ?>
          <button class="btn btn-danger-outline btn-block" type="submit">Annuler le rendez-vous</button>
        </form>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2 class="block-title">Cliente</h2>
      <p><strong><?= e($client['first_name'] . ' ' . $client['last_name']) ?></strong><br>
        <a href="tel:<?= e(preg_replace('/[^\d+]/', '', $client['phone'])) ?>"><?= e($client['phone']) ?></a><br>
        <?php if ($client['email']): ?><a href="mailto:<?= e($client['email']) ?>"><?= e($client['email']) ?></a><?php endif; ?></p>
      <p><a class="link-arrow" href="https://wa.me/<?= e(preg_replace('/\D/', '', (strlen(preg_replace('/\D/', '', $client['phone'])) === 10 ? '1' : '') . $client['phone'])) ?>" target="_blank" rel="noopener">Écrire sur WhatsApp</a></p>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="notes"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
        <div class="field">
          <label for="admin_notes">Note interne (non visible par la cliente)</label>
          <textarea id="admin_notes" name="admin_notes" rows="3" maxlength="2000"><?= e((string) $client['admin_notes']) ?></textarea>
        </div>
        <button class="btn btn-outline btn-sm" type="submit">Enregistrer la note</button>
      </form>
      <?php if ($history): ?>
        <h3 class="small-title">Autres rendez-vous</h3>
        <ul class="plain-list">
          <?php foreach ($history as $h): ?>
            <li><a href="/espace/admin/rdv.php?id=<?= (int) $h['id'] ?>"><?= e(fr_date($h['starts_at'], false)) ?></a> · <?= e($h['service_name']) ?> · <?= e(STATUS_LABELS[$h['status']]) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </aside>
</div>
<?php page_footer(['/espace/assets/slots.js']);
