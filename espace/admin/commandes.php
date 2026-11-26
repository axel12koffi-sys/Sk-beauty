<?php
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/shop.php';

require_admin();

if (is_post()) {
    require_post_csrf();
    $o = load_order((int) ($_POST['id'] ?? 0));
    if (!$o) {
        http_response_code(404);
        exit('Commande introuvable.');
    }
    try {
        $action = $_POST['action'] ?? '';
        if (in_array($action, ['ready', 'shipped', 'completed'], true) && $o['paid_at'] && $o['status'] !== 'cancelled') {
            q('UPDATE orders SET status = ?, tracking = IF(? <> \'\', ?, tracking) WHERE id = ?', [$action, post_str('tracking', 120), post_str('tracking', 120), $o['id']]);
            $o = load_order((int) $o['id']);
            if (!empty($_POST['notify'])) {
                notify_order_status($o);
            }
            flash('success', 'Commande ' . $o['ref'] . ' : ' . ORDER_STATUS[$action] . '.' . (!empty($_POST['notify']) && $action !== 'completed' ? ' La cliente a été prévenue.' : ''));
        } elseif ($action === 'cancel') {
            $refunded = cancel_order($o, !empty($_POST['refund']));
            flash('success', 'Commande annulée.' . ($refunded ? ' Remboursement envoyé.' : ''));
        }
    } catch (Throwable $e) {
        flash('error', $e instanceof PDOException ? 'Une erreur est survenue.' : 'Action impossible : ' . $e->getMessage());
    }
    redirect('/espace/admin/commandes.php?id=' . $o['id']);
}

$id = get_int('id');
if ($id) {
    $o = load_order($id);
    if (!$o) {
        http_response_code(404);
        exit('Commande introuvable.');
    }
    page_header('Commande ' . $o['ref'], ['admin' => true]);
    ?>
    <p class="crumbs"><a href="/espace/admin/commandes.php">← Commandes</a></p>
    <div class="page-head page-head-row">
      <div><span class="eyebrow"><?= e($o['ref']) ?> · <?= e(fr_date($o['created_at'])) ?></span>
        <h1><?= e($o['first_name'] . ' ' . $o['last_name']) ?></h1>
        <p class="lead-date"><?= e(FULFILLMENT[$o['fulfillment']]) ?> · <?= e(money((int) $o['total_cents'])) ?></p></div>
      <div><?= order_status_badge($o['status']) ?></div>
    </div>
    <div class="detail-layout">
      <section class="card">
        <h2 class="block-title">Articles</h2>
        <dl class="recap">
          <?php foreach ($o['items'] as $it): ?><div><dt><?= e($it['name']) ?> × <?= (int) $it['qty'] ?></dt><dd><?= e(money((int) $it['unit_price_cents'] * (int) $it['qty'])) ?></dd></div><?php endforeach; ?>
          <?php if ((int) $o['shipping_cents']): ?><div><dt>Livraison</dt><dd><?= e(money((int) $o['shipping_cents'])) ?></dd></div><?php endif; ?>
          <?php if ((int) $o['tax_cents']): ?><div><dt>Taxes</dt><dd><?= e(money((int) $o['tax_cents'])) ?></dd></div><?php endif; ?>
          <div><dt>Total</dt><dd><?= e(money((int) $o['total_cents'])) ?><?= $o['paid_at'] ? ' · payé le ' . e(fr_date($o['paid_at'])) : ' · non payé' ?><?= $o['refunded_at'] ? ' · remboursé' : '' ?></dd></div>
        </dl>
        <h2 class="block-title">Récupération</h2>
        <p><?= e(fulfillment_text($o)) ?></p>
        <?php if ($o['appointment']): ?><p><a href="/espace/admin/rdv.php?id=<?= (int) $o['appointment']['id'] ?>">Voir le rendez-vous <?= e($o['appointment']['ref']) ?></a></p><?php endif; ?>
        <?php if ($o['tracking']): ?><p>Suivi : <strong><?= e($o['tracking']) ?></strong></p><?php endif; ?>
        <?php if ($o['notes']): ?><p>Note de la cliente : <?= e($o['notes']) ?></p><?php endif; ?>
      </section>
      <aside class="stack-lg">
        <section class="card card-actions">
          <h2 class="block-title">Actions</h2>
          <?php if ($o['paid_at'] && !in_array($o['status'], ['cancelled', 'completed'], true)): ?>
            <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
              <?php if ($o['fulfillment'] === 'shipping'): ?>
                <div class="field"><label for="tracking">Numéro de suivi Postes Canada</label><input id="tracking" name="tracking" maxlength="120" value="<?= e($o['tracking']) ?>"></div>
                <button class="btn btn-primary btn-block" name="action" value="shipped" type="submit">Marquer expédiée</button>
              <?php elseif ($o['status'] === 'paid'): ?>
                <button class="btn btn-primary btn-block" name="action" value="ready" type="submit">Marquer prête</button>
              <?php endif; ?>
              <label class="check-inline"><input type="checkbox" name="notify" value="1" checked> Prévenir la cliente par courriel</label>
              <button class="btn btn-outline btn-block" name="action" value="completed" type="submit">Marquer terminée (remise ou livrée)</button>
            </form>
          <?php endif; ?>
          <?php if ($o['status'] !== 'cancelled' && $o['status'] !== 'completed'): ?>
            <form method="post" class="stack" data-confirm="Annuler cette commande ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="action" value="cancel">
              <?php if ($o['paid_at']): ?><label class="check-inline"><input type="checkbox" name="refund" value="1" checked> Rembourser <?= e(money((int) $o['total_cents'])) ?></label><?php endif; ?>
              <button class="btn btn-danger-outline btn-block" type="submit">Annuler la commande</button>
            </form>
          <?php endif; ?>
        </section>
        <section class="card">
          <h2 class="block-title">Cliente</h2>
          <p><strong><?= e($o['first_name'] . ' ' . $o['last_name']) ?></strong><br><?= e($o['phone']) ?><br><?= e((string) $o['email']) ?></p>
          <p><a class="link-arrow" href="/espace/admin/clientes.php?id=<?= (int) $o['user_id'] ?>">Fiche cliente</a></p>
        </section>
      </aside>
    </div>
    <?php
    page_footer();
    exit;
}

