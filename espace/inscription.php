<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/mail.php';

$retour = safe_return($_GET['retour'] ?? $_POST['retour'] ?? null);
if (current_user()) {
    redirect($retour);
}

$v = ['first_name' => '', 'last_name' => '', 'email' => '', 'phone' => ''];
$errors = [];
if (is_post()) {
    require_post_csrf();
    foreach (['first_name' => 80, 'last_name' => 80, 'email' => 190, 'phone' => 30] as $k => $max) {
        $v[$k] = post_str($k, $max);
    }
    $v['email'] = mb_strtolower($v['email']);
    $password = (string) ($_POST['password'] ?? '');

    if (mb_strlen($v['first_name']) < 2) $errors['first_name'] = 'Indiquez votre prénom.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Adresse courriel invalide.';
    if (!valid_phone($v['phone'])) $errors['phone'] = 'Numéro à 10 chiffres requis.';
    if (mb_strlen($password) < 8) $errors['password'] = '8 caractères minimum.';
    if (empty($_POST['consent'])) $errors['consent'] = 'Acceptez la politique de confidentialité pour continuer.';
    if (!$errors && too_many_attempts($v['email'])) $errors['email'] = 'Trop de tentatives. Patientez quelques minutes.';

    if (!$errors) {
        $existing = q('SELECT id, password_hash FROM users WHERE email = ?', [$v['email']])->fetch();
        if ($existing && $existing['password_hash']) {
            record_attempt($v['email']);
            $errors['email'] = 'Un compte existe déjà avec ce courriel. Connectez-vous ou réinitialisez votre mot de passe.';
        } elseif ($existing) {
            // Fiche créée par le salon (RDV par téléphone) : on vérifie l'adresse par courriel avant d'ouvrir l'accès.
            record_attempt($v['email']);
            $raw = bin2hex(random_bytes(32));
            q('UPDATE users SET reset_token_hash = ?, reset_expires_at = NOW() + INTERVAL 1 HOUR WHERE id = ?', [hash('sha256', $raw), $existing['id']]);
            notify_password_reset(q('SELECT * FROM users WHERE id = ?', [$existing['id']])->fetch(), $raw);
            flash('info', 'Le salon a déjà une fiche à ce courriel. Nous vous avons envoyé un lien pour activer votre espace : vérifiez vos courriels.');
            redirect('/espace/connexion.php');
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            q('INSERT INTO users (first_name, last_name, email, phone, password_hash) VALUES (?,?,?,?,?)',
                [$v['first_name'], $v['last_name'], $v['email'], $v['phone'], $hash]);
            $id = (int) db()->lastInsertId();
            $user = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
            login_user($user);
            notify_welcome($user);
            flash('success', 'Bienvenue ' . $user['first_name'] . ' ! Votre espace est créé.');
            redirect($retour === '/espace/tableau-de-bord.php' ? '/espace/reserver.php' : $retour);
        }
    }
}

page_header('Créer mon espace', ['narrow' => true]);
?>
<section class="auth-card">
  <span class="eyebrow">Mon espace</span>
  <h1>Créer mon espace</h1>
  <p class="muted">Un compte pour réserver, payer l'acompte et gérer vos rendez-vous.</p>
  <form method="post" class="stack" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="retour" value="<?= e($retour) ?>">
    <div class="fields-2">
      <div class="field">
        <label for="first_name">Prénom *</label>
        <input id="first_name" name="first_name" autocomplete="given-name" required maxlength="80" value="<?= e($v['first_name']) ?>"<?= invalid_attr($errors, 'first_name') ?>>
        <?= field_error($errors, 'first_name') ?>
      </div>
      <div class="field">
        <label for="last_name">Nom</label>
        <input id="last_name" name="last_name" autocomplete="family-name" maxlength="80" value="<?= e($v['last_name']) ?>">
      </div>
    </div>
    <div class="field">
      <label for="email">Courriel *</label>
      <input id="email" name="email" type="email" autocomplete="email" required value="<?= e($v['email']) ?>"<?= invalid_attr($errors, 'email') ?>>
      <?= field_error($errors, 'email') ?>
    </div>
    <div class="field">
      <label for="phone">Téléphone *</label>
      <input id="phone" name="phone" type="tel" autocomplete="tel" required placeholder="(819) 000-0000" value="<?= e($v['phone']) ?>"<?= invalid_attr($errors, 'phone') ?>>
      <?= field_error($errors, 'phone') ?>
    </div>
    <div class="field">
      <label for="password">Mot de passe *</label>
      <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'password') ?>>
      <span class="help">8 caractères minimum.</span>
      <?= field_error($errors, 'password') ?>
    </div>
    <div class="check-row">
      <input id="consent" name="consent" type="checkbox" value="1"<?= !empty($_POST['consent']) ? ' checked' : '' ?><?= invalid_attr($errors, 'consent') ?>>
      <label for="consent">J'accepte que SK Beauty conserve mes coordonnées pour gérer mes rendez-vous (<a href="/confidentialite.html" target="_blank">politique de confidentialité</a>).</label>
    </div>
    <?= field_error($errors, 'consent') ?>
    <button class="btn btn-primary btn-block" type="submit">Créer mon espace</button>
  </form>
  <p class="auth-links"><span>Déjà un compte ? <a href="/espace/connexion.php?retour=<?= e(rawurlencode($retour)) ?>">Se connecter</a></span></p>
</section>
<?php page_footer();
