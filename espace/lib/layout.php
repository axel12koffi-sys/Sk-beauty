<?php
/* SK Beauty — gabarit des pages PHP (espace, boutique, blog) */
declare(strict_types=1);

const ASSET_V = '20261213';

function page_header(string $title, array $opt = []): void
{
    $user = current_user();
    $admin = !empty($opt['admin']);
    $public = !empty($opt['public']);
    $cartCount = function_exists('cart_count') ? cart_count() : array_sum((array) ($_SESSION['cart'] ?? []));
    $tag = $admin ? 'Espace salon' : ($public ? 'Afro & naturel' : 'Mon espace');
    ?><!doctype html>
<html lang="fr-CA">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php if (!$public): ?><meta name="robots" content="noindex"><?php endif; ?>
  <title><?= e($title) ?> — SK Beauty</title>
  <?php if (!empty($opt['description'])): ?><meta name="description" content="<?= e($opt['description']) ?>"><?php endif; ?>
  <?php if (!empty($opt['canonical'])): ?><link rel="canonical" href="<?= e(url($opt['canonical'])) ?>">
  <meta property="og:url" content="<?= e(url($opt['canonical'])) ?>"><?php endif; ?>
  <?php if ($public): ?>
  <meta property="og:type" content="<?= e($opt['og_type'] ?? 'website') ?>">
  <meta property="og:site_name" content="SK Beauty">
  <meta property="og:locale" content="fr_CA">
  <meta property="og:title" content="<?= e($title) ?>">
  <?php if (!empty($opt['description'])): ?><meta property="og:description" content="<?= e($opt['description']) ?>"><?php endif; ?>
  <meta property="og:image" content="<?= e(url($opt['image'] ?? '/assets/img/og-image.jpg')) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <?php endif; ?>
  <meta name="theme-color" content="#24150D">
  <link rel="icon" href="/assets/img/favicon-48.png" type="image/png" sizes="48x48">
  <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Manrope:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="/assets/css/style.css?v=<?= ASSET_V ?>">
  <link rel="stylesheet" href="/espace/assets/espace.css?v=<?= ASSET_V ?>">
</head>
<body class="espace<?= $admin ? ' espace-admin' : '' ?><?= $public ? ' espace-public' : '' ?>">
  <a class="skip-link" href="#contenu">Aller au contenu</a>
  <header class="site-header">
    <div class="container">
      <a class="brand" href="/" aria-label="SK Beauty — accueil">
        <img class="brand-icon" src="/assets/img/logo-icon.png" alt="" width="52" height="52">
        <span class="brand-text">
          <span class="brand-name">SK<span class="brand-accent">BEAUTY</span></span>
          <span class="brand-tag"><?= e($tag) ?></span>
        </span>
      </a>
      <nav class="nav" id="nav" aria-label="Navigation principale">
        <?php if ($admin): ?>
          <a href="/espace/admin/">Agenda</a>
          <a href="/espace/admin/nouveau-rdv.php">Nouveau RDV</a>
          <a href="/espace/admin/commandes.php">Commandes</a>
          <a href="/espace/admin/disponibilites.php">Disponibilités</a>
          <a href="/espace/admin/prestations.php">Prestations</a>
          <a href="/espace/admin/produits.php">Produits</a>
          <a href="/espace/admin/blog.php">Blog</a>
          <a href="/espace/admin/photos.php">Photos du site</a>
          <a href="/espace/admin/medias.php">Médiathèque</a>
          <a href="/espace/admin/clientes.php">Clientes</a>
          <a href="/espace/admin/reglages.php">Réglages</a>
        <?php elseif ($public): ?>
          <a href="/#coiffures">Coiffures</a>
          <a href="/galerie.html">Galerie</a>
          <a href="/boutique/">Boutique</a>
          <a href="/blog/">Blog</a>
          <a href="/espace/"><?= $user ? 'Mon espace' : 'Se connecter' ?></a>
          <a class="btn btn-primary nav-cta" href="/espace/reserver.php">Prendre rendez-vous</a>
        <?php elseif ($user): ?>
          <a href="/espace/tableau-de-bord.php">Mes rendez-vous</a>
          <a href="/boutique/">Boutique</a>
          <a href="/espace/profil.php">Mon profil</a>
          <?php if ($user['role'] === 'admin'): ?><a href="/espace/admin/">Espace salon</a><?php endif; ?>
          <a class="btn btn-primary nav-cta" href="/espace/reserver.php">Réserver</a>
        <?php else: ?>
          <a href="/">Le site</a>
          <a href="/boutique/">Boutique</a>
          <a href="/espace/connexion.php">Se connecter</a>
        <?php endif; ?>
        <?php if ($user && !$public): ?>
          <form method="post" action="/espace/deconnexion.php" class="nav-logout">
            <?= csrf_field() ?>
            <button type="submit" class="link-button">Se déconnecter</button>
          </form>
        <?php endif; ?>
      </nav>
      <div class="header-actions">
        <?php if (!$admin): ?>
          <a class="cart-link" href="/boutique/panier.php" aria-label="Panier, <?= $cartCount ?> article<?= $cartCount > 1 ? 's' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
            <?php if ($cartCount): ?><span class="cart-count"><?= $cartCount ?></span><?php endif; ?>
          </a>
          <a class="btn btn-primary" href="/espace/reserver.php"><?= $public ? 'Prendre rendez-vous' : 'Réserver' ?></a>
        <?php endif; ?>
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
        <span>© <?= date('Y') ?> SK Beauty · <a href="/boutique/">Boutique</a> · <a href="/blog/">Blog</a> · <a href="/conditions.html">Conditions</a> · <a href="/confidentialite.html">Confidentialité</a></span>
        <span>Besoin d'aide ? <a href="https://wa.me/18196353783">WhatsApp</a> · <?= e((string) cfg('salon_phone')) ?></span>
      </div>
    </div>
  </footer>
  <script src="/espace/assets/espace.js?v=<?= ASSET_V ?>"></script>
  <?php foreach ($scripts as $s): ?><script src="<?= e($s) ?>?v=<?= ASSET_V ?>"></script><?php endforeach; ?>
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
