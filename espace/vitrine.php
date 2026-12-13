<?php
/* SK Beauty — sert l'accueil et la galerie avec les photos choisies dans l'espace salon.
   En cas de souci (base indisponible…), la page d'origine est servie telle quelle. */
define('SK_VITRINE', true);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/media.php';

$page = ($_GET['page'] ?? 'index') === 'galerie' ? 'galerie' : 'index';
$html = (string) file_get_contents(dirname(__DIR__) . '/' . $page . '.html');
try {
    $html = render_vitrine($page, $html);
} catch (Throwable $e) {
    log_error('vitrine/' . $page, $e);
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
echo $html;
