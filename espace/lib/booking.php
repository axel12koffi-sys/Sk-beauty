<?php
/* SK Beauty — disponibilités et cycle de vie des rendez-vous */
declare(strict_types=1);

require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/stripe.php';

const HAIR_LENGTHS = ['Courte', 'Épaules', 'Mi-dos', 'Taille', 'Longue (fesses)'];
const BRAID_SIZES = ['Petites', 'Moyennes', 'Grosses'];
const HAIR_SUPPLY = ['Fournies par le salon', "J'apporte mes mèches", 'Sans rajouts'];
const EXTRAS = ['Défaire mes tresses actuelles', 'Ajout de perles ou accessoires'];

function active_stylists(): array
{
    return q('SELECT * FROM stylists WHERE active = 1 ORDER BY sort, name')->fetchAll();
}

function active_services(): array
{
    return q("SELECT * FROM services WHERE active = 1 ORDER BY FIELD(category, 'femmes', 'enfants', 'hommes'), sort, name")->fetchAll();
}

function find_service(int $id, bool $activeOnly = true): ?array
{
    return q('SELECT * FROM services WHERE id = ?' . ($activeOnly ? ' AND active = 1' : ''), [$id])->fetch() ?: null;
}

/** Un rendez-vous occupe-t-il le créneau ? (confirmé, ou en attente de paiement encore valable) */
function busy_condition(): string
{
    return "(a.status IN ('confirmed','completed') OR (a.status = 'pending_payment' AND a.created_at > NOW() - INTERVAL " . max(5, setting_int('hold_minutes')) . " MINUTE))";
}

/**
 * Créneaux libres pour une prestation, une date (Y-m-d) et une coiffeuse (null = peu importe).
 * Renvoie [ 'HH:MM' => stylist_id, ... ] trié.
 */
function available_slots(int $durationMin, ?int $stylistId, string $date, int $ignoreAppointmentId = 0, bool $adminMode = false): array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return [];
    }
    $dayStart = strtotime($date . ' 00:00:00');
    if ($dayStart === false) {
        return [];
    }
    if (!$adminMode) {
        $maxDay = strtotime('today +' . setting_int('max_days_ahead') . ' days');
        if ($dayStart > $maxDay || $dayStart < strtotime('today')) {
            return [];
        }
    }
    $dayEnd = $dayStart + 86400;
    $earliest = $adminMode ? 0 : time() + setting_int('min_notice_hours') * 3600;
    $step = max(5, setting_int('slot_step')) * 60;
    $dur = max(5, $durationMin) * 60;
    $weekday = (int) date('w', $dayStart);

    $stylists = $stylistId ? q('SELECT * FROM stylists WHERE id = ? AND active = 1', [$stylistId])->fetchAll() : active_stylists();
    $result = [];
    foreach ($stylists as $s) {
        $sid = (int) $s['id'];
        $hours = day_hours($sid, $date, $weekday);
        if (!$hours) {
            continue;
        }
        $busy = [];
        $rows = q('SELECT a.starts_at, a.ends_at FROM appointments a WHERE a.stylist_id = ? AND a.id <> ? AND a.starts_at < ? AND a.ends_at > ? AND ' . busy_condition(),
            [$sid, $ignoreAppointmentId, date('Y-m-d H:i:s', $dayEnd), date('Y-m-d H:i:s', $dayStart)])->fetchAll();
        $rows = array_merge($rows, q('SELECT starts_at, ends_at FROM blocks WHERE (stylist_id = ? OR stylist_id IS NULL) AND starts_at < ? AND ends_at > ?',
            [$sid, date('Y-m-d H:i:s', $dayEnd), date('Y-m-d H:i:s', $dayStart)])->fetchAll());
        foreach ($rows as $r) {
            $busy[] = [strtotime($r['starts_at']), strtotime($r['ends_at'])];
        }
        foreach ($hours as $h) {
            $open = strtotime($date . ' ' . $h['start_time']);
            $close = strtotime($date . ' ' . $h['end_time']);
            for ($t = $open; $t + $dur <= $close; $t += $step) {
                if ($t < $earliest) {
                    continue;
                }
                $free = true;
                foreach ($busy as [$bs, $be]) {
                    if ($t < $be && $t + $dur > $bs) {
                        $free = false;
                        break;
                    }
                }
                $key = date('H:i', $t);
                if ($free && !isset($result[$key])) {
                    $result[$key] = $sid;
                }
            }
        }
    }
    ksort($result);
    return $result;
}

