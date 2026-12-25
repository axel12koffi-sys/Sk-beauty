<?php
/* SK Beauty — Espace réservation : amorçage commun (config, base, session, sécurité, aide) */
declare(strict_types=1);

date_default_timezone_set('America/Toronto');
mb_internal_encoding('UTF-8');

/* ---------- Configuration ---------- */
function cfg(?string $key = null, $default = null)
{
    static $config = null;
    if ($config === null) {
        $candidates = [
            getenv('SK_ESPACE_CONFIG') ?: '',
            dirname(__DIR__, 3) . '/sk-espace-config.php', // /home/skbeauty/sk-espace-config.php
            dirname(__DIR__) . '/config.php',              // repli local (non versionné)
        ];
        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                $config = require $path;
                break;
            }
        }
        if (!is_array($config)) {
            http_response_code(500);
            exit('Configuration manquante : copiez config.sample.php vers /home/skbeauty/sk-espace-config.php');
        }
        $config += [
            'base_url' => '', 'stripe_api_base' => 'https://api.stripe.com',
            'mail_from' => 'noreply@skbeautysalon.com', 'mail_from_name' => 'SK Beauty',
            'salon_email' => '', 'salon_phone' => '', 'storage_dir' => dirname(__DIR__) . '/uploads',
            'cron_key' => '', 'mail_transport' => 'mail', 'mail_log' => '',
        ];
        $config['base_url'] = rtrim((string) $config['base_url'], '/');
    }
    return $key === null ? $config : ($config[$key] ?? $default);
}

/* ---------- Base de données ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', cfg('db_host'), cfg('db_name'));
        $pdo = new PDO($dsn, (string) cfg('db_user'), (string) cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ---------- Réglages modifiables par l'admin ---------- */
const SETTING_DEFAULTS = [
    'deposit_cents'        => '2000', // acompte en cents
    'slot_step'            => '30',   // pas des créneaux, minutes
    'min_notice_hours'     => '12',   // délai minimum avant un RDV
    'max_days_ahead'       => '60',   // réservation jusqu'à N jours
    'cancel_cutoff_hours'  => '48',   // report/annulation avec remboursement jusqu'à N h avant
    'refund_before_cutoff' => '1',    // rembourser l'acompte si annulation avant le délai
    'hold_minutes'         => '30',   // durée de réservation d'un créneau en attente de paiement
    'reminder_hours'       => '24',   // rappel N h avant
    'booking_open'         => '1',    // réservation en ligne ouverte
    'shop_open'            => '1',    // boutique en ligne ouverte
    'shipping_cents'       => '1500', // frais de port forfaitaires
    'free_shipping_cents'  => '0',    // livraison offerte dès N cents (0 = jamais)
    'tax_percent'          => '0',    // taxes sur les produits, en % (TPS + TVQ = 14.975 si inscrite)
    'allow_shipping'       => '1',
    'allow_pickup'         => '1',
    'allow_with_appt'      => '1',
];

function setting(string $key): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = SETTING_DEFAULTS;
        try {
            foreach (q('SELECT k, v FROM settings')->fetchAll() as $row) {
                $cache[$row['k']] = $row['v'];
            }
        } catch (Throwable $e) {
            // table absente avant l'installation
        }
    }
    return (string) ($cache[$key] ?? '');
}

function setting_int(string $key): int
{
    return (int) setting($key);
}

