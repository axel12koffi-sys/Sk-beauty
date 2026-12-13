<?php
/* SK Beauty — gabarit des pages PHP (espace, boutique, blog) */
declare(strict_types=1);

const ASSET_V = '20261213b';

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
<body class="espace<?= $admin ? ' espace-admin admin-shell' : '' ?><?= $public ? ' espace-public' : '' ?>">
  <a class="skip-link" href="#contenu">Aller au contenu</a>
  <?php if ($admin) { admin_sidebar(); return; } ?>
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
        <?php if ($public): ?>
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
    if (!empty($GLOBALS['sk_admin_shell'])) {
        ?>
    </div>
    <p class="admin-foot">SK Beauty · Espace salon · <a href="https://wa.me/18196353783">Aide</a></p>
  </main>
  <script src="/espace/assets/espace.js?v=<?= ASSET_V ?>"></script>
  <?php foreach ($scripts as $s): ?><script src="<?= e($s) ?>?v=<?= ASSET_V ?>"></script><?php endforeach; ?>
</body>
</html>
<?php
        return;
    }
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

/* ---------- Espace salon : menu latéral ---------- */

const ADMIN_MENU = [
    'Rendez-vous' => [
        ['agenda', '/espace/admin/', 'Agenda', ['index.php', 'rdv.php', 'nouveau-rdv.php']],
        ['clock', '/espace/admin/disponibilites.php', 'Disponibilités', ['disponibilites.php']],
        ['scissors', '/espace/admin/prestations.php', 'Prestations', ['prestations.php']],
        ['users', '/espace/admin/clientes.php', 'Clientes', ['clientes.php']],
    ],
    'Boutique' => [
        ['bag', '/espace/admin/commandes.php', 'Commandes', ['commandes.php']],
        ['box', '/espace/admin/produits.php', 'Produits', ['produits.php']],
    ],
    'Site web' => [
        ['image', '/espace/admin/photos.php', 'Photos du site', ['photos.php']],
        ['folder', '/espace/admin/medias.php', 'Médiathèque', ['medias.php']],
        ['pen', '/espace/admin/blog.php', 'Blog', ['blog.php']],
    ],
];

function admin_icon(string $name): string
{
    $paths = [
        'agenda' => '<rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'scissors' => '<circle cx="6.5" cy="7" r="2.5"/><circle cx="6.5" cy="17" r="2.5"/><path d="M8.6 8.4 19 16M8.6 15.6 19 8"/>',
        'users' => '<circle cx="9" cy="8.5" r="3.2"/><path d="M3.5 19c.6-3.1 2.8-4.8 5.5-4.8s4.9 1.7 5.5 4.8"/><path d="M15.5 5.6a3 3 0 0 1 0 5.8M17.5 14.6c1.6.6 2.6 2 3 4.4"/>',
        'bag' => '<path d="M5.5 8h13l-1 12h-11l-1-12z"/><path d="M9 8a3 3 0 0 1 6 0"/>',
        'box' => '<path d="M4 8.2 12 4l8 4.2v7.6L12 20l-8-4.2V8.2z"/><path d="M4 8.2 12 12.5l8-4.3M12 12.5V20"/>',
        'image' => '<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="m4 18 5-5 4 4 3-3 4 4"/>',
        'folder' => '<path d="M3.5 7.5a2 2 0 0 1 2-2h4l2 2.2h7a2 2 0 0 1 2 2v8.3a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2V7.5z"/>',
        'pen' => '<path d="M15.5 4.5l4 4L9 19H5v-4L15.5 4.5z"/><path d="M13.5 6.5l4 4"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 3.5v2.2M12 18.3v2.2M20.5 12h-2.2M5.7 12H3.5M18 6l-1.6 1.6M7.6 16.4 6 18M18 18l-1.6-1.6M7.6 7.6 6 6"/>',
        'globe' => '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.5 5.2 3.5 8.5s-1.1 6.1-3.5 8.5c-2.4-2.4-3.5-5.2-3.5-8.5S9.6 5.9 12 3.5z"/>',
        'logout' => '<path d="M14 4.5h3.5a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H14"/><path d="M10 16l-4-4 4-4M6 12h9"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
    ];
    return '<svg class="ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

function admin_sidebar(): void
{
    $GLOBALS['sk_admin_shell'] = true;
    $current = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $link = function (string $icon, string $href, string $label, array $match) use ($current): string {
        $on = in_array($current, $match, true);
        return '<a class="side-link" href="' . e($href) . '"' . ($on ? ' aria-current="page"' : '') . '>' . admin_icon($icon) . '<span>' . e($label) . '</span></a>';
    };
    ?>
  <div class="admin-bg" aria-hidden="true"></div>
  <header class="admin-topbar">
    <a class="side-brand" href="/espace/admin/"><img src="/assets/img/logo-icon.png" alt="" width="36" height="36"><span><span class="side-name">SK<b>BEAUTY</b></span></span></a>
    <button class="side-toggle" type="button" aria-controls="admin-side" aria-expanded="false" aria-label="Ouvrir le menu" data-side-toggle><?= admin_icon('menu') ?></button>
  </header>
  <aside class="admin-side" id="admin-side" aria-label="Menu de l'espace salon">
    <div class="side-head">
      <a class="side-brand" href="/espace/admin/"><img src="/assets/img/logo-icon.png" alt="" width="40" height="40"><span><span class="side-name">SK<b>BEAUTY</b></span><small>Espace salon</small></span></a>
      <button class="side-close" type="button" aria-label="Fermer le menu" data-side-toggle><?= admin_icon('close') ?></button>
    </div>
    <a class="btn btn-primary side-cta" href="/espace/admin/nouveau-rdv.php"><?= admin_icon('plus') ?>Nouveau rendez-vous</a>
    <nav class="side-nav" aria-label="Espace salon">
      <?php foreach (ADMIN_MENU as $group => $items): ?>
        <p class="side-group"><?= e($group) ?></p>
        <?php foreach ($items as [$icon, $href, $label, $match]) echo $link($icon, $href, $label, $match); ?>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <?= $link('gear', '/espace/admin/reglages.php', 'Réglages', ['reglages.php']) ?>
      <a class="side-link" href="/"><?= admin_icon('globe') ?><span>Voir le site</span></a>
      <form method="post" action="/espace/deconnexion.php"><?= csrf_field() ?>
        <button type="submit" class="side-link"><?= admin_icon('logout') ?><span>Se déconnecter</span></button></form>
    </div>
  </aside>
  <div class="side-scrim" data-side-toggle hidden></div>
  <main id="contenu" class="admin-main" tabindex="-1">
    <div class="admin-wrap">
      <?php foreach (take_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
<?php
}
