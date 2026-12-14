<?php

$members = [
    ['name' => 'Parsa Modheji',   'id' => '101561837', 'user' => 'f6561837', 'video' => 'https://drive.google.com/file/d/1qY4eZldrOJSpjWF5_y477me0BKRXdmHL/view'],
    ['name' => 'Phung Chau Tran', 'id' => '101566705', 'user' => 'f6566705', 'video' => 'https://www.youtube.com/watch?v=IvCUkV4nv18'],
    ['name' => 'Micheal Logan',   'id' => '101607619', 'user' => 'f6607619', 'video' => 'https://www.youtube.com/watch?v=T0nRFGY1Rik'],
];
$declarations = ['aud-phase1.pdf' => 'Phase 1', 'aud-phase2.pdf' => 'Phase 2',
                 'aud-phase3.pdf' => 'Phase 3', 'aud-video.pdf' => 'Video'];
?>
<h2>Our Team</h2>

<p>Team number: 06</p>
<p>Section (CRN): 15559</p>

<table border="1">
    <tr>
        <th>Member</th>
        <th>Student ID</th>
        <th>Copy</th>
        <th>AI declarations</th>
        <th>Video</th>
    </tr>

    <?php foreach ($members as $member): ?>
        <?php $copy = 'https://' . $member['user'] . '.gblearn.com/comp1230/assignments/project/'; ?>
        <tr>
            <td><?= e($member['name']) ?></td>
            <td><?= e($member['id']) ?></td>
            <td><a href="<?= e($copy) ?>" target="_blank"><?= e($copy) ?></a></td>
            <td>
                <?php foreach ($declarations as $file => $label): ?>
                    <a href="<?= e($copy . $file) ?>" target="_blank"><?= e($label) ?></a><br>
                <?php endforeach; ?>
            </td>
            <td>
                <?php if ($member['video'] !== ''): ?>
                    <a href="<?= e($member['video']) ?>" target="_blank">Watch video</a>
                <?php else: ?>
                    Coming soon
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
