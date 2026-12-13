<?php
/* SK Beauty — médiathèque et photos des pages du site (accueil, galerie). */
declare(strict_types=1);

/** Emplacements photo des pages : clé => [section, libellé, image d'origine, texte alternatif d'origine, format conseillé] */
const SITE_SLOTS = [
    'hero-1'     => ['hero', 'Grande photo', '/assets/img/hero-1.jpg', 'Knotless braids réalisées au salon SK Beauty', 'verticale (portrait)'],
    'hero-2'     => ['hero', 'Petite photo 1', '/assets/img/hero-2.jpg', 'Twists sur cheveux naturels', 'carrée'],
    'hero-3'     => ['hero', 'Petite photo 2', '/assets/img/hero-3.jpg', 'Chignon avec frontal', 'carrée'],
    'cat-femmes' => ['coiffures', 'Carte « Femmes »', '/assets/img/femmes.jpg', 'Coiffure tressée pour femme', 'horizontale (paysage)'],
    'cat-enfants'=> ['coiffures', 'Carte « Enfants »', '/assets/img/enfants.jpg', 'Coiffure tressée pour enfant', 'horizontale (paysage)'],
    'cat-hommes' => ['coiffures', 'Carte « Hommes »', '/assets/img/hommes.jpg', 'Coiffure tressée pour homme', 'horizontale (paysage)'],
    'real-1'     => ['realisations', 'Photo 1', '/assets/img/realisation-1.jpg', 'Réalisation SK Beauty', 'verticale (portrait)'],
    'real-2'     => ['realisations', 'Photo 2', '/assets/img/realisation-2.jpg', 'Réalisation SK Beauty', 'verticale (portrait)'],
    'real-3'     => ['realisations', 'Photo 3', '/assets/img/realisation-3.jpg', 'Réalisation SK Beauty', 'verticale (portrait)'],
    'real-4'     => ['realisations', 'Photo 4', '/assets/img/realisation-4.jpg', 'Réalisation SK Beauty', 'verticale (portrait)'],
    'shop-1'     => ['boutique', 'Produit 1 (huile)', '/assets/img/huile.jpg', 'Huile pour cheveux SK Beauty', 'carrée'],
    'shop-2'     => ['boutique', 'Produit 2 (chantilly)', '/assets/img/chantilly.jpg', 'Chantilly de karité SK Beauty', 'carrée'],
];

const SLOT_SECTIONS = [
    'hero' => ['Accueil — Bandeau principal', 'Les 3 photos en haut de la page d\'accueil.'],
    'coiffures' => ['Accueil — Nos coiffures', 'Une photo par carte Femmes, Enfants, Hommes.'],
    'realisations' => ['Accueil — Réalisations', 'Les 4 photos « Fait au salon ».'],
    'boutique' => ['Accueil — Boutique', 'Les 2 produits mis en avant sur l\'accueil.'],
];

const GALLERY_CATS = ['tresses' => 'Tresses', 'boheme' => 'Bohème', 'locks' => 'Locks & twists'];

const MEDIA_SUBDIR = 'bibliotheque';
const MEDIA_MAX_SIDE = 2000;
const MEDIA_THUMB_SIDE = 800;

function media_find(int $id): ?array
{
    $m = q('SELECT * FROM media WHERE id = ?', [$id])->fetch();
    return $m ?: null;
}

function media_all(): array
{
    return q('SELECT * FROM media ORDER BY builtin, created_at DESC, id DESC')->fetchAll();
}

/** Où une photo est utilisée (libellés lisibles). */
function media_usage(array $m): array
{
    $uses = [];
    foreach (q('SELECT slot FROM site_images WHERE media_id = ?', [$m['id']])->fetchAll() as $r) {
        if (isset(SITE_SLOTS[$r['slot']])) {
            [$sec, $label] = SITE_SLOTS[$r['slot']];
            $uses[] = SLOT_SECTIONS[$sec][0] . ' · ' . $label;
        }
    }
    if ((int) q('SELECT COUNT(*) FROM gallery_items WHERE media_id = ?', [$m['id']])->fetchColumn()) {
        $uses[] = 'Page Galerie';
    }
    foreach (q('SELECT name FROM products WHERE image_url IN (?, ?)', [$m['url'], $m['thumb_url']])->fetchAll() as $r) {
        $uses[] = 'Produit « ' . $r['name'] . ' »';
    }
    foreach (q('SELECT title FROM posts WHERE cover_url IN (?, ?)', [$m['url'], $m['thumb_url']])->fetchAll() as $r) {
        $uses[] = 'Article « ' . $r['title'] . ' »';
    }
    // Photo d'origine encore affichée par défaut dans un emplacement non modifié
    $custom = array_column(q('SELECT slot FROM site_images')->fetchAll(), 'slot');
    foreach (SITE_SLOTS as $slot => [$sec, $label, $default]) {
        if ($default === $m['url'] && !in_array($slot, $custom, true)) {
            $uses[] = SLOT_SECTIONS[$sec][0] . ' · ' . $label;
        }
    }
    return array_values(array_unique($uses));
}