/** Plages d'ouverture d'une coiffeuse pour un jour : horaires de la semaine + ouvertures exceptionnelles. */
function day_hours(int $sid, string $date, ?int $weekday = null): array
{
    $weekday ??= (int) date('w', strtotime($date));
    $rows = q('SELECT start_time, end_time FROM stylist_hours WHERE stylist_id = ? AND weekday = ?', [$sid, $weekday])->fetchAll();
    try {
        $rows = array_merge($rows, q('SELECT start_time, end_time FROM date_hours WHERE stylist_id = ? AND day = ?', [$sid, $date])->fetchAll());
    } catch (PDOException $e) {
        // table pas encore créée (avant la mise à jour de la base)
    }
    usort($rows, fn($a, $b) => strcmp($a['start_time'], $b['start_time']));
    return $rows;
}

/** Jours ayant au moins un créneau libre, sur la période de réservation. */
function available_days(int $durationMin, ?int $stylistId, int $ignoreAppointmentId = 0): array
{
    $days = [];
    $n = setting_int('max_days_ahead');
    for ($i = 0; $i <= $n; $i++) {
        $d = date('Y-m-d', strtotime("today +$i days"));
        if (available_slots($durationMin, $stylistId, $d, $ignoreAppointmentId)) {
            $days[] = $d;
        }
    }
    return $days;
}

