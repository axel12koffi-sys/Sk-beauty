<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/mail.php';

$token = isset($_GET['token']) && is_string($_GET['token']) ? preg_replace('/[^a-f0-9]/', '', $_GET['token']) : '';
$errors = [];
$sent = false;

if ($token !== '') {
    $user = q('SELECT * FROM users WHERE reset_token_hash = ? AND reset_expires_at > NOW()', [hash('sha256', $token)])->fetch();
    if (is_post() && $user) {
        require_post_csrf();
        $p = (string) ($_POST['password'] ?? '');
        if (mb_strlen($p) < 8) {
            $errors['password'] = '8 caractères minimum.';
        } else {
            q('UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL WHERE id = ?', [password_hash($p, PASSWORD_DEFAULT), $user['id']]);
            login_user($user);
            flash('success', 'Mot de passe mis à jour.');
            redirect($user['role'] === 'admin' ? '/espace/admin/' : '/espace/tableau-de-bord.php');
        }
    }
} elseif (is_post()) {
    require_post_csrf();
    $email = mb_strtolower(post_str('email', 190));
    if (!too_many_attempts($email)) {
        record_attempt($email);
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) ? q('SELECT * FROM users WHERE email = ?', [$email])->fetch() : null;
        if ($user) {
            $raw = bin2hex(random_bytes(32));
            q('UPDATE users SET reset_token_hash = ?, reset_expires_at = NOW() + INTERVAL 1 HOUR WHERE id = ?', [hash('sha256', $raw), $user['id']]);
            notify_password_reset($user, $raw);
        }
    }
    $sent = true; // même message que le compte existe ou non
}

page_header('Mot de passe', ['narrow' => true]);
?>
<section class="auth-card">
  <span class="eyebrow">Mon espace</span>
<?php if ($token !== ''): ?>
  <?php if (empty($user)): ?>
    <h1>Lien expiré</h1>
    <p class="muted">Ce lien n'est plus valable. Demandez-en un nouveau.</p>
    <a class="btn btn-primary" href="/espace/mot-de-passe.php">Recevoir un nouveau lien</a>
  <?php else: ?>
    <h1>Nouveau mot de passe</h1>
    <form method="post" class="stack" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="password">Nouveau mot de passe</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'password') ?>>
        <span class="help">8 caractères minimum.</span>
        <?= field_error($errors, 'password') ?>
      </div>
      <button class="btn btn-primary btn-block" type="submit">Enregistrer et me connecter</button>
    </form>
  <?php endif; ?>
<?php elseif ($sent): ?>
  <h1>Vérifiez vos courriels</h1>
  <p class="muted">Si un compte existe avec cette adresse, vous allez recevoir un lien pour choisir un nouveau mot de passe. Pensez à regarder dans les indésirables.</p>
  <a class="link-arrow" href="/espace/connexion.php">← Retour à la connexion</a>
<?php else: ?>
  <h1>Mot de passe oublié</h1>
  <p class="muted">Indiquez votre courriel, nous vous envoyons un lien pour en choisir un nouveau.</p>
  <form method="post" class="stack" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">Courriel</label>
      <input id="email" name="email" type="email" autocomplete="email" required>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Recevoir le lien</button>
  </form>
  <p class="auth-links"><a href="/espace/connexion.php">← Retour à la connexion</a></p>
<?php endif; ?>
</section>
<?php page_footer();
