<?php
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/booking.php';

require_admin();
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 80)) : '';
$id = get_int('id');

if ($id) {
    $c = q("SELECT * FROM users WHERE id = ? AND role = 'client'", [$id])->fetch();
    if (!$c) {
        http_response_code(404);
        exit('Cliente introuvable.');
    }
    if (is_post()) {
        require_post_csrf();
        $self = '/espace/admin/clientes.php?id=' . $id;
        if (($_POST['action'] ?? '') === 'modifier') {
            $first = post_str('first_name', 80);
            $last = post_str('last_name', 80);
            $phone = post_str('phone', 30);
            $email = mb_strtolower(post_str('email', 190));
            if (mb_strlen($first) < 1) {
                flash('error', 'Indiquez au moins le prénom.');
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('error', 'Ce courriel n\'est pas valide.');
            } elseif ($email !== '' && q('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $id])->fetch()) {
                flash('error', 'Ce courriel est déjà utilisé par un autre compte.');
            } else {
                q('UPDATE users SET first_name = ?, last_name = ?, phone = ?, email = ?, admin_notes = ? WHERE id = ?',
                    [$first, $last, $phone, $email !== '' ? $email : null, post_str('admin_notes', 2000), $id]);
                flash('success', 'Fiche mise à jour.');
            }
            redirect($self);
        }
        if (($_POST['action'] ?? '') === 'supprimer') {
            $upcoming = (int) q("SELECT COUNT(*) FROM appointments WHERE user_id = ? AND ends_at > NOW() AND status IN ('confirmed','pending_payment')", [$id])->fetchColumn();
            $openOrders = (int) q("SELECT COUNT(*) FROM orders WHERE user_id = ? AND status IN ('paid','ready','shipped')", [$id])->fetchColumn();
            if ($upcoming || $openOrders) {
                flash('error', 'Cette cliente a encore ' . ($upcoming ? $upcoming . ' rendez-vous à venir' : '') . ($upcoming && $openOrders ? ' et ' : '') . ($openOrders ? $openOrders . ' commande(s) en cours' : '') . ' : terminez-les ou annulez-les d\'abord.');
                redirect($self);
            }
            $history = (int) q('SELECT COUNT(*) FROM appointments WHERE user_id = ?', [$id])->fetchColumn() + (int) q('SELECT COUNT(*) FROM orders WHERE user_id = ?', [$id])->fetchColumn();
            if ($history) {
                // Historique comptable conservé, données personnelles effacées (Loi 25)
                q("UPDATE users SET first_name = 'Cliente', last_name = 'supprimée', email = NULL, phone = '', password_hash = NULL,
                   reset_token_hash = NULL, reset_expires_at = NULL, admin_notes = NULL WHERE id = ?", [$id]);
                q("UPDATE orders SET ship_name = '', ship_address = '', ship_city = '', ship_postal = '' WHERE user_id = ?", [$id]);
            } else {
                q('DELETE FROM users WHERE id = ?', [$id]);
            }
            flash('success', 'Fiche cliente supprimée' . ($history ? ' : ses données personnelles sont effacées, l\'historique des rendez-vous et commandes est conservé de façon anonyme.' : '.'));
            redirect('/espace/admin/clientes.php');
        }
    }
    $appts = q('SELECT a.*, s.name AS service_name, st.name AS stylist_name FROM appointments a JOIN services s ON s.id = a.service_id JOIN stylists st ON st.id = a.stylist_id
                WHERE a.user_id = ? ORDER BY a.starts_at DESC', [$id])->fetchAll();
    page_header($c['first_name'] . ' ' . $c['last_name'], ['admin' => true]);
    ?>
    <p class="crumbs"><a href="/espace/admin/clientes.php">← Clientes</a></p>
    <div class="page-head page-head-row">
      <div><span class="eyebrow">Cliente depuis le <?= e(fr_date($c['created_at'], false)) ?></span><h1><?= e($c['first_name'] . ' ' . $c['last_name']) ?></h1>
        <p class="muted"><?= e($c['phone']) ?><?= $c['email'] ? ' · ' . e($c['email']) : '' ?><?= $c['password_hash'] ? ' · espace en ligne actif' : ' · fiche créée par le salon' ?></p></div>
      <a class="btn btn-primary" href="/espace/admin/nouveau-rdv.php?cliente=<?= (int) $c['id'] ?>">Nouveau rendez-vous</a>
    </div>
    <?php if ($c['admin_notes']): ?><div class="alert alert-info"><strong>Note :</strong> <?= nl2br(e($c['admin_notes'])) ?></div><?php endif; ?>
    <section class="card">
      <h2 class="block-title">Fiche</h2>
      <form method="post" class="stack" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="modifier">
        <div class="fields-2">
          <div class="field"><label for="c-first">Prénom</label><input id="c-first" name="first_name" maxlength="80" value="<?= e($c['first_name']) ?>" required></div>
          <div class="field"><label for="c-last">Nom</label><input id="c-last" name="last_name" maxlength="80" value="<?= e($c['last_name']) ?>"></div>
          <div class="field"><label for="c-phone">Téléphone</label><input id="c-phone" name="phone" type="tel" maxlength="30" value="<?= e($c['phone']) ?>"></div>
          <div class="field"><label for="c-email">Courriel</label><input id="c-email" name="email" type="email" maxlength="190" value="<?= e((string) $c['email']) ?>"></div>
        </div>
        <div class="field"><label for="c-note">Note interne <span class="opt">(non visible par la cliente)</span></label><textarea id="c-note" name="admin_notes" rows="3" maxlength="2000"><?= e((string) $c['admin_notes']) ?></textarea></div>
        <div class="btn-row"><button class="btn btn-primary" type="submit">Enregistrer</button></div>
      </form>
      <form method="post" class="danger-zone" data-confirm="Supprimer la fiche de <?= e($c['first_name'] . ' ' . $c['last_name']) ?> ? Ses données personnelles seront effacées définitivement.">
        <?= csrf_field() ?><input type="hidden" name="action" value="supprimer">
        <button class="btn btn-danger-outline btn-sm" type="submit">Supprimer cette cliente</button>
        <span class="help">À faire si elle le demande (Loi 25). L'historique des rendez-vous reste, sans son nom.</span>
      </form>
    </section>
    <section class="card">
      <h2 class="block-title">Rendez-vous (<?= count($appts) ?>)</h2>
      <?php if (!$appts): ?><p class="muted">Aucun rendez-vous.</p><?php else: ?>
      <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Date</th><th>Prestation</th><th>Coiffeuse</th><th>Statut</th></tr></thead>
        <tbody><?php foreach ($appts as $a): ?>
          <tr><td><a href="/espace/admin/rdv.php?id=<?= (int) $a['id'] ?>"><?= e(fr_date($a['starts_at'])) ?></a></td><td><?= e($a['service_name']) ?></td><td><?= e($a['stylist_name']) ?></td><td><?= status_badge($a['status']) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </section>
    <?php
    page_footer();
    exit;
}

$params = [];
$where = "u.role = 'client'";
if ($search !== '') {
    $where .= ' AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
    $params = [$like, $like, $like, $like];
}
$clients = q("SELECT * FROM (
                SELECT u.*, COUNT(a.id) AS total,
                       SUM(a.status IN ('confirmed','completed')) AS visits,
                       MAX(CASE WHEN a.status IN ('confirmed','completed') THEN a.starts_at END) AS last_visit
                FROM users u LEFT JOIN appointments a ON a.user_id = u.id
                WHERE $where GROUP BY u.id
              ) c ORDER BY c.last_visit IS NULL, c.last_visit DESC, c.created_at DESC LIMIT 200", $params)->fetchAll();

page_header('Clientes', ['admin' => true]);
?>
<div class="page-head"><span class="eyebrow">Espace salon</span><h1>Clientes</h1></div>
<form method="get" class="search-form" role="search">
  <label class="sr-only" for="q">Rechercher une cliente</label>
  <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Nom, téléphone ou courriel">
  <button class="btn btn-outline" type="submit">Rechercher</button>
</form>
<section class="card">
  <?php if (!$clients): ?>
    <p class="muted"><?= $search !== '' ? 'Aucune cliente ne correspond à « ' . e($search) . ' ».' : 'Aucune cliente pour le moment.' ?></p>
  <?php else: ?>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Cliente</th><th>Téléphone</th><th>Courriel</th><th>Visites</th><th>Dernier RDV</th></tr></thead>
    <tbody><?php foreach ($clients as $c): ?>
      <tr>
        <td><a href="/espace/admin/clientes.php?id=<?= (int) $c['id'] ?>"><?= e($c['first_name'] . ' ' . $c['last_name']) ?></a></td>
        <td><?= e($c['phone']) ?></td>
        <td><?= e((string) $c['email'] ?: '—') ?></td>
        <td><?= (int) $c['visits'] ?></td>
        <td><?= $c['last_visit'] ? e(fr_date($c['last_visit'], false)) : '—' ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php page_footer();