/** Charge un rendez-vous avec la cliente, la prestation et la coiffeuse. */
function load_appointment(int $id): ?array
{
    return q('SELECT a.*, u.first_name, u.last_name, u.email, u.phone, s.name AS service_name, s.category, s.price_label,
                     st.name AS stylist_name
              FROM appointments a
              JOIN users u ON u.id = a.user_id
              JOIN services s ON s.id = a.service_id
              JOIN stylists st ON st.id = a.stylist_id
              WHERE a.id = ?', [$id])->fetch() ?: null;
}

/**
 * Crée un rendez-vous si le créneau est toujours libre (verrou par coiffeuse pour éviter les doublons).
 * $data : user_id, service_id, stylist_id (0 = peu importe), date, time, + détails.
 * Renvoie l'id ou lance une exception avec un message lisible.
 */
function create_appointment(array $data, bool $adminMode = false): int
{
    $service = find_service((int) $data['service_id'], !$adminMode);
    if (!$service) {
        throw new InvalidArgumentException('Cette prestation n\'est plus disponible.');
    }
    $dur = (int) ($data['duration_min'] ?? 0) ?: (int) $service['duration_min'];
    $wanted = (int) ($data['stylist_id'] ?? 0) ?: null;
    $slots = available_slots($dur, $wanted, (string) $data['date'], 0, $adminMode);
    $time = (string) $data['time'];
    if (!isset($slots[$time])) {
        throw new RuntimeException('Ce créneau vient d\'être pris. Choisissez-en un autre.');
    }
    $stylistId = $wanted ?? $slots[$time];
    $start = $data['date'] . ' ' . $time . ':00';
    $end = date('Y-m-d H:i:s', strtotime($start) + $dur * 60);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('SELECT id FROM stylists WHERE id = ? FOR UPDATE', [$stylistId]);
        $clash = (int) q('SELECT COUNT(*) FROM appointments a WHERE a.stylist_id = ? AND a.starts_at < ? AND a.ends_at > ? AND ' . busy_condition(),
            [$stylistId, $end, $start])->fetchColumn();
        if ($clash > 0) {
            throw new RuntimeException('Ce créneau vient d\'être pris. Choisissez-en un autre.');
        }
        $deposit = array_key_exists('deposit_cents', $data) ? (int) $data['deposit_cents'] : setting_int('deposit_cents');
        $status = $data['status'] ?? ($deposit > 0 ? 'pending_payment' : 'confirmed');
        q('INSERT INTO appointments (user_id, service_id, stylist_id, starts_at, ends_at, status, hair_length, braid_size, hair_supply, extras, notes, photo_file, deposit_cents, payment_method, paid_at, created_by)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            (int) $data['user_id'], (int) $service['id'], $stylistId, $start, $end, $status,
            (string) ($data['hair_length'] ?? ''), (string) ($data['braid_size'] ?? ''), (string) ($data['hair_supply'] ?? ''),
            (string) ($data['extras'] ?? ''), ($data['notes'] ?? '') !== '' ? (string) $data['notes'] : null, $data['photo_file'] ?? null,
            $deposit, (string) ($data['payment_method'] ?? 'stripe'), $data['paid_at'] ?? null, $adminMode ? 'admin' : 'client',
        ]);
        $id = (int) $pdo->lastInsertId();
        q('UPDATE appointments SET ref = ? WHERE id = ?', [sprintf('SK-%s-%04d', date('ymd'), $id % 10000), $id]);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Passe un rendez-vous en « confirmé » après paiement (idempotent). */
function mark_paid_and_confirm(int $id, ?string $paymentIntent, ?string $sessionId = null): bool
{
    $a = load_appointment($id);
    if (!$a) {
        return false;
    }
    if ($a['paid_at'] && $a['status'] === 'confirmed') {
        return true; // déjà traité
    }
    if ($a['status'] === 'cancelled') {
        // Paiement reçu après expiration du créneau : on le reprend s'il est encore libre.
        $clash = (int) q('SELECT COUNT(*) FROM appointments a WHERE a.stylist_id = ? AND a.id <> ? AND a.starts_at < ? AND a.ends_at > ? AND ' . busy_condition(),
            [$a['stylist_id'], $id, $a['ends_at'], $a['starts_at']])->fetchColumn();
        if ($clash > 0 || strtotime($a['starts_at']) < time()) {
            q('UPDATE appointments SET paid_at = COALESCE(paid_at, NOW()), stripe_payment_intent = ? WHERE id = ?', [$paymentIntent, $id]);
            notify_salon_alert('À rembourser : paiement reçu pour un créneau expiré (' . $a['ref'] . ')',
                '<p>La cliente <strong>' . e($a['first_name'] . ' ' . $a['last_name']) . '</strong> (' . e($a['email']) . ', ' . e($a['phone']) . ') a payé l\'acompte après l\'expiration de son créneau, qui a été pris entre-temps.</p><p>Contactez-la pour un autre créneau ou remboursez l\'acompte depuis Stripe.</p>');
            return false;
        }
    }
    $st = q("UPDATE appointments SET status = 'confirmed', paid_at = COALESCE(paid_at, NOW()), payment_method = 'stripe',
                    stripe_payment_intent = COALESCE(?, stripe_payment_intent), stripe_session_id = COALESCE(?, stripe_session_id),
                    cancelled_at = NULL, cancel_reason = NULL
             WHERE id = ? AND status IN ('pending_payment','cancelled')", [$paymentIntent, $sessionId, $id]);
    if ($st->rowCount() > 0) {
        notify_confirmed(load_appointment($id));
    }
    return true;
}

/** Vérifie une session Checkout auprès de Stripe et confirme le rendez-vous si payé. */
function confirm_from_checkout_session(array $session): bool
{
    $id = (int) ($session['metadata']['appointment_id'] ?? $session['client_reference_id'] ?? 0);
    if (!$id || ($session['payment_status'] ?? '') !== 'paid') {
        return false;
    }
    $pi = is_array($session['payment_intent'] ?? null) ? $session['payment_intent']['id'] : ($session['payment_intent'] ?? null);
    return mark_paid_and_confirm($id, $pi ? (string) $pi : null, (string) ($session['id'] ?? ''));
}

function hours_until(array $a): float
{
    return (strtotime($a['starts_at']) - time()) / 3600;
}

function can_client_change(array $a): bool
{
    return in_array($a['status'], ['confirmed', 'pending_payment'], true) && hours_until($a) >= setting_int('cancel_cutoff_hours');
}

function can_client_cancel(array $a): bool
{
    return in_array($a['status'], ['confirmed', 'pending_payment'], true) && hours_until($a) > 0;
}

/** Annule un rendez-vous ; rembourse l'acompte si demandé et possible. Renvoie true si remboursé. */
function cancel_appointment(array $a, string $reason, bool $refund, bool $byClient): bool
{
    $refunded = false;
    if ($refund && $a['paid_at'] && !$a['refunded_at'] && $a['payment_method'] === 'stripe' && $a['stripe_payment_intent']) {
        try {
            stripe_refund((string) $a['stripe_payment_intent']);
            $refunded = true;
        } catch (Throwable $e) {
            notify_salon_alert('Remboursement à faire manuellement (' . $a['ref'] . ')',
                '<p>Le remboursement automatique de l\'acompte a échoué : ' . e($e->getMessage()) . '</p><p>Faites-le depuis le tableau de bord Stripe.</p>');
        }
    }
    q("UPDATE appointments SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ?, refunded_at = IF(?, NOW(), refunded_at) WHERE id = ?",
        [mb_substr($reason, 0, 190), $refunded ? 1 : 0, $a['id']]);
    if ($a['status'] !== 'pending_payment') {
        notify_cancelled(load_appointment((int) $a['id']), $byClient, $refunded);
    }
    return $refunded;
}

/** Déplace un rendez-vous vers un nouveau créneau (même coiffeuse sauf indication). */
function reschedule_appointment(array $a, string $date, string $time, ?int $newStylistId, bool $adminMode, bool $byClient): void
{
    $dur = (int) ((strtotime($a['ends_at']) - strtotime($a['starts_at'])) / 60);
    $stylistId = $newStylistId ?: (int) $a['stylist_id'];
    $slots = available_slots($dur, $stylistId, $date, (int) $a['id'], $adminMode);
    if (!isset($slots[$time])) {
        throw new RuntimeException('Ce créneau n\'est plus libre. Choisissez-en un autre.');
    }
    $start = $date . ' ' . $time . ':00';
    $end = date('Y-m-d H:i:s', strtotime($start) + $dur * 60);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('SELECT id FROM stylists WHERE id = ? FOR UPDATE', [$stylistId]);
        $clash = (int) q('SELECT COUNT(*) FROM appointments a WHERE a.stylist_id = ? AND a.id <> ? AND a.starts_at < ? AND a.ends_at > ? AND ' . busy_condition(),
            [$stylistId, $a['id'], $end, $start])->fetchColumn();
        if ($clash > 0) {
            throw new RuntimeException('Ce créneau n\'est plus libre. Choisissez-en un autre.');
        }
        q('UPDATE appointments SET starts_at = ?, ends_at = ?, stylist_id = ?, reminder_sent_at = NULL WHERE id = ?', [$start, $end, $stylistId, $a['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    if ($a['status'] === 'confirmed') {
        notify_rescheduled(load_appointment((int) $a['id']), (string) $a['starts_at'], $byClient);
    }
}

/* ---------- Photo d'inspiration ---------- */
function store_upload(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('La photo n\'a pas pu être envoyée.');
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('La photo dépasse 5 Mo.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heic'][$mime] ?? null;
    if (!$ext) {
        throw new InvalidArgumentException('La photo doit être au format JPG, PNG ou WEBP.');
    }
    $dir = rtrim((string) cfg('storage_dir'), '/');
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
        throw new RuntimeException('Dossier des photos introuvable.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Enregistrement de la photo impossible.');
    }
    return $name;
}

function status_badge(string $status, ?string $paidAt = null): string
{
    $cls = ['pending_payment' => 'warn', 'confirmed' => 'ok', 'completed' => 'muted', 'cancelled' => 'muted', 'no_show' => 'bad'][$status] ?? 'muted';
    return '<span class="badge badge-' . $cls . '">' . e(STATUS_LABELS[$status] ?? $status) . '</span>';
}
