<?php
/*
 * Handover notes ("today I..."): left on Today by the person or anyone they share their Pillbox with,
 * so whoever is caring next knows what has already been done. Anyone with access can add one; the
 * owner can delete any, others only their own. Shown on Today for 3 days, kept in the data download.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
require_post();
$uid = (int) $user['id'];
$me = real_user();
$back = safe_return(post('return'), 'index.php#handover');
switch (post('action')) {
    case 'add':
        if (!handover_enabled($user)) {
            flash('error', 'Handover notes are switched off (Account → Health profile).');
            redirect($back);
        }
        $body = trim(mb_substr(post('body'), 0, 1000));
        if ($body === '') {
            flash('error', 'Write the note first.');
            redirect($back);
        }
        q('INSERT INTO handover_notes (user_id, author_id, author_name, body, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())',
            [$uid, $me['id'], mb_substr((string) $me['display_name'], 0, 100), $body]);
        flash('success', 'Note added.');
        break;
    case 'delete':
        // The owner can tidy any note; someone it's shared with only their own.
        q('DELETE FROM handover_notes WHERE id = ? AND user_id = ?' . (isset($user['_acting']) ? ' AND author_id = ' . (int) $me['id'] : ''), [(int) post('id'), $uid]);
        break;
    default:
        not_found();
}
redirect($back);
