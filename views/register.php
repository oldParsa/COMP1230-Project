<section class="page-header">
    <h1>Create an Account</h1>
    <p>Register to create and manage study groups.</p>
</section>
<section class="registration">
    <?php if ($errors !== []): ?>
        <div class="error" role="alert">
            <?php foreach ($errors as $message): ?>
                <p><?= e($message) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form action="<?= e(url('/register')) ?>" method="post">
        <?= csrfField() ?>
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" value="<?= e($username) ?>">
        </div>
        <div class="form-group">
            <label for="display_name">Display Name</label>
            <input type="text" id="display_name" name="display_name" value="<?= e($displayName) ?>">
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password">
        </div>
        <div class="form-group">
            <label for="password_confirm">Confirm Password</label>
            <input type="password" id="password_confirm" name="password_confirm">
        </div>
        <button type="submit">Register</button>
    </form>
    <p>Already have an account? <a href="<?= e(url('/login')) ?>">Log in</a></p>
</section>