/* ---------- Session et sécurité ---------- */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
        return;
    }
    session_name('skespace');
    // Sessions rangées hors du dossier commun du serveur : le nettoyage automatique de l'hébergeur
    // (souvent après 24 min) ne les efface pas, et la durée de 8 h ci-dessous est réellement tenue.
    $dir = rtrim((string) cfg('storage_dir'), '/') . '/sessions';
    if ((is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir)) {
        session_save_path($dir);
    }
    ini_set('session.gc_maxlifetime', (string) (9 * 3600));
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '200');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    // Expiration après 8 h d'inactivité
    $now = time();
    if (isset($_SESSION['last_seen']) && $now - $_SESSION['last_seen'] > 8 * 3600) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = $now;
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // form-action doit autoriser la redirection vers la page de paiement Stripe après l'envoi du formulaire
    $checkout = trim('https://checkout.stripe.com ' . (string) cfg('csp_checkout_extra', ''));
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; form-action 'self' $checkout; frame-ancestors 'none'; base-uri 'self'");
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function require_post_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('Méthode non autorisée.');
    }
    $sent = (string) ($_POST['csrf'] ?? '');
    if ($sent !== '' && hash_equals(csrf_token(), $sent)) {
        return;
    }
    // Envoi trop lourd : PHP vide alors le formulaire (photos)
    $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if (!$_POST && $len > 0 && $len > ini_bytes((string) ini_get('post_max_size'))) {
        flash('error', 'L\'envoi est trop lourd pour le serveur. Envoyez moins de photos à la fois.');
        redirect(same_site_back());
    }
    // Déconnexion : on déconnecte quand même
    if (str_ends_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/deconnexion.php')) {
        return;
    }
    if (!current_user()) {
        flash('info', 'Votre session a expiré. Reconnectez-vous pour continuer.');
        redirect('/espace/connexion.php?retour=' . rawurlencode(safe_return(same_site_back())));
    }
    flash('error', 'La page était ouverte depuis longtemps : elle a été rechargée. Refaites votre action.');
    redirect(same_site_back());
}

/** Page d'où vient le formulaire (même site uniquement), sinon l'espace. */
function same_site_back(): string
{
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $p = parse_url($ref);
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($ref !== '' && isset($p['path']) && strtolower((string) ($p['host'] ?? '')) === $host) {
        return $p['path'] . (isset($p['query']) ? '?' . $p['query'] : '');
    }
    return (string) ($_SERVER['REQUEST_URI'] ?? '/espace/');
}

function ini_bytes(string $v): int
{
    $v = trim($v);
    $n = (int) $v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1024 ** 3,
        'm' => $n * 1024 ** 2,
        'k' => $n * 1024,
        default => $n,
    };
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

function url(string $path = ''): string
{
    return cfg('base_url') . '/' . ltrim($path, '/');
}

/** Ne garde que les chemins internes à /espace (évite les redirections ouvertes). */
function safe_return(?string $target, string $fallback = '/espace/tableau-de-bord.php'): string
{
    $target = (string) $target;
    $allowed = str_starts_with($target, '/espace/') || str_starts_with($target, '/boutique/') || str_starts_with($target, '/blog/');
    if ($target !== '' && $allowed && !str_contains($target, '//') && !preg_match('/[\r\n\\\\]/', $target)) {
        return $target;
    }
    return $fallback;
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '');
    return mb_substr($v, 0, $max);
}

function get_int(string $key): int
{
    return isset($_GET[$key]) && is_scalar($_GET[$key]) ? (int) $_GET[$key] : 0;
}

/* ---------- Utilisateurs ---------- */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = q('SELECT * FROM users WHERE id = ?', [(int) $_SESSION['uid']])->fetch() ?: null;
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('info', 'Connectez-vous pour continuer.');
        redirect('/espace/connexion.php?retour=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/espace/'));
    }
    return $u;
}

const SCHEMA_VERSION = 4;

/** Applique les nouvelles tables (boutique, blog…) sur une installation existante. */
function run_migrations(): void
{
    if ((int) setting('schema_version') >= SCHEMA_VERSION) {
        return;
    }
    $sql = (string) file_get_contents(dirname(__DIR__) . '/install.sql');
    foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $sql) ?? ''))) as $stmt) {
        db()->exec($stmt);
    }
    // Colonnes ajoutées après la première version
    ensure_column('stylists', 'archived', 'TINYINT(1) NOT NULL DEFAULT 0');
    ensure_column('services', 'archived', 'TINYINT(1) NOT NULL DEFAULT 0');
    require_once __DIR__ . '/seed.php';
    seed_products();
    require_once __DIR__ . '/media.php';
    seed_media();
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['schema_version', (string) SCHEMA_VERSION]);
}