/** Normalise $_FILES['x'] (simple ou multiple) en liste de fichiers. */
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f) {
        return [];
    }
    if (!is_array($f['name'])) {
        return ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$f];
    }
    $out = [];
    foreach (array_keys($f['name']) as $i) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

/** Enregistre une photo envoyée dans la médiathèque (redimensionnée) et renvoie son id. */
function media_store_upload(array $file, string $alt = ''): int
{
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new InvalidArgumentException('« ' . $file['name'] . ' » est trop lourde pour le serveur.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('« ' . $file['name'] . ' » n\'a pas pu être envoyée.');
    }
    if ($file['size'] > 15 * 1024 * 1024) {
        throw new InvalidArgumentException('« ' . $file['name'] . ' » dépasse 15 Mo.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) {
        throw new InvalidArgumentException('« ' . $file['name'] . ' » doit être une photo JPG, PNG ou WEBP.');
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info) {
        throw new InvalidArgumentException('« ' . $file['name'] . ' » n\'est pas une image valide.');
    }
    $dir = media_dir() . '/' . MEDIA_SUBDIR;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Dossier des photos introuvable.');
    }
    if (!is_file(media_dir() . '/.htaccess')) {
        @file_put_contents(media_dir() . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    $base = bin2hex(random_bytes(10));
    $urlBase = '/medias/' . MEDIA_SUBDIR . '/' . $base;

    $img = media_gd_load($file['tmp_name'], $mime);
    if ($img) {
        [$w, $h] = media_gd_save($img, $dir . '/' . $base . '.jpg', MEDIA_MAX_SIDE);
        media_gd_save($img, $dir . '/' . $base . '-sm.jpg', MEDIA_THUMB_SIDE);
        imagedestroy($img);
        $url = $urlBase . '.jpg';
        $thumb = $urlBase . '-sm.jpg';
    } else {
        // Sans GD : on garde le fichier tel quel
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $base . '.' . $ext)) {
            throw new RuntimeException('Enregistrement de la photo impossible.');
        }
        $url = $thumb = $urlBase . '.' . $ext;
        [$w, $h] = [(int) $info[0], (int) $info[1]];
    }
    q('INSERT INTO media (url, thumb_url, width, height, alt) VALUES (?,?,?,?,?)', [$url, $thumb, min($w, 65535), min($h, 65535), mb_substr($alt, 0, 190)]);
    return (int) db()->lastInsertId();
}