$filter = isset($_GET['statut']) && isset(ORDER_STATUS[$_GET['statut']]) ? $_GET['statut'] : 'a-traiter';
$where = $filter === 'a-traiter' ? "o.status IN ('paid','ready','shipped')" : 'o.status = ?';
$orders = q("SELECT o.*, u.first_name, u.last_name, (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) AS nb
             FROM orders o JOIN users u ON u.id = o.user_id WHERE $where ORDER BY o.created_at DESC LIMIT 200",
    $filter === 'a-traiter' ? [] : [$filter])->fetchAll();
$month = (int) q("SELECT COALESCE(SUM(total_cents),0) FROM orders WHERE paid_at >= ? AND refunded_at IS NULL", [date('Y-m-01 00:00:00')])->fetchColumn();
$toPrepare = (int) q("SELECT COUNT(*) FROM orders WHERE status = 'paid'")->fetchColumn();

page_header('Commandes', ['admin' => true]);
?>
<div class="page-head"><span class="eyebrow">Espace salon</span><h1>Commandes</h1></div>
<div class="stats">
  <div class="stat"><span class="stat-num"><?= $toPrepare ?></span><span class="stat-label">À préparer</span></div>
  <div class="stat"><span class="stat-num"><?= e(money($month)) ?></span><span class="stat-label">Ventes en ligne ce mois-ci</span></div>
</div>
<form method="get" class="filters-inline toolbar">
  <label for="statut">Afficher</label>
  <select id="statut" name="statut" data-autosubmit>
    <option value="a-traiter"<?= $filter === 'a-traiter' ? ' selected' : '' ?>>À traiter (payées, prêtes, expédiées)</option>
    <?php foreach (ORDER_STATUS as $k => $l): ?><option value="<?= e($k) ?>"<?= $filter === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
  </select>
</form>
<section class="card">
  <?php if (!$orders): ?><p class="muted">Aucune commande dans cette liste.</p><?php else: ?>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Commande</th><th>Cliente</th><th>Articles</th><th>Récupération</th><th>Total</th><th>Statut</th></tr></thead>
    <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><a href="/espace/admin/commandes.php?id=<?= (int) $o['id'] ?>"><?= e($o['ref']) ?></a><br><span class="muted small"><?= e(fr_date($o['created_at'], false)) ?></span></td>
          <td><?= e($o['first_name'] . ' ' . $o['last_name']) ?></td>
          <td><?= (int) $o['nb'] ?></td>
          <td><?= e(FULFILLMENT[$o['fulfillment']]) ?></td>
          <td><?= e(money((int) $o['total_cents'])) ?></td>
          <td><?= order_status_badge($o['status']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php page_footer();
