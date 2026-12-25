<?php
/* Le salon ajoute un rendez-vous pris par téléphone, WhatsApp ou sur place. */
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';
require dirname(__DIR__) . '/lib/booking.php';

require_admin();
$services = q("SELECT * FROM services WHERE archived = 0 ORDER BY active DESC, FIELD(category, 'femmes', 'enfants', 'hommes'), sort, name")->fetchAll();
$stylists = active_stylists();
$prefill = get_int('cliente') ? q('SELECT * FROM users WHERE id = ?', [get_int('cliente')])->fetch() : null;

if (is_post()) {
    require_post_csrf();
    try {
        $email = mb_strtolower(post_str('email', 190));
        $phone = post_str('phone', 30);
        $first = post_str('first_name', 80);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Courriel invalide.');
        }
        $client = $email !== '' ? q('SELECT * FROM users WHERE email = ?', [$email])->fetch() : null;
        if (!$client && $phone !== '') {
            $client = q("SELECT * FROM users WHERE role = 'client' AND REPLACE(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'(',''),')','') = ?", [preg_replace('/\D/', '', $phone)])->fetch();
        }
        if (!$client) {
            if (mb_strlen($first) < 2 || !valid_phone($phone)) {
                throw new InvalidArgumentException('Nouvelle cliente : indiquez au moins son prénom et son téléphone.');
            }
            q('INSERT INTO users (first_name, last_name, email, phone) VALUES (?,?,?,?)', [$first, post_str('last_name', 80), $email !== '' ? $email : null, $phone]);
            $client = q('SELECT * FROM users WHERE id = ?', [(int) db()->lastInsertId()])->fetch();
        }
        $paid = $_POST['payment'] ?? 'aucun';
        $date = post_str('date', 10);
        $time = post_str('time', 5);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
            throw new InvalidArgumentException('Choisissez un jour et une heure.');
        }
        $deposit = setting_int('deposit_cents');
        $id = create_appointment([
            'user_id' => $client['id'], 'service_id' => (int) ($_POST['service_id'] ?? 0), 'stylist_id' => (int) ($_POST['stylist_id'] ?? 0),
            'duration_min' => max(15, min(720, (int) ($_POST['duration_min'] ?? 0))),
            'date' => $date, 'time' => $time, 'notes' => post_str('notes', 1000), 'status' => 'confirmed',
            'deposit_cents' => $paid === 'salon' ? $deposit : 0, 'payment_method' => $paid === 'salon' ? 'salon' : 'aucun',
            'paid_at' => $paid === 'salon' ? date('Y-m-d H:i:s') : null,
        ], true);
        $a = load_appointment($id);
        if (!empty($_POST['notify']) && $a['email']) {
            notify_confirmed($a);
        }
        flash('success', 'Rendez-vous ajouté à l\'agenda.');
        redirect('/espace/admin/rdv.php?id=' . $id);
    } catch (Throwable $e) {
        flash('error', $e instanceof PDOException ? 'Une erreur est survenue.' : $e->getMessage());
        redirect('/espace/admin/nouveau-rdv.php');
    }
}

page_header('Nouveau rendez-vous', ['admin' => true]);
?>
<div class="page-head"><span class="eyebrow">Espace salon</span><h1>Ajouter un rendez-vous</h1>
  <p class="muted">Pour une réservation prise par téléphone, WhatsApp ou au salon. Le créneau est bloqué dans l'agenda en ligne.</p></div>
<form method="post" class="card stack-lg" novalidate>
  <?= csrf_field() ?>
  <fieldset>
    <legend>Cliente</legend>
    <p class="help">Si le courriel ou le téléphone correspond à une cliente existante, le rendez-vous lui est rattaché.</p>
    <div class="fields-2">
      <div class="field"><label for="first_name">Prénom</label><input id="first_name" name="first_name" value="<?= e($prefill['first_name'] ?? '') ?>"></div>
      <div class="field"><label for="last_name">Nom</label><input id="last_name" name="last_name" value="<?= e($prefill['last_name'] ?? '') ?>"></div>
      <div class="field"><label for="phone">Téléphone</label><input id="phone" name="phone" type="tel" value="<?= e($prefill['phone'] ?? '') ?>"></div>
      <div class="field"><label for="email">Courriel <span class="opt">(facultatif)</span></label><input id="email" name="email" type="email" value="<?= e((string) ($prefill['email'] ?? '')) ?>"></div>
    </div>
  </fieldset>
  <fieldset>
    <legend>Prestation</legend>
    <div class="fields-2">
      <div class="field">
        <label for="service_id">Coiffure</label>
        <select id="service_id" name="service_id">
          <?php foreach ($services as $s): ?>
            <option value="<?= (int) $s['id'] ?>" data-duration="<?= (int) $s['duration_min'] ?>"><?= e(CATEGORIES[$s['category']] ?? $s['category']) ?> · <?= e($s['name']) ?><?= $s['active'] ? '' : ' (inactive)' ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="duration_min">Durée (minutes)</label>
        <input id="duration_min" name="duration_min" type="number" min="15" max="720" step="15" value="<?= (int) ($services[0]['duration_min'] ?? 120) ?>">
      </div>
      <div class="field">
        <label for="stylist_id">Coiffeuse</label>
        <select id="stylist_id" name="stylist_id">
          <?php if (count($stylists) > 1): ?><option value="0">Première disponible</option><?php endif; ?>
          <?php foreach ($stylists as $st): ?><option value="<?= (int) $st['id'] ?>"><?= e($st['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="payment">Acompte</label>
        <select id="payment" name="payment">
          <option value="aucun">Pas d'acompte</option>
          <option value="salon">Acompte réglé au salon (<?= e(money(setting_int('deposit_cents'))) ?>)</option>
        </select>
      </div>
    </div>
  </fieldset>
  <fieldset>
    <legend>Date et heure</legend>
    <div class="slot-picker" data-auto data-admin="1" data-service-input="#service_id" data-duration-input="#duration_min" data-stylist-input="#stylist_id" data-submit="#btn-create"></div>
  </fieldset>
  <div class="field"><label for="notes">Notes</label><textarea id="notes" name="notes" rows="2" maxlength="1000"></textarea></div>
  <label class="check-inline"><input type="checkbox" name="notify" value="1" checked> Envoyer la confirmation par courriel à la cliente (si courriel)</label>
  <div><button class="btn btn-primary" id="btn-create" type="submit">Ajouter à l'agenda</button></div>
</form>
<?php page_footer(['/espace/assets/slots.js', '/espace/assets/admin.js']);
