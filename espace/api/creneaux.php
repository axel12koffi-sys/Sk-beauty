<?php
/* Créneaux disponibles (JSON).
 *  ?service=ID&stylist=ID|0            -> { days: [...] }
 *  ?service=ID&stylist=ID|0&date=Y-m-d -> { slots: [ {time, stylist_id} ] }
 *  ?appt=ID[&date=...]                 -> idem pour reporter un rendez-vous existant
 *  &admin=1 (salon uniquement)         -> sans délai minimum
 */
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/booking.php';

$user = current_user();
if (!$user) {
    json_out(['error' => 'Session expirée. Reconnectez-vous.'], 401);
}
$isAdmin = $user['role'] === 'admin';
$adminMode = $isAdmin && !empty($_GET['admin']);
$date = isset($_GET['date']) && is_string($_GET['date']) ? $_GET['date'] : '';
$ignore = 0;

if ($apptId = get_int('appt')) {
    $a = load_appointment($apptId);
    if (!$a || (!$isAdmin && (int) $a['user_id'] !== (int) $user['id'])) {
        json_out(['error' => 'Rendez-vous introuvable.'], 404);
    }
    $duration = (int) ((strtotime($a['ends_at']) - strtotime($a['starts_at'])) / 60);
    $stylist = $isAdmin && get_int('stylist') ? get_int('stylist') : (int) $a['stylist_id'];
    $ignore = (int) $a['id'];
} else {
    $service = find_service(get_int('service'), !$adminMode);
    if (!$service) {
        json_out(['error' => 'Prestation inconnue.'], 404);
    }
    $duration = $adminMode && get_int('duration') ? get_int('duration') : (int) $service['duration_min'];
    $stylist = get_int('stylist');
}
$stylist = $stylist ?: null;

if ($date === '') {
    if ($adminMode) {
        $days = [];
        for ($i = 0; $i <= 90; $i++) {
            $days[] = date('Y-m-d', strtotime("today +$i days"));
        }
        json_out(['days' => $days]);
    }
    json_out(['days' => available_days($duration, $stylist, $ignore)]);
}

$slots = [];
foreach (available_slots($duration, $stylist, $date, $ignore, $adminMode) as $time => $sid) {
    $slots[] = ['time' => $time, 'stylist_id' => $sid];
}
json_out(['slots' => $slots, 'duration' => $duration]);
