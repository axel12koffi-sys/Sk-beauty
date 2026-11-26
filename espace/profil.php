<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';

$user = require_login();
$errors = [];
$v = $user;

if (is_post()) {
    require_post_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'infos') {
        $v['first_name'] = post_str('first_name', 80);
        $v['last_name'] = post_str('last_name', 80);
        $v['phone'] = post_str('phone', 30);
        $v['email'] = mb_strtolower(post_str('email', 190));
        if (mb_strlen($v['first_name']) < 2) $errors['first_name'] = 'Indiquez votre prénom.';
        if (!valid_phone($v['phone'])) $errors['phone'] = 'Numéro à 10 chiffres requis.';
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Adresse courriel invalide.';
        elseif ($v['email'] !== $user['email'] && q('SELECT id FROM users WHERE email = ? AND id <> ?', [$v['email'], $user['id']])->fetch()) $errors['email'] = 'Ce courriel est déjà utilisé.';
        if (!$errors) {
            q('UPDATE users SET first_name = ?, last_name = ?, phone = ?, email = ? WHERE id = ?', [$v['first_name'], $v['last_name'], $v['phone'], $v['email'], $user['id']]);
            flash('success', 'Profil mis à jour.');
            redirect('/espace/profil.php');
        }
    } elseif ($action === 'password') {
        $old = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        if (!$user['password_hash'] || !password_verify($old, $user['password_hash'])) $errors['current_password'] = 'Mot de passe actuel incorrect.';
        if (mb_strlen($new) < 8) $errors['new_password'] = '8 caractères minimum.';
        if (!$errors) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            flash('success', 'Mot de passe modifié.');
            redirect('/espace/profil.php');
        }
    }
}

page_header('Mon profil', ['narrow' => true]);
?>
<div class="page-head"><span class="eyebrow">Mon espace</span><h1>Mon profil</h1></div>
<form method="post" class="card stack" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="infos">
  <h2 class="block-title">Mes coordonnées</h2>
  <div class="fields-2">
    <div class="field">
      <label for="first_name">Prénom</label>
      <input id="first_name" name="first_name" autocomplete="given-name" value="<?= e($v['first_name']) ?>"<?= invalid_attr($errors, 'first_name') ?>>
      <?= field_error($errors, 'first_name') ?>
    </div>
    <div class="field">
      <label for="last_name">Nom</label>
      <input id="last_name" name="last_name" autocomplete="family-name" value="<?= e($v['last_name']) ?>">
    </div>
  </div>
  <div class="field">
    <label for="email">Courriel</label>
    <input id="email" name="email" type="email" autocomplete="email" value="<?= e((string) $v['email']) ?>"<?= invalid_attr($errors, 'email') ?>>
    <?= field_error($errors, 'email') ?>
  </div>
  <div class="field">
    <label for="phone">Téléphone</label>
    <input id="phone" name="phone" type="tel" autocomplete="tel" value="<?= e($v['phone']) ?>"<?= invalid_attr($errors, 'phone') ?>>
    <?= field_error($errors, 'phone') ?>
  </div>
  <button class="btn btn-primary" type="submit">Enregistrer mes coordonnées</button>
</form>

<form method="post" class="card stack" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="password">
  <h2 class="block-title">Mot de passe</h2>
  <div class="field">
    <label for="current_password">Mot de passe actuel</label>
    <input id="current_password" name="current_password" type="password" autocomplete="current-password"<?= invalid_attr($errors, 'current_password') ?>>
    <?= field_error($errors, 'current_password') ?>
  </div>
  <div class="field">
    <label for="new_password">Nouveau mot de passe</label>
    <input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="8"<?= invalid_attr($errors, 'new_password') ?>>
    <span class="help">8 caractères minimum.</span>
    <?= field_error($errors, 'new_password') ?>
  </div>
  <button class="btn btn-outline" type="submit">Changer mon mot de passe</button>
</form>
<p class="muted small">Pour supprimer votre compte et vos données, écrivez au salon : <a href="mailto:<?= e((string) cfg('salon_email')) ?>"><?= e((string) cfg('salon_email')) ?></a>.</p>
<?php page_footer();
