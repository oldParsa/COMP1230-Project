<h2>Study Groups</h2>

<?php if ($me !== null): ?>
    <p><a href="<?= e(url('/groups/add')) ?>">Add a study group</a></p>
<?php else: ?>
    <p><a href="<?= e(url('/login')) ?>">Log in</a> to add a study group.</p>
<?php endif; ?>

<?php if ($groups === []): ?>
    <p>There are no study groups yet.</p>
<?php else: ?>
    <table border="1">
        <tr>
            <th>Course</th>
            <th>Title</th>
            <th>When</th>
            <th>Where</th>
            <th>Capacity</th>
            <th>Places left</th>
            <th>Created by</th>
            <?php if ($me !== null): ?>
                <th>Actions</th>
            <?php endif; ?>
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

                <?php if ($me !== null): ?>
                    <td>
                        <?php if ($group['owner_id'] === $me): ?>
                            <a href="<?= e(url('/groups/' . $group['id'] . '/edit')) ?>">Edit</a>

                            <form method="post" action="<?= e(url('/groups/' . $group['id'] . '/delete')) ?>">
                                <?= csrfField() ?>
                                <button type="submit">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>