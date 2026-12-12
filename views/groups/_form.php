<?php
$fields = [
    'course_code' => ['Course code', 'text'],
    'title'       => ['Title', 'text'],
    'description' => ['Description', 'textarea'],
    'meets_at'    => ['Meets at', 'datetime-local'],
    'location'    => ['Location', 'text'],
    'capacity'    => ['Capacity (2 to 10)', 'text'],
];
?>
<form action="<?= e($action) ?>" method="post">
    <?= csrfField() ?>

    <?php foreach ($fields as $name => [$label, $type]): ?>
        <div class="form-group">
            <label for="<?= e($name) ?>"><?= e($label) ?></label>
            <?php if ($type === 'textarea'): ?>
                <textarea id="<?= e($name) ?>" name="<?= e($name) ?>" rows="4"><?= e($values[$name]) ?></textarea>
            <?php else: ?>
                <input type="<?= e($type) ?>" id="<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($values[$name]) ?>">
            <?php endif; ?>

            <?php if (isset($errors[$name])): ?>
                <span class="error"><?= e($errors[$name]) ?></span>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <button type="submit"><?= e($submitLabel) ?></button>
</form>

<p><a href="<?= e(url('/')) ?>">Back to all groups</a></p>