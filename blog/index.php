<?php
require dirname(__DIR__) . '/espace/lib/bootstrap.php';
require dirname(__DIR__) . '/espace/lib/layout.php';

$page = max(1, get_int('page'));
$per = 9;
try {
    $total = (int) q("SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= NOW()")->fetchColumn();
    $posts = q("SELECT id, slug, title, excerpt, cover_url, published_at FROM posts WHERE status = 'published' AND published_at <= NOW()
                ORDER BY published_at DESC LIMIT $per OFFSET " . (($page - 1) * $per))->fetchAll();
} catch (Throwable $e) {
    $total = 0;
    $posts = [];
}
$pages = max(1, (int) ceil($total / $per));

page_header('Blog — conseils cheveux afro et naturels', ['public' => true, 'canonical' => '/blog/' . ($page > 1 ? '?page=' . $page : ''),
    'description' => 'Conseils d\'entretien des cheveux afro et naturels, tendances tresses et actualités du salon SK Beauty.']);
?>
<div class="page-head">
  <span class="eyebrow">Blog</span>
  <h1>Conseils &amp; actualités</h1>
  <p class="muted">Entretien des cheveux afro et naturels, tendances, nouveautés du salon.</p>
</div>
<?php if (!$posts): ?>
  <div class="empty"><p><strong>Les premiers articles arrivent bientôt.</strong></p><a class="btn btn-dark" href="/galerie.html">Voir nos réalisations</a></div>
<?php else: ?>
  <div class="post-grid">
    <?php foreach ($posts as $i => $p): ?>
      <article class="post-card<?= $i === 0 && $page === 1 ? ' post-card-lead' : '' ?>">
        <a class="post-img" href="/blog/article.php?a=<?= e($p['slug']) ?>" tabindex="-1" aria-hidden="true">
          <?php if ($p['cover_url']): ?><img src="<?= e($p['cover_url']) ?>" alt="" loading="lazy"><?php endif; ?>
        </a>
        <div class="post-info">
          <time class="muted small" datetime="<?= e(date('Y-m-d', strtotime($p['published_at']))) ?>"><?= e(fr_date($p['published_at'], false)) ?></time>
          <h2><a href="/blog/article.php?a=<?= e($p['slug']) ?>"><?= e($p['title']) ?></a></h2>
          <?php if ($p['excerpt']): ?><p class="muted"><?= e($p['excerpt']) ?></p><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if ($pages > 1): ?>
    <nav class="pager" aria-label="Pages du blog">
      <?php if ($page > 1): ?><a class="btn btn-outline btn-sm" href="/blog/?page=<?= $page - 1 ?>">← Plus récents</a><?php endif; ?>
      <span class="muted small">Page <?= $page ?> sur <?= $pages ?></span>
      <?php if ($page < $pages): ?><a class="btn btn-outline btn-sm" href="/blog/?page=<?= $page + 1 ?>">Plus anciens →</a><?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
<?php page_footer();
