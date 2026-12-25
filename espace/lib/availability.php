<?php
/* SK Beauty — gestion fine des disponibilités : créneaux d'une journée, blocages, ouvertures exceptionnelles. */
declare(strict_types=1);

const DAYS_FR = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 0 => 'Dimanche'];

function admin_stylists(): array
{
    return q('SELECT * FROM stylists WHERE archived = 0 ORDER BY active DESC, sort, name')->fetchAll();
}

function dt(int $ts): string
{
    return date('Y-m-d H:i:s', $ts);
}

/** Regroupe des heures de début de créneau (timestamps) en plages continues [début, fin). */
function merge_slots(array $starts, int $step): array
{
    sort($starts);
    $ranges = [];
    foreach ($starts as $t) {
        $n = count($ranges);
        if ($n && $ranges[$n - 1][1] === $t) {
            $ranges[$n - 1][1] = $t + $step;
        } else {
            $ranges[] = [$t, $t + $step];
        }
    }
    return $ranges;
}

/** Bloque une plage (pour une coiffeuse, ou tout le salon si null). */
function block_range(?int $sid, int $s, int $e, string $reason = ''): void
{
    if ($e > $s) {
        q('INSERT INTO blocks (stylist_id, starts_at, ends_at, reason) VALUES (?,?,?,?)', [$sid, dt($s), dt($e), $reason]);
    }
}

/**
 * Libère une plage : retire [s, e) des blocages qui la couvrent, en gardant le reste.
 * $sid = null : pour tout le salon (tous les blocages). Sinon pour cette coiffeuse seulement :
 * un blocage « tout le salon » reste en place pour les autres coiffeuses.
 */
function unblock_range(?int $sid, int $s, int $e): int
{
    $rows = q('SELECT * FROM blocks WHERE starts_at < ? AND ends_at > ?' . ($sid ? ' AND (stylist_id = ? OR stylist_id IS NULL)' : ''),
        array_merge([dt($e), dt($s)], $sid ? [$sid] : []))->fetchAll();
    $others = $sid ? array_map('intval', array_column(q('SELECT id FROM stylists WHERE id <> ? AND archived = 0', [$sid])->fetchAll(), 'id')) : [];
    foreach ($rows as $b) {
        $bs = strtotime($b['starts_at']);
        $be = strtotime($b['ends_at']);
        $owner = $b['stylist_id'] === null ? null : (int) $b['stylist_id'];
        q('DELETE FROM blocks WHERE id = ?', [$b['id']]);
        // Morceaux hors de la plage libérée : inchangés
        block_range($owner, $bs, min($be, $s), $b['reason']);
        block_range($owner, max($bs, $e), $be, $b['reason']);
        // Blocage du salon libéré pour une seule coiffeuse : les autres restent bloquées sur ce morceau
        if ($owner === null && $sid) {
            foreach ($others as $o) {
                block_range($o, max($bs, $s), min($be, $e), $b['reason']);
            }
        }
    }
    return count($rows);
}

/**
 * Tous les créneaux d'une journée pour une coiffeuse, avec leur état :
 * free (libre), blocked (bloqué), booked (rendez-vous), past (passé).
 */
function day_slots(int $sid, string $date): array
{
    $step = max(5, setting_int('slot_step')) * 60;
    $dayStart = strtotime($date . ' 00:00:00');
    $dayEnd = $dayStart + 86400;
    $blocks = q('SELECT * FROM blocks WHERE (stylist_id = ? OR stylist_id IS NULL) AND starts_at < ? AND ends_at > ?', [$sid, dt($dayEnd), dt($dayStart)])->fetchAll();
    $appts = q("SELECT a.id, a.starts_at, a.ends_at, u.first_name, u.last_name, s.name AS service_name
                FROM appointments a JOIN users u ON u.id = a.user_id JOIN services s ON s.id = a.service_id
                WHERE a.stylist_id = ? AND a.starts_at < ? AND a.ends_at > ? AND " . busy_condition(), [$sid, dt($dayEnd), dt($dayStart)])->fetchAll();
    $slots = [];
    foreach (day_hours($sid, $date) as $h) {
        $open = strtotime($date . ' ' . $h['start_time']);
        $close = strtotime($date . ' ' . $h['end_time']);
        for ($t = $open; $t + $step <= $close; $t += $step) {
            $key = date('H:i', $t);
            if (isset($slots[$key])) {
                continue;
            }
            $state = $t < time() ? 'past' : 'free';
            $info = null;
            foreach ($appts as $a) {
                if ($t < strtotime($a['ends_at']) && $t + $step > strtotime($a['starts_at'])) {
                    $state = 'booked';
                    $info = $a;
                    break;
                }
            }
            if ($state !== 'booked') {
                foreach ($blocks as $b) {
                    if ($t < strtotime($b['ends_at']) && $t + $step > strtotime($b['starts_at'])) {
                        $state = $state === 'past' ? 'past' : 'blocked';
                        $info = $b;
                        break;
                    }
                }
            }
            $slots[$key] = ['ts' => $t, 'state' => $state, 'info' => $info];
        }
    }
    ksort($slots);
    return $slots;
}
