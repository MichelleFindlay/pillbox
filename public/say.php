<?php
/*
 * "Say it": type or dictate a short phrase ("seizure 2 minutes asleep", "weight 84.2", "took lamotrigine"),
 * see what Pillbox worked out, then save it through the usual form (src/say.php).
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$text = mb_substr(get('q'), 0, 200);
$now = new DateTimeImmutable('now', user_tz());
$result = $text !== '' ? say_interpret($user, $text, $now) : null;
render_header('Say it', 'today');
?>
<div class="page-head">
    <h1>Say it <?= help_link('today', 'say-it', 'Say it') ?></h1>
    <a class="btn" href="<?= h(url('index.php')) ?>">&larr; Today</a>
</div>

<section class="card">
    <?php say_box($text); ?>
    <p class="muted small">Type it, or press the microphone on your phone's keyboard and say it. For example: "weight 84.2", "bp 132 over 84 pulse 70", "glucose 6.4 before meal",
        "seizure 2 minutes asleep", "drink 3 units", "took lamotrigine", "paracetamol 2 at 9", "skip metformin".</p>
</section>

<?php if ($text !== '' && $result === null): ?>
<section class="card">
    <p>Pillbox couldn't work out "<?= h($text) ?>". Start with what it is (a reading, a diary entry or a medicine), then the details, like the examples above.</p>
</section>
<?php elseif ($result !== null): ?>
<section class="card say-result" id="result">
    <h2><?= h($result['title']) ?></h2>
    <ul class="plain"><?php foreach ($result['lines'] as $line): ?><li><?= h($line) ?></li><?php endforeach; ?></ul>
    <?php if ($result['url'] !== ''): ?>
    <p class="small">Is that right?</p>
    <form method="post" action="<?= h(url($result['url'])) ?>" class="inline-actions">
        <?= csrf_field() ?>
        <?php foreach ($result['fields'] as $name => $value): foreach ((array) $value as $v): ?>
        <input type="hidden" name="<?= h($name) ?><?= is_array($value) ? '[]' : '' ?>" value="<?= h((string) $v) ?>">
        <?php endforeach; endforeach; ?>
        <button class="btn btn-primary" type="submit">Save</button>
        <a class="btn" href="<?= h(url($result['edit'])) ?>">Fill it in myself</a>
    </form>
    <?php else: ?>
    <p><a class="btn" href="<?= h(url($result['edit'])) ?>">Open it</a></p>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php render_footer();
