<h2>My groups</h2>

<?php
$lists = [
    ['Groups I own', $owned, 'You do not own any study groups yet.'],
    ['Groups I joined', $joined, 'You have not joined any study groups yet.'],
];
?>

<?php foreach ($lists as [$heading, $groups, $emptyText]): ?>
    <h3><?= e($heading) ?></h3>

    <?php if ($groups === []): ?>
        <p><?= e($emptyText) ?></p>
    <?php else: ?>
        <table border="1">
            <tr>
                <th>Course</th><th>Title</th><th>When</th><th>Where</th>
                <th>Capacity</th><th>Places left</th><th>Created by</th>
            </tr>
            <?php foreach ($groups as $group): ?>
                <tr>
                    <td><?= e($group['course_code']) ?></td>
                    <td><a href="<?= e(url('/groups/' . $group['id'])) ?>"><?= e($group['title']) ?></a></td>
                    <td><?= e($group['meets_at']) ?></td>
                    <td><?= e($group['location']) ?></td>
                    <td><?= e($group['capacity']) ?></td>
                    <td><?= e($group['places_left']) ?></td>
                    <td><?= e($group['owner']) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
<?php endforeach; ?>
