<?php
/*
 * Undo a deletion (a diary entry, a dose record, a check): puts the rows back. See src/undo.php.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
require_post();
$label = undo_restore((int) $user['id'], (int) post('id'));
flash($label === null ? 'error' : 'success', $label === null ? 'That can no longer be undone.' : $label . ' put back.');
redirect(safe_return(post('return'), 'index.php'));
