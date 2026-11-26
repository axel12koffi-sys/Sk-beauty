<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';

$retour = safe_return($_GET['retour'] ?? $_POST['retour'] ?? null);
if (current_user()) {
    redirect($retour);
}

$email = '';
$error = '';
if (is_post()) {
    require_post_csrf();
    $email = mb_strtolower(post_str('email', 190));
    $password = (string) ($_POST['password'] ?? '');
    if (too_many_attempts($email)) {
        $error = 'Trop de tentatives. Patientez 15 minutes, ou réinitialisez votre mot de passe.';
    } else {
        $user = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if ($user && $user['password_hash'] && password_verify($password, $user['password_hash'])) {
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            login_user($user);
            if ($user['role'] === 'admin' && $retour === '/espace/tableau-de-bord.php') {
                $retour = '/espace/admin/';
            }
            redirect($retour);
        }
        record_attempt($email);
        $error = 'Courriel ou mot de passe incorrect.';
    }
}

page_header('Connexion', ['narrow' => true]);
?>
<section class="auth-card">
  <span class="eyebrow">Mon espace</span>
  <h1>Se connecter</h1>
  <p class="muted">Retrouvez vos rendez-vous, reportez-les ou annulez-les en quelques clics.</p>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="stack" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="retour" value="<?= e($retour) ?>">
    <div class="field">
      <label for="email">Courriel</label>
      <input id="email" name="email" type="email" autocomplete="email" required value="<?= e($email) ?>">
    </div>
    <div class="field">
      <label for="password">Mot de passe</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Se connecter</button>
  </form>
  <p class="auth-links">
    <a href="/espace/mot-de-passe.php">Mot de passe oublié ?</a>
    <span>Pas encore de compte ? <a href="/espace/inscription.php?retour=<?= e(rawurlencode($retour)) ?>">Créer mon espace</a></span>
  </p>
</section>
<?php page_footer();
