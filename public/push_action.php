<?php
/*
 * "Taken" or "Skip" pressed on a dose reminder (sent by the service worker, without a session):
 * the token says which person and dose, signed by this Pillbox (src/push_actions.php). Answers JSON.
 */
define('PILLBOX_NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
$answer = function (int $code, bool $ok, string $message, bool $open = false): never {
    http_response_code($code);
    echo json_encode(['ok' => $ok, 'message' => $message, 'open' => $open]);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $answer(405, false, 'Use POST.');
}
$action = post('action');
$token = push_action_check(post('token'));
if (!in_array($action, ['take', 'skip'], true) || $token === null) {
    $answer(403, false, 'That reminder has expired. Open Pillbox to log it.', true);
}
[$uid, $scheduleId, $slotUtc] = $token;
$user = q('SELECT * FROM users WHERE id = ? AND is_active = 1 AND pending_approval = 0', [$uid])->fetch();
if (!$user) {
    $answer(403, false, 'Open Pillbox to log it.', true);
}
set_current_user($user);
$schedule = q('SELECT s.*, m.id AS med_id, m.name, m.is_private, m.min_interval_minutes, m.as_needed FROM medication_schedules s JOIN medications m ON m.id = s.medication_id
               WHERE s.id = ? AND m.user_id = ? AND m.is_active = 1', [$scheduleId, $uid])->fetch();
if (!$schedule) {
    $answer(404, false, 'That medicine has changed. Open Pillbox to log it.', true);
}
$name = $schedule['is_private'] ? 'Dose' : $schedule['name'];
if (q('SELECT 1 FROM dose_logs WHERE schedule_id = ? AND scheduled_for = ?', [$scheduleId, $slotUtc])->fetch()) {
    $answer(200, true, "$name: already logged.");
}
$now = utc_now();
if ($action === 'take' && ($med = find_medication((int) $schedule['med_id'], $uid)) && ($soon = dose_too_soon($med, $now))) {
    $answer(409, false, too_soon_text($med, $soon), true); // the app explains it, with "log anyway"
}
record_dose($uid, $schedule, $slotUtc, $action === 'take' ? 'taken' : 'skipped', $now);
$answer(200, true, $name . ($action === 'take' ? ': taken.' : ': skipped.'));
