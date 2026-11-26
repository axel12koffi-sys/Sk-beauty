<?php
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/layout.php';

require_admin();

$fields = [
    'deposit_cents' => ['Acompte demandé en ligne ($)', 'money', 0, 500],
    'cancel_cutoff_hours' => ['Report et annulation possibles jusqu\'à (heures avant)', 'int', 0, 336],
    'refund_before_cutoff' => ['Rembourser l\'acompte si annulation avant ce délai', 'bool'],
    'min_notice_hours' => ['Délai minimum pour réserver (heures)', 'int', 0, 168],
    'max_days_ahead' => ['Réservation possible jusqu\'à (jours)', 'int', 1, 180],
    'slot_step' => ['Intervalle entre les créneaux proposés (minutes)', 'int', 15, 120],
    'hold_minutes' => ['Créneau gardé pendant le paiement (minutes)', 'int', 30, 120],
    'reminder_hours' => ['Rappel par courriel (heures avant)', 'int', 1, 72],
    'booking_open' => ['Réservation en ligne ouverte', 'bool'],
    'shop_open' => ['Boutique en ligne ouverte', 'bool'],
    'allow_pickup' => ['Boutique : retrait au salon', 'bool'],
    'allow_with_appt' => ['Boutique : récupération lors d\'un rendez-vous', 'bool'],
    'allow_shipping' => ['Boutique : livraison par la poste', 'bool'],
    'shipping_cents' => ['Frais de livraison ($)', 'money', 0, 200],
    'free_shipping_cents' => ['Livraison offerte dès ($, 0 = jamais)', 'money', 0, 1000],
    'tax_percent' => ['Taxes sur les produits (%) — 14,975 si le salon perçoit la TPS et la TVQ', 'float', 0, 30],
];

if (is_post()) {
    require_post_csrf();
    foreach ($fields as $k => $f) {
        if ($f[1] === 'bool') {
            $v = empty($_POST[$k]) ? '0' : '1';
        } elseif ($f[1] === 'float') {
            $v = (string) round(max($f[2], min($f[3], (float) str_replace(',', '.', (string) ($_POST[$k] ?? '0')))), 3);
        } elseif ($f[1] === 'money') {
            $v = (string) (int) round(max($f[2], min($f[3], (float) str_replace(',', '.', (string) ($_POST[$k] ?? '0')))) * 100);
        } else {
            $v = (string) max($f[2], min($f[3], (int) ($_POST[$k] ?? 0)));
        }
        q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
    }
    flash('success', 'Réglages enregistrés.');
    redirect('/espace/admin/reglages.php');
}

page_header('Réglages', ['admin' => true]);
?>
<div class="page-head"><span class="eyebrow">Espace salon</span><h1>Réglages de la réservation</h1></div>
<form method="post" class="card stack settings-form" novalidate>
  <?= csrf_field() ?>
  <?php foreach ($fields as $k => $f): ?>
    <?php if ($f[1] === 'bool'): ?>
      <label class="check-inline"><input type="checkbox" name="<?= e($k) ?>" value="1"<?= setting($k) === '1' ? ' checked' : '' ?>> <?= e($f[0]) ?></label>
    <?php else: ?>
      <div class="field field-inline">
        <label for="<?= e($k) ?>"><?= e($f[0]) ?></label>
        <input id="<?= e($k) ?>" name="<?= e($k) ?>" type="number" min="<?= $f[2] ?>" max="<?= $f[3] ?>" step="<?= $f[1] === 'money' ? '0.01' : ($f[1] === 'float' ? '0.001' : '1') ?>"
               value="<?= e($f[1] === 'money' ? number_format(setting_int($k) / 100, 2, '.', '') : setting($k)) ?>">
      </div>
    <?php endif; ?>
  <?php endforeach; ?>
  <p class="help">Les conditions affichées aux clientes (page Conditions) doivent refléter ces règles.</p>
  <div><button class="btn btn-primary" type="submit">Enregistrer</button></div>
</form>
<?php page_footer();
