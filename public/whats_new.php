<?php
/*
 * The change log: what's new in each version (src/whats_new.php), linked from the popup shown once after an update.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$real = real_user();
if (is_post()) {
    require_post();
    whats_new_seen((int) $real['id']);
    redirect('index.php');
}
if (!isset($user['_acting'])) {
    whats_new_seen((int) $real['id']);
}
render_header('Change log');
?>
<div class="page-head">
    <h1>Change log</h1>
</div>
<p class="muted">What's new in each version of Pillbox, newest first.</p>
<?php foreach (WHATS_NEW as $version => $groups): ?>
<section class="card whats-new-version" id="v<?= h(str_replace('.', '-', $version)) ?>">
    <h2>Version <?= h($version) ?><?= $version === pillbox_version() ? ' <span class="muted small">(this version)</span>' : '' ?></h2>
    <?php foreach ($groups as $heading => $items): ?>
    <h3><?= h($heading) ?></h3>
    <ul><?php foreach ($items as [$title, $text, $link]): ?>
        <li><a href="<?= h(url($link)) ?>"><strong><?= h($title) ?></strong></a>: <?= h($text) ?></li>
    <?php endforeach; ?></ul>
    <?php endforeach; ?>
</section>
<?php endforeach; ?>
<p class="muted small">Every change is listed in the release notes on GitHub.</p>
<?php render_footer();