/** Ouvre l'image avec GD et la remet à l'endroit (photos de téléphone). */
function media_gd_load(string $path, string $mime)
{
    if (!function_exists('imagecreatetruecolor')) {
        return null;
    }
    $img = match ($mime) {
        'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
        'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        default => false,
    };
    if (!$img) {
        return null;
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($path);
        $o = (int) ($exif['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) {
            $r = imagerotate($img, $rot, 0);
            if ($r) {
                imagedestroy($img);
                $img = $r;
            }
        }
    }
    return $img;
}

/** Enregistre en JPEG (fond blanc pour la transparence), côté le plus long limité à $max. */
function media_gd_save($img, string $dest, int $max): array
{
    $w = imagesx($img);
    $h = imagesy($img);
    $scale = min(1, $max / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imageinterlace($out, true);
    if (!imagejpeg($out, $dest, 84)) {
        throw new RuntimeException('Enregistrement de la photo impossible.');
    }
    imagedestroy($out);
    return [$nw, $nh];
}

/** Supprime une photo de la médiathèque (et ses fichiers si elle a été envoyée ici). */
function media_delete(array $m): void
{
    q('DELETE FROM media WHERE id = ?', [$m['id']]);
    if (!$m['builtin']) {
        foreach (array_unique([$m['url'], $m['thumb_url']]) as $u) {
            if (preg_match('#^/medias/' . MEDIA_SUBDIR . '/[a-f0-9]{20}(-sm)?\.(jpg|png|webp)$#', $u)) {
                @unlink(media_dir() . substr($u, strlen('/medias')));
            }
        }
    }
}

/** Photo affichée dans un emplacement : [url, alt, personnalisée ?, media_id] */
function slot_image(string $slot, ?array $customs = null): array
{
    [, , $default, $defaultAlt] = SITE_SLOTS[$slot];
    $row = $customs[$slot] ?? null;
    if ($customs === null) {
        $row = q('SELECT m.* FROM site_images s JOIN media m ON m.id = s.media_id WHERE s.slot = ?', [$slot])->fetch() ?: null;
    }
    if ($row) {
        return [$row['url'], $row['alt'] !== '' ? $row['alt'] : $defaultAlt, true, (int) $row['id'], $row['thumb_url']];
    }
    return [$default, $defaultAlt, false, 0, $default];
}

function slot_customs(): array
{
    $out = [];
    foreach (q('SELECT s.slot, m.* FROM site_images s JOIN media m ON m.id = s.media_id')->fetchAll() as $r) {
        $out[$r['slot']] = $r;
    }
    return $out;
}

function gallery_items(): array
{
    return q('SELECT g.*, m.url, m.thumb_url, m.width, m.height, m.alt FROM gallery_items g JOIN media m ON m.id = g.media_id ORDER BY g.sort, g.id')->fetchAll();
}

/** Première installation : les photos actuelles du site entrent dans la médiathèque et la galerie. */
function seed_media(): void
{
    if ((int) q('SELECT COUNT(*) FROM media')->fetchColumn() > 0) {
        return;
    }
    $root = dirname(__DIR__, 2);
    $add = function (string $url, string $thumb, string $alt) use ($root): int {
        $size = @getimagesize($root . $url) ?: [0, 0];
        q('INSERT IGNORE INTO media (url, thumb_url, width, height, alt, builtin) VALUES (?,?,?,?,?,1)', [$url, $thumb, (int) $size[0], (int) $size[1], $alt]);
        return (int) q('SELECT id FROM media WHERE url = ?', [$url])->fetchColumn();
    };
    $html = (string) @file_get_contents($root . '/galerie.html');
    preg_match_all('#<figure class="shot" data-cat="(\w+)"><a href="([^"]+)"><img src="([^"]+)" alt="([^"]*)"[^>]*></a><figcaption>(.*?)</figcaption></figure>#u', $html, $m, PREG_SET_ORDER);
    foreach ($m as $i => [, $cat, $big, $small, $alt, $cap]) {
        $id = $add('/' . ltrim($big, '/'), '/' . ltrim($small, '/'), html_entity_decode($alt, ENT_QUOTES, 'UTF-8'));
        if ($id) {
            q('INSERT INTO gallery_items (media_id, cat, caption, sort) VALUES (?,?,?,?)', [$id, $cat, html_entity_decode(strip_tags($cap), ENT_QUOTES, 'UTF-8'), $i + 1]);
        }
    }
    foreach (SITE_SLOTS as [, , $url, $alt]) {
        $add($url, $url, $alt);
    }
}

/* ---------- Rendu des pages publiques ---------- */

function render_vitrine(string $page, string $html): string
{
    if ((int) setting('schema_version') < 3) {
        return $html;
    }
    $customs = slot_customs();
    if ($customs) {
        $html = preg_replace_callback('#<img\b[^>]*\bdata-slot="([a-z0-9-]+)"[^>]*>#', function ($mm) use ($customs) {
            $slot = $mm[1];
            if (!isset(SITE_SLOTS[$slot], $customs[$slot])) {
                return $mm[0];
            }
            [$url, $alt] = slot_image($slot, $customs);
            $tag = preg_replace('#\ssrc="[^"]*"#', ' src="' . e($url) . '"', $mm[0]) ?? $mm[0];
            return preg_replace('#\salt="[^"]*"#', ' alt="' . e($alt) . '"', $tag) ?? $tag;
        }, $html) ?? $html;
    }
    if ($page === 'galerie') {
        $items = gallery_items();
        $out = '';
        foreach ($items as $g) {
            $w = (int) $g['width'] ?: 600;
            $h = (int) $g['height'] ?: 800;
            $tw = 600;
            $th = (int) round($h * $tw / $w);
            $alt = $g['alt'] !== '' ? $g['alt'] : ($g['caption'] ?: 'Réalisation SK Beauty');
            $out .= "\n          <figure class=\"shot\" data-cat=\"" . e($g['cat']) . '"><a href="' . e($g['url']) . '"><img src="' . e($g['thumb_url'])
                . '" alt="' . e($alt) . '" width="' . $tw . '" height="' . $th . '" loading="lazy"></a><figcaption>' . e($g['caption'] ?: $alt) . '</figcaption></figure>';
        }
        if (!$items) {
            $out = "\n          <p class=\"muted\">Les photos arrivent bientôt.</p>";
        }
        $html = preg_replace('#(<!-- galerie:debut -->).*?(<!-- galerie:fin -->)#s', '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $out) . "\n          $2", $html) ?? $html;
    }
    return $html;
}
