<?php
/* Affiche la photo d'inspiration d'un rendez-vous (cliente concernée ou salon uniquement). */
require __DIR__ . '/lib/bootstrap.php';

$user = require_login();
$a = q('SELECT user_id, photo_file FROM appointments WHERE id = ?', [get_int('id')])->fetch();
if (!$a || !$a['photo_file'] || ($user['role'] !== 'admin' && (int) $a['user_id'] !== (int) $user['id'])) {
    http_response_code(404);
    exit('Photo introuvable.');
}
$name = basename((string) $a['photo_file']);
$path = rtrim((string) cfg('storage_dir'), '/') . '/' . $name;
if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|heic)$/', $name) || !is_file($path)) {
    http_response_code(404);
    exit('Photo introuvable.');
}
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic'];
header('Content-Type: ' . $types[pathinfo($name, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=3600');
readfile($path);
