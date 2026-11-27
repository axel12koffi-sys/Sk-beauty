<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/booking.php';

$user = require_login();

if (is_post()) {
    require_post_csrf();
    if (setting('booking_open') !== '1') {
        flash('error', 'La réservation en ligne est momentanément fermée. Contactez le salon.');
        redirect('/espace/reserver.php');
    }
    $serviceId = (int) ($_POST['service_id'] ?? 0);
    $stylistId = (int) ($_POST['stylist_id'] ?? 0);
    $date = post_str('date', 10);
    $time = post_str('time', 5);
    $pick = fn(string $k, array $allowed) => in_array(post_str($k, 80), $allowed, true) ? post_str($k, 80) : '';
    $extras = array_values(array_intersect(array_map('strval', (array) ($_POST['extras'] ?? [])), EXTRAS));
    $back = '/espace/reserver.php?service=' . $serviceId;

    try {
        if (empty($_POST['accept'])) {
            throw new InvalidArgumentException('Acceptez les conditions de réservation pour continuer.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
            throw new InvalidArgumentException('Choisissez un jour et une heure.');
        }
        if ($stylistId && !q('SELECT id FROM stylists WHERE id = ? AND active = 1', [$stylistId])->fetch()) {
            $stylistId = 0;
        }
        $photo = store_upload($_FILES['photo'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
        $id = create_appointment([
            'user_id' => $user['id'], 'service_id' => $serviceId, 'stylist_id' => $stylistId,
            'date' => $date, 'time' => $time,
            'hair_length' => $pick('hair_length', HAIR_LENGTHS), 'braid_size' => $pick('braid_size', BRAID_SIZES),
            'hair_supply' => $pick('hair_supply', HAIR_SUPPLY), 'extras' => implode(', ', $extras),
            'notes' => post_str('notes', 1000), 'photo_file' => $photo,
        ]);
    } catch (Throwable $e) {
        if ($e instanceof PDOException) {
            log_error('reserver/creation', $e);
        }
        flash('error', $e instanceof PDOException ? 'Une erreur est survenue. Réessayez ou contactez le salon.' : $e->getMessage());
        redirect($back);
    }

    $a = load_appointment($id);
    if ($a['status'] === 'confirmed') {
        notify_confirmed($a);
        flash('success', 'Votre rendez-vous est confirmé !');
        redirect('/espace/rendez-vous.php?id=' . $id);
    }
    try {
        redirect(stripe_checkout_for($a));
    } catch (Throwable $e) {
        log_error('reserver/checkout', $e);
        flash('error', 'Le paiement n\'a pas pu démarrer. Votre créneau est gardé ' . setting_int('hold_minutes') . ' minutes : réessayez ci-dessous.');
        redirect('/espace/rendez-vous.php?id=' . $id);
    }
}

$services = active_services();
$stylists = active_stylists();
$deposit = setting_int('deposit_cents');
$preService = get_int('service');
$preCat = isset($_GET['cat']) && isset(CATEGORIES[$_GET['cat']]) ? $_GET['cat'] : null;
if ($preService) {
    foreach ($services as $s) {
        if ((int) $s['id'] === $preService) {
            $preCat = $s['category'];
        }
    }
}
$preCat = $preCat ?? 'femmes';

page_header('Réserver');
?>
<div class="page-head">
  <span class="eyebrow">Bonjour <?= e($user['first_name']) ?></span>
  <h1>Réserver une coiffure</h1>
  <p class="muted">Choisissez votre coiffure, précisez vos envies, puis un créneau libre. <?= $deposit ? 'Un acompte de ' . e(money($deposit)) . ' confirme votre place.' : '' ?></p>
</div>

<?php if (setting('booking_open') !== '1'): ?>
  <div class="alert alert-info">La réservation en ligne est momentanément fermée. Contactez le salon au <?= e((string) cfg('salon_phone')) ?>.</div>
<?php elseif (!$services || !$stylists): ?>
  <div class="alert alert-info">La réservation en ligne sera bientôt disponible. Contactez le salon au <?= e((string) cfg('salon_phone')) ?>.</div>
<?php else: ?>
<noscript><div class="alert alert-error">Activez JavaScript pour réserver en ligne, ou appelez le salon.</div></noscript>

<ol class="stepper" id="stepper" aria-label="Étapes de la réservation"></ol>

<div class="booking-layout">
  <form class="booking-main" id="booking-form" method="post" enctype="multipart/form-data" novalidate data-deposit="<?= (int) $deposit ?>">
    <?= csrf_field() ?>

    <section class="panel" data-step="coiffure" data-label="Coiffure" aria-labelledby="t1">
      <div class="panel-head">
        <h2 id="t1" tabindex="-1">Quelle coiffure souhaitez-vous ?</h2>
        <p>Les prix varient selon la longueur et la grosseur. Durées indicatives.</p>
      </div>
      <fieldset>
        <legend>Pour qui ?</legend>
        <div class="chip-row" id="cat-list">
          <?php foreach (CATEGORIES as $key => $label): ?>
            <div class="choice">
              <input type="radio" name="category" id="cat-<?= e($key) ?>" value="<?= e($key) ?>"<?= $key === $preCat ? ' checked' : '' ?>>
              <label for="cat-<?= e($key) ?>"><?= e($label) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <fieldset>
        <legend>Coiffure</legend>
        <div class="service-list">
          <?php foreach ($services as $s): ?>
            <div class="choice service-choice" data-cat="<?= e($s['category']) ?>">
              <input type="radio" name="service_id" id="svc-<?= (int) $s['id'] ?>" value="<?= (int) $s['id'] ?>"
                     data-name="<?= e($s['name']) ?>" data-price="<?= e($s['price_label']) ?>" data-duration="<?= (int) $s['duration_min'] ?>"
                     <?= (int) $s['id'] === $preService ? 'checked' : '' ?>>
              <label for="svc-<?= (int) $s['id'] ?>">
                <span class="svc-name"><?= e($s['name']) ?></span>
                <span class="svc-meta"><?= e($s['price_label']) ?><?= $s['price_label'] ? ' · ' : '' ?>env. <?= e(duration_label((int) $s['duration_min'])) ?></span>
              </label>
            </div>
          <?php endforeach; ?>
        </div>
      </fieldset>
    </section>

    <section class="panel" data-step="details" data-label="Détails" aria-labelledby="t2" hidden>
      <div class="panel-head">
        <h2 id="t2" tabindex="-1">Précisez votre coiffure</h2>
        <p>Facultatif, mais ça nous aide à préparer le temps et le matériel.</p>
      </div>
      <?php foreach (['hair_length' => ['Longueur souhaitée', HAIR_LENGTHS], 'braid_size' => ['Grosseur des tresses', BRAID_SIZES], 'hair_supply' => ['Mèches', HAIR_SUPPLY]] as $name => [$legend, $opts]): ?>
        <fieldset>
          <legend><?= e($legend) ?></legend>
          <div class="chip-row">
            <?php foreach ($opts as $i => $o): ?>
              <div class="choice">
                <input type="radio" name="<?= e($name) ?>" id="<?= e($name . $i) ?>" value="<?= e($o) ?>">
                <label for="<?= e($name . $i) ?>"><?= e($o) ?></label>
              </div>
            <?php endforeach; ?>
          </div>
        </fieldset>
      <?php endforeach; ?>
      <fieldset>
        <legend>Options</legend>
        <div class="chip-row">
          <?php foreach (EXTRAS as $i => $o): ?>
            <div class="choice check">
              <input type="checkbox" name="extras[]" id="ex<?= $i ?>" value="<?= e($o) ?>">
              <label for="ex<?= $i ?>"><span class="box"></span><span><?= e($o) ?></span></label>
            </div>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="fields">
        <div class="field">
          <label for="notes">Précisions <span class="opt">(couleur des mèches, cuir chevelu sensible…)</span></label>
          <textarea id="notes" name="notes" rows="3" maxlength="1000"></textarea>
        </div>
        <div class="field">
          <label for="photo">Photo d'inspiration <span class="opt">(facultatif)</span></label>
          <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp,image/heic">
          <span class="help">JPG, PNG ou WEBP, 5 Mo maximum.</span>
        </div>
      </div>
    </section>

    <section class="panel" data-step="date" data-label="Date & heure" aria-labelledby="t3" hidden>
      <div class="panel-head">
        <h2 id="t3" tabindex="-1">Choisissez votre créneau</h2>
        <p>Seuls les créneaux réellement libres sont affichés.</p>
      </div>
      <?php if (count($stylists) > 1): ?>
        <fieldset>
          <legend>Coiffeuse</legend>
          <div class="chip-row" id="stylist-list">
            <div class="choice"><input type="radio" name="stylist_id" id="sty-0" value="0" checked><label for="sty-0">Peu importe</label></div>
            <?php foreach ($stylists as $st): ?>
              <div class="choice"><input type="radio" name="stylist_id" id="sty-<?= (int) $st['id'] ?>" value="<?= (int) $st['id'] ?>" data-name="<?= e($st['name']) ?>"><label for="sty-<?= (int) $st['id'] ?>"><?= e($st['name']) ?></label></div>
            <?php endforeach; ?>
          </div>
        </fieldset>
      <?php else: ?>
        <input type="hidden" name="stylist_id" value="0">
      <?php endif; ?>
      <div class="slot-picker" id="slot-picker" data-mode="new"></div>
    </section>

    <section class="panel" data-step="recap" data-label="Confirmation" aria-labelledby="t4" hidden>
      <div class="panel-head">
        <h2 id="t4" tabindex="-1">Vérifiez et confirmez</h2>
        <p><?= $deposit ? 'Vous serez redirigée vers le paiement sécurisé Stripe pour l\'acompte de ' . e(money($deposit)) . '. Le reste se règle au salon.' : 'Votre rendez-vous sera confirmé immédiatement.' ?></p>
      </div>
      <dl class="recap" id="recap"></dl>
      <div class="consent">
        <div class="row">
          <input id="accept" name="accept" type="checkbox" value="1">
          <label for="accept">J'accepte les <a href="/conditions.html" target="_blank">conditions de réservation</a>. Report ou annulation avec remboursement de l'acompte possibles jusqu'à <?= setting_int('cancel_cutoff_hours') ?> h avant le rendez-vous.</label>
        </div>
      </div>
    </section>

    <div class="form-alert" id="form-alert" role="alert" hidden></div>
    <div class="form-nav">
      <button type="button" class="btn btn-outline" id="btn-back" hidden>← Retour</button>
      <div class="right">
        <span class="form-hint" id="form-hint" aria-live="polite"></span>
        <button type="button" class="btn btn-primary" id="btn-next">Continuer</button>
      </div>
    </div>
  </form>

  <aside class="summary" aria-label="Votre réservation">
    <h2>Votre réservation</h2>
    <dl id="summary"></dl>
    <?php if ($deposit): ?>
      <div class="fee"><span>Acompte à régler en ligne</span><strong><?= e(money($deposit)) ?></strong></div>
    <?php endif; ?>
    <div class="help-box">
      <span>Paiement sécurisé par Stripe. Vous gérez ensuite votre rendez-vous depuis <a href="/espace/tableau-de-bord.php">votre espace</a>.</span>
    </div>
  </aside>
</div>
<?php endif; ?>
<?php page_footer(['/espace/assets/slots.js', '/espace/assets/reserver.js']);
