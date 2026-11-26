<?php
/* SK Beauty — gabarit des pages de l'espace */
declare(strict_types=1);

function page_header(string $title, array $opt = []): void
{
    $user = current_user();
    $admin = !empty($opt['admin']);
    $v = '20261126';
    ?><!doctype html>
<html lang="fr-CA">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?= e($title) ?> — SK Beauty</title>
  <meta name="theme-color" content="#24150D">
  <link rel="icon" href="/assets/img/favicon-48.png" type="image/png" sizes="48x48">
  <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Manrope:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="/assets/css/style.css?v=<?= $v ?>">
  <link rel="stylesheet" href="/espace/assets/espace.css?v=<?= $v ?>">
</head>
<body class="espace<?= $admin ? ' espace-admin' : '' ?>">
  <a class="skip-link" href="#contenu">Aller au contenu</a>
  <header class="site-header">
    <div class="container">
      <a class="brand" href="/" aria-label="SK Beauty — site">
        <img class="brand-icon" src="/assets/img/logo-icon.png" alt="" width="52" height="52">
        <span class="brand-text">
          <span class="brand-name">SK<span class="brand-accent">BEAUTY</span></span>
          <span class="brand-tag"><?= $admin ? 'Espace salon' : 'Mon espace' ?></span>
        </span>
      </a>
      <nav class="nav" id="nav" aria-label="Navigation de l'espace">
        <?php if ($admin): ?>
          <a href="/espace/admin/">Agenda</a>
          <a href="/espace/admin/nouveau-rdv.php">Nouveau RDV</a>
          <a href="/espace/admin/disponibilites.php">Disponibilités</a>
          <a href="/espace/admin/prestations.php">Prestations</a>
          <a href="/espace/admin/clientes.php">Clientes</a>
          <a href="/espace/admin/reglages.php">Réglages</a>
        <?php elseif ($user): ?>
          <a href="/espace/tableau-de-bord.php">Mes rendez-vous</a>
          <a href="/espace/profil.php">Mon profil</a>
          <?php if ($user['role'] === 'admin'): ?><a href="/espace/admin/">Espace salon</a><?php endif; ?>
          <a class="btn btn-primary nav-cta" href="/espace/reserver.php">Réserver</a>
        <?php else: ?>
          <a href="/">Le site</a>
          <a href="/galerie.html">Galerie</a>
          <a href="/espace/connexion.php">Se connecter</a>
        <?php endif; ?>
        <?php if ($user): ?>
          <form method="post" action="/espace/deconnexion.php" class="nav-logout">
            <?= csrf_field() ?>
            <button type="submit" class="link-button">Se déconnecter</button>
          </form>
        <?php endif; ?>
      </nav>
      <div class="header-actions">
        <?php if (!$admin): ?><a class="btn btn-primary" href="/espace/reserver.php">Réserver</a><?php endif; ?>
        <button class="menu-toggle" type="button" aria-controls="nav" aria-expanded="false" aria-label="Ouvrir le menu">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
      </div>
    </div>
  </header>
  <main id="contenu" class="espace-main">
    <div class="container<?= !empty($opt['narrow']) ? ' container-narrow' : '' ?>">
      <?php foreach (take_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
<?php
}

function page_footer(array $scripts = []): void
{
    ?>
    </div>
  </main>
  <footer class="site-footer">
    <div class="container">
      <div class="footer-bottom" style="border-top:0;padding-top:0">
        <span>© <?= date('Y') ?> SK Beauty · <a href="/conditions.html">Conditions</a> · <a href="/confidentialite.html">Confidentialité</a></span>
        <span>Besoin d'aide ? <a href="https://wa.me/18196353783">WhatsApp</a> · <?= e((string) cfg('salon_phone')) ?></span>
      </div>
    </div>
  </footer>
  <script src="/espace/assets/espace.js?v=20261126"></script>
  <?php foreach ($scripts as $s): ?><script src="<?= e($s) ?>?v=20261126"></script><?php endforeach; ?>
</body>
</html>
<?php
}

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<span class="field-error" id="err-' . e($key) . '">' . e($errors[$key]) . '</span>' : '';
}

function invalid_attr(array $errors, string $key): string
{
    return isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';
}
