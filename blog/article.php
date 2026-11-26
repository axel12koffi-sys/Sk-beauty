<?php
require dirname(__DIR__) . '/espace/lib/bootstrap.php';
require dirname(__DIR__) . '/espace/lib/layout.php';
require dirname(__DIR__) . '/espace/lib/markdown.php';

$slug = isset($_GET['a']) && is_string($_GET['a']) ? $_GET['a'] : '';
$u = current_user();
$preview = $u && $u['role'] === 'admin';
$p = q('SELECT * FROM posts WHERE slug = ?' . ($preview ? '' : " AND status = 'published' AND published_at <= NOW()"), [$slug])->fetch();
if (!$p) {
    http_response_code(404);
    page_header('Article introuvable', ['public' => true, 'narrow' => true]);
    echo '<div class="empty"><p><strong>Cet article n\'existe pas ou n\'est plus en ligne.</strong></p><a class="btn btn-dark" href="/blog/">Voir le blog</a></div>';
    page_footer();
    exit;
}
$others = q("SELECT slug, title, published_at FROM posts WHERE status = 'published' AND published_at <= NOW() AND id <> ? ORDER BY published_at DESC LIMIT 3", [$p['id']])->fetchAll();

page_header($p['title'], ['public' => true, 'canonical' => '/blog/article.php?a=' . $p['slug'], 'description' => $p['excerpt'] ?: $p['title'],
    'image' => $p['cover_url'] ?: null, 'og_type' => 'article', 'narrow' => false]);
?>
<article class="article">
  <?php if ($p['status'] !== 'published'): ?><div class="alert alert-warn">Aperçu : cet article n'est pas encore publié.</div><?php endif; ?>
  <p class="crumbs"><a href="/blog/">← Blog</a></p>
  <header class="article-head">
    <time class="eyebrow" datetime="<?= e(date('Y-m-d', strtotime($p['published_at'] ?: $p['created_at']))) ?>"><?= e(fr_date($p['published_at'] ?: $p['created_at'], false)) ?></time>
    <h1><?= e($p['title']) ?></h1>
    <?php if ($p['excerpt']): ?><p class="lead"><?= e($p['excerpt']) ?></p><?php endif; ?>
  </header>
  <?php if ($p['cover_url']): ?><img class="article-cover" src="<?= e($p['cover_url']) ?>" alt=""><?php endif; ?>
  <div class="prose"><?= render_markdown((string) $p['body']) ?></div>
  <div class="cta-band article-cta">
    <h2 class="h2">Envie d'une nouvelle coiffure ?</h2>
    <a class="btn btn-dark" href="/espace/reserver.php">Prendre rendez-vous</a>
  </div>
  <?php if ($others): ?>
    <aside class="article-more">
      <h2 class="block-title">À lire aussi</h2>
      <ul class="plain-list">
        <?php foreach ($others as $o): ?><li><a href="/blog/article.php?a=<?= e($o['slug']) ?>"><?= e($o['title']) ?></a></li><?php endforeach; ?>
      </ul>
    </aside>
  <?php endif; ?>
</article>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $p['title'], 'description' => $p['excerpt'],
    'datePublished' => $p['published_at'] ? date('c', strtotime($p['published_at'])) : null, 'dateModified' => date('c', strtotime($p['updated_at'])),
    'image' => $p['cover_url'] ? url($p['cover_url']) : null, 'author' => ['@type' => 'Organization', 'name' => 'SK Beauty'],
    'mainEntityOfPage' => url('/blog/article.php?a=' . $p['slug']),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php page_footer();
