<?php
/*
 * "Taken" and "Skip" on a dose reminder: the notification carries a token signed with the app key for
 * that one dose (person, schedule and time), good for a day. The service worker posts it to
 * push_action.php, which logs the dose without a session, so it works from the lock screen.
 */

const PUSH_ACTION_VALID_HOURS = 24;

function push_action_token(int $userId, int $scheduleId, string $slotUtc): string
{
    $payload = b64url_encode(json_encode([$userId, $scheduleId, $slotUtc, time() + PUSH_ACTION_VALID_HOURS * 3600]));
    return $payload . '.' . substr(hash_hmac('sha256', 'push-action|' . $payload, app_key()), 0, 32);
}

/** @return array{0: int, 1: int, 2: string}|null [user id, schedule id, slot (UTC)] */
function push_action_check(string $token): ?array
{
    [$payload, $sig] = array_pad(explode('.', $token, 2), 2, '');
    if ($payload === '' || !hash_equals(substr(hash_hmac('sha256', 'push-action|' . $payload, app_key()), 0, 32), $sig)) {
        return null;
    }
    $data = json_decode(b64url_decode($payload), true);
    if (!is_array($data) || count($data) !== 4 || !is_int($data[0]) || !is_int($data[1]) || !is_string($data[2]) || !is_int($data[3]) || $data[3] < time()) {
        return null;
    }
    return [$data[0], $data[1], $data[2]];
}

/** The buttons for a dose reminder, or none (injections need a site, so they open Pillbox instead). */
function push_dose_actions(array $user, array $schedule, string $slotUtc): array
{
    if (in_array($schedule['form'] ?? '', ['injection', 'pen'], true)) {
        return [];
    }
    return ['actions' => [['action' => 'take', 'title' => 'Taken'], ['action' => 'skip', 'title' => 'Skip']],
        'act' => push_action_token((int) $user['id'], (int) $schedule['id'], $slotUtc), 'act_url' => url('push_action.php')];
}
