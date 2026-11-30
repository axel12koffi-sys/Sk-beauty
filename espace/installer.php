<?php
/* Installation en une fois : crée les tables, les prestations, la première coiffeuse et le compte du salon.
 * Se verrouille automatiquement dès qu'un compte salon existe. */
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';

const SEED_SERVICES = [
    ['femmes', 'Knotless braids', '160 – 250 $', 360], ['femmes', 'Box braids · Tresses', '100 – 280 $', 300],
    ['femmes', 'Micro twists · Vanilles', 'dès 150 $', 360], ['femmes', 'Cornrows · Tresses collées', 'dès 80 $', 120],
    ['femmes', 'Demi-rasta', 'dès 150 $', 240], ['femmes', 'Chignon avec frontal', 'dès 100 $', 120],
    ['femmes', 'Défaire les tresses', 'dès 40 $', 90], ['femmes', 'Pose de perruque', '50 $', 60],
    ['femmes', 'Resserrage de micro locs', '100 – 200 $', 180], ['femmes', 'Resserrage de locs', '150 $', 120],
    ['enfants', 'Tresses simples', 'dès 40 $', 90], ['enfants', 'Cornrows (tresses collées)', 'dès 50 $', 90],
    ['enfants', 'Tresses avec rajouts', 'dès 80 $', 180], ['enfants', 'Twists (vanilles)', 'dès 70 $', 150],
    ['enfants', 'Box braids', 'dès 80 $', 180], ['enfants', 'Coiffures avec perles', 'dès 50 $', 120],
    ['enfants', 'Freestyle', 'dès 60 $', 120],
    ['hommes', 'Tresses (braids)', 'dès 60 $', 120], ['hommes', 'Cornrows', 'dès 60 $', 90],
    ['hommes', 'Freestyle', 'dès 75 $', 120], ['hommes', 'Box braids', 'dès 100 $', 180],
    ['hommes', 'Tresses avec rajouts', 'dès 80 $', 150], ['hommes', 'Twists (vanilles)', 'dès 75 $', 120],
    ['hommes', 'Locks (dreads)', 'dès 100 $', 180],
];

function tables_exist(): bool
{
    try {
        q('SELECT 1 FROM users LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

$dbError = '';
try {
    db();
} catch (Throwable $e) {
    $dbError = 'Connexion à la base impossible : vérifiez db_name, db_user et db_pass dans la configuration.';
}
$locked = !$dbError && tables_exist() && (int) q("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;
$errors = [];

if (!$dbError && !$locked && is_post()) {
    require_post_csrf();
    $first = post_str('first_name', 80);
    $email = mb_strtolower(post_str('email', 190));
    $pass = (string) ($_POST['password'] ?? '');
    $stylist = post_str('stylist', 80) ?: 'Coiffeuse principale';
    if (cfg('cron_key') === '' || !hash_equals((string) cfg('cron_key'), (string) ($_POST['install_key'] ?? ''))) $errors['install_key'] = 'Clé incorrecte : c\'est la valeur de cron_key dans sk-espace-config.php.';
    if (mb_strlen($first) < 2) $errors['first_name'] = 'Indiquez un prénom.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Courriel invalide.';
    if (mb_strlen($pass) < 10) $errors['password'] = '10 caractères minimum pour le compte du salon.';
    if (!$errors) {
        $sql = (string) file_get_contents(__DIR__ . '/install.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            db()->exec($stmt);
        }
        require_once __DIR__ . '/lib/seed.php';
        seed_products();
        q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['schema_version', (string) SCHEMA_VERSION]);
        if ((int) q('SELECT COUNT(*) FROM services')->fetchColumn() === 0) {
            foreach (SEED_SERVICES as $i => [$cat, $name, $price, $dur]) {
                q('INSERT INTO services (category, name, price_label, duration_min, sort) VALUES (?,?,?,?,?)', [$cat, $name, $price, $dur, $i]);
            }
        }
        if ((int) q('SELECT COUNT(*) FROM stylists')->fetchColumn() === 0) {
            q('INSERT INTO stylists (name, sort) VALUES (?, 0)', [$stylist]);
            $sid = (int) db()->lastInsertId();
            for ($d = 0; $d <= 6; $d++) {
                q('INSERT INTO stylist_hours (stylist_id, weekday, start_time, end_time) VALUES (?,?,?,?)', [$sid, $d, '09:00:00', '20:00:00']);
            }
        }
        q("INSERT INTO users (role, first_name, email, password_hash) VALUES ('admin', ?, ?, ?)
           ON DUPLICATE KEY UPDATE role = 'admin', password_hash = VALUES(password_hash)", [$first, $email, password_hash($pass, PASSWORD_DEFAULT)]);
        $admin = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        login_user($admin);
        flash('success', 'Installation terminée ! Vérifiez les horaires et les durées des prestations.');
        redirect('/espace/admin/disponibilites.php');
    }
}

page_header('Installation', ['narrow' => true]);
?>
<section class="auth-card">
  <span class="eyebrow">Espace réservation</span>
  <h1>Installation</h1>
  <?php if ($dbError): ?>
    <div class="alert alert-error"><?= e($dbError) ?></div>
  <?php elseif ($locked): ?>
    <div class="alert alert-info">L'installation est déjà faite. Cette page est verrouillée.</div>
    <a class="btn btn-primary" href="/espace/connexion.php">Se connecter</a>
  <?php else: ?>
    <p class="muted">Cette étape crée la base de données, les <?= count(SEED_SERVICES) ?> prestations du salon et le compte de la propriétaire.</p>
    <form method="post" class="stack" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="install_key">Clé d'installation</label>
        <input id="install_key" name="install_key" type="password" autocomplete="off" required<?= invalid_attr($errors, 'install_key') ?>>
        <span class="help">La valeur de <code>cron_key</code> dans le fichier de configuration.</span>
        <?= field_error($errors, 'install_key') ?>
      </div>
      <div class="field">
        <label for="first_name">Prénom de la propriétaire</label>
        <input id="first_name" name="first_name" required value="<?= e(post_str('first_name', 80)) ?>"<?= invalid_attr($errors, 'first_name') ?>>
        <?= field_error($errors, 'first_name') ?>
      </div>
      <div class="field">
        <label for="email">Courriel de connexion</label>
        <input id="email" name="email" type="email" required value="<?= e(post_str('email', 190)) ?>"<?= invalid_attr($errors, 'email') ?>>
        <?= field_error($errors, 'email') ?>
      </div>
      <div class="field">
        <label for="password">Mot de passe</label>
        <input id="password" name="password" type="password" autocomplete="new-password" minlength="10" required<?= invalid_attr($errors, 'password') ?>>
        <span class="help">10 caractères minimum.</span>
        <?= field_error($errors, 'password') ?>
      </div>
      <div class="field">
        <label for="stylist">Nom de la première coiffeuse</label>
        <input id="stylist" name="stylist" placeholder="Ex. SK Beauty" value="<?= e(post_str('stylist', 80)) ?>">
        <span class="help">Horaires par défaut : 9 h à 20 h, 7 jours sur 7. Modifiables ensuite.</span>
      </div>
      <button class="btn btn-primary btn-block" type="submit">Installer</button>
    </form>
  <?php endif; ?>
</section>
<?php page_footer();
