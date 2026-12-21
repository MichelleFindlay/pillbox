<?php
/*
 * Emergency contacts: named once, used on the seizure, steroid and allergy cards and in Later life
 * (attorneys). Each can be a contact in an emergency, an attorney, a carer, or any mix.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$canEdit = share_can('care', 'edit');

if (is_post()) {
    require_post();
    $id = (int) post('id');
    $existing = $id ? q('SELECT * FROM emergency_contacts WHERE id = ? AND user_id = ?', [$id, $uid])->fetch() : null;
    switch (post('action')) {
        case 'save':
            $name = trim(mb_substr(post('name'), 0, 100));
            if ($name === '') {
                flash('error', 'Enter their name.');
                redirect('contacts.php');
            }
            $roles = implode(',', array_intersect(array_keys(CONTACT_ROLES), (array) ($_POST['roles'] ?? []))) ?: null;
            $values = [$name, trim(mb_substr(post('relationship'), 0, 60)) ?: null, trim(mb_substr(post('phone'), 0, 40)) ?: null,
                trim(mb_substr(post('phone2'), 0, 40)) ?: null, $roles, trim(mb_substr(post('notes'), 0, 255)) ?: null];
            if ($existing) {
                q('UPDATE emergency_contacts SET name = ?, relationship = ?, phone = ?, phone2 = ?, roles = ?, notes = ? WHERE id = ?', [...$values, $existing['id']]);
            } else {
                $sort = (int) q('SELECT COALESCE(MAX(sort), 0) + 1 FROM emergency_contacts WHERE user_id = ?', [$uid])->fetchColumn();
                q('INSERT INTO emergency_contacts (name, relationship, phone, phone2, roles, notes, user_id, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $uid, $sort]);
            }
            flash('success', $name . ($existing ? ' updated.' : ' added.'));
            break;
        case 'up': // first in the list is first on the cards
            if ($existing) {
                $above = q('SELECT * FROM emergency_contacts WHERE user_id = ? AND (sort < ? OR (sort = ? AND id < ?)) ORDER BY sort DESC, id DESC LIMIT 1',
                    [$uid, $existing['sort'], $existing['sort'], $existing['id']])->fetch();
                if ($above) {
                    q('UPDATE emergency_contacts SET sort = ? WHERE id = ?', [$above['sort'], $existing['id']]);
                    q('UPDATE emergency_contacts SET sort = ? WHERE id = ?', [$existing['sort'] === $above['sort'] ? $above['sort'] + 1 : $existing['sort'], $above['id']]);
                }
            }
            break;
        case 'delete':
            if ($existing) {
                q('DELETE FROM emergency_contacts WHERE id = ?', [$existing['id']]);
                flash('success', $existing['name'] . ' removed.');
            }
            break;
        default:
            not_found();
    }
    redirect('contacts.php');
}

$contacts = emergency_contacts($uid);

/** The add / change form. */
function contact_form(?array $c): void
{
    $roles = explode(',', (string) ($c['roles'] ?? 'ice'));
    ?>
    <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="save"><?php if ($c): ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><?php endif; ?>
        <div class="grid-2">
            <label>Name <input name="name" maxlength="100" required value="<?= h($c['name'] ?? '') ?>"></label>
            <label>Who they are <input name="relationship" maxlength="60" value="<?= h($c['relationship'] ?? '') ?>" placeholder="e.g. daughter, neighbour, carer"></label>
            <label>Phone <input type="tel" name="phone" maxlength="40" value="<?= h($c['phone'] ?? '') ?>"></label>
            <label>Other phone <input type="tel" name="phone2" maxlength="40" value="<?= h($c['phone2'] ?? '') ?>"></label>
        </div>
        <div class="checks"><?php foreach (CONTACT_ROLES as $k => $label): ?><label class="check"><input type="checkbox" name="roles[]" value="<?= h($k) ?>"<?= checked(in_array($k, $roles, true)) ?>> <?= h($label) ?></label><?php endforeach; ?></div>
        <label>Notes <input name="notes" maxlength="255" value="<?= h($c['notes'] ?? '') ?>" placeholder="e.g. has a key, works nights"></label>
        <span class="inline-actions"><button class="btn btn-primary" type="submit"><?= $c ? 'Save' : 'Add' ?></button></span>
    </form>
    <?php
}

render_header('Emergency contacts', 'care');
?>
<div class="page-head">
    <div>
        <h1>Emergency contacts</h1>
        <p class="muted">Add them once: they go on your seizure, steroid and allergy cards, and your attorneys are shown in Later life.</p>
    </div>
    <span class="inline-actions"><a class="btn btn-small" href="<?= h(url('care.php')) ?>">&larr; Care</a></span>
</div>
<section class="card">
    <?php if (!$contacts): ?><p class="muted">No one yet.</p><?php endif; ?>
    <ul class="plain">
    <?php foreach ($contacts as $i => $c): ?>
        <li class="care-task" id="contact-<?= (int) $c['id'] ?>">
            <div class="logline"><span><strong><?= h($c['name']) ?></strong><?= $c['relationship'] ? ' <span class="muted small">(' . h($c['relationship']) . ')</span>' : '' ?>
                <br><span class="small"><?= h(implode(' · ', array_filter([$c['phone'], $c['phone2']]))) ?></span>
                <?php if ($c['roles']): ?><br><span class="muted small"><?= h(implode(', ', array_map(fn ($r) => CONTACT_ROLES[$r] ?? $r, explode(',', $c['roles'])))) ?></span><?php endif; ?>
                <?php if ($c['notes']): ?><br><span class="muted small"><?= h($c['notes']) ?></span><?php endif; ?></span>
                <?php if ($canEdit): ?><span class="inline-actions">
                    <?php if ($i > 0): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="up"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-small" type="submit" aria-label="Move <?= h($c['name']) ?> up">&uarr;</button></form><?php endif; ?>
                    <form method="post" data-confirm="Remove <?= h($c['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn-link danger small" type="submit">Remove</button></form>
                </span><?php endif; ?></div>
            <?php if ($canEdit): ?><details class="q-edit"><summary>Change</summary><?php contact_form($c); ?></details><?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ul>
    <?php if ($canEdit): ?>
    <details class="q-edit"<?= $contacts ? '' : ' open' ?>><summary>Add someone</summary><?php contact_form(null); ?></details>
    <?php endif; ?>
    <p class="muted small">The first contact in an emergency is the one shown first. Anyone you share Care with can see these.</p>
</section>
<?php render_footer();
