<?php if ($error !== ''): ?>
    <p class="error"><?= e($error) ?></p>
<?php endif; ?>

<p><a href="<?= e(url('/')) ?>">Back to study groups</a></p>

<h2><?= e($group['title']) ?></h2>
<p><strong><?= e($group['course_code']) ?></strong></p>
<p><?= e($group['description']) ?></p>

<table border="1" cellpadding="6">
    <tr><th align="left">When</th><td><?= e($group['meets_at']) ?></td></tr>
    <tr><th align="left">Where</th><td><?= e($group['location']) ?></td></tr>
    <tr><th align="left">Created by</th><td><?= e($group['owner']) ?></td></tr>
    <tr><th align="left">Capacity</th><td><?= e($group['capacity']) ?></td></tr>
    <tr><th align="left">Places left</th><td><?= e($group['places_left']) ?></td></tr>
</table>

<?php if ($me === null): ?>
    <p><a href="<?= e(url('/login')) ?>">Log in</a> to join this group.</p>

<?php elseif ($isOwner): ?>
    <p>
        You own this group.
        <a href="<?= e(url('/groups/' . $group['id'] . '/edit')) ?>">Edit group</a> ·
        <a href="<?= e(url('/groups/' . $group['id'] . '/members.csv')) ?>">Download members (CSV)</a>
    </p>

<?php elseif ($isMember): ?>
    <form method="post" action="<?= e(url('/groups/' . $group['id'] . '/leave')) ?>">
        <?= csrfField() ?>
        <button type="submit">Leave</button>
    </form>

<?php else: ?>
    <form method="post" action="<?= e(url('/groups/' . $group['id'] . '/join')) ?>">
        <?= csrfField() ?>
        <button type="submit">Join</button>
    </form>
<?php endif; ?>

<h3>Members (<?= e(count($members)) ?>)</h3>
<ul>
    <?php foreach ($members as $member): ?>
        <li>
            <?= e($member['display_name']) ?>
            <?php if ($member['user_id'] === $group['owner_id']): ?>(owner)<?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