function ensure_column(string $table, string $column, string $ddl): void
{
    $exists = (int) q('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column])->fetchColumn();
    if (!$exists) {
        db()->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $ddl);
    }
}

function require_admin(): array
{
    $u = current_user();
    if (!$u) {
        redirect('/espace/connexion.php?retour=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/espace/admin/'));
    }
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        exit('Accès réservé au salon.');
    }
    run_migrations();
    return $u;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function too_many_attempts(string $email): bool
{
    $ip = client_ip();
    $byIp = (int) q('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE', [$ip])->fetchColumn();
    $byEmail = (int) q('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE', [$email])->fetchColumn();
    return $byIp >= 20 || $byEmail >= 8;
}

function record_attempt(string $email): void
{
    q('INSERT INTO login_attempts (ip, email) VALUES (?, ?)', [client_ip(), $email]);
    q('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
}

function valid_phone(string $p): bool
{
    return strlen(preg_replace('/\D/', '', $p)) >= 10;
}

/* ---------- Mise en forme ---------- */
const CATEGORIES = ['femmes' => 'Femmes', 'enfants' => 'Enfants', 'hommes' => 'Hommes'];

const STATUS_LABELS = [
    'pending_payment' => 'En attente de paiement',
    'confirmed' => 'Confirmé',
    'completed' => 'Terminé',
    'cancelled' => 'Annulé',
    'no_show' => 'Absente',
];

/* ---------- Images publiques (produits, blog) ---------- */
function media_dir(): string
{
    return rtrim((string) (cfg('media_dir') ?: dirname(__DIR__, 2) . '/medias'), '/');
}

/** Enregistre une image envoyée dans /medias/<sous-dossier> et renvoie son URL publique. */
function store_public_image(array $file, string $sub): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('L\'image n\'a pas pu être envoyée.');
    }
    if ($file['size'] > 6 * 1024 * 1024) {
        throw new InvalidArgumentException('L\'image dépasse 6 Mo.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) {
        throw new InvalidArgumentException('L\'image doit être au format JPG, PNG ou WEBP.');
    }
    $root = media_dir();
    $dir = $root . '/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Dossier des images introuvable.');
    }
    if (!is_file($root . '/.htaccess')) {
        @file_put_contents($root . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Enregistrement de l\'image impossible.');
    }
    return '/medias/' . $sub . '/' . $name;
}

function slugify(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae']);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim(substr($s, 0, 80), '-') ?: 'element';
}

function money(int $cents): string
{
    return number_format($cents / 100, 2, ',', ' ') . ' $';
}

function fr_date(string $datetime, bool $withTime = true): string
{
    $ts = strtotime($datetime);
    $days = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $s = $days[(int) date('w', $ts)] . ' ' . (int) date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
    return $withTime ? $s . ' à ' . fr_time($datetime) : $s;
}

function fr_time(string $datetime): string
{
    $ts = strtotime($datetime);
    return date('G', $ts) . ' h ' . date('i', $ts);
}

function duration_label(int $min): string
{
    $h = intdiv($min, 60);
    $m = $min % 60;
    if ($h === 0) {
        return $m . ' min';
    }
    return $h . ' h' . ($m ? ' ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
}

/** Journal privé des erreurs (hors public_html) : /home/skbeauty/sk-espace-errors.log */
function log_error(string $context, Throwable $e): void
{
    $file = (string) (cfg('error_log_file') ?: dirname(rtrim((string) cfg('storage_dir'), '/')) . '/sk-espace-errors.log');
    $msg = $e->getMessage();
    // jamais de clé dans le journal
    $msg = preg_replace('/\b(sk|rk|pk)_(live|test)_[A-Za-z0-9]+/', '$1_$2_***', $msg) ?? $msg;
    @file_put_contents($file, date('Y-m-d H:i:s') . " [$context] " . get_class($e) . ': ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (PHP_SAPI !== 'cli' && !defined('SK_VITRINE')) {
    start_session();
    send_security_headers();
}
