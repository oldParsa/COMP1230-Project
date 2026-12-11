<section class="page-header">
    <h1>Log in</h1>
    <p>Sign in to create and manage study groups.</p>
</section>
<section class="login">
    <div class="test-accounts">
        <h2>Test Accounts</h2>
        <p>You can use either of these accounts to test the website.</p>
        <table>
            <thead>
            <tr>
                <th>Username</th>
                <th>Password</th>
                <th>Display Name</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td>tester1</td>
                <td>Study-1230</td>
                <td>Tester One</td>
            </tr>
            <tr>
                <td>tester2</td>
                <td>Study-1230</td>
                <td>Tester Two</td>
            </tr>
            </tbody>
        </table>
    </div>
    <?php if ($error !== ''): ?>
        <div class="error" role="alert">
            <p><?= e($error) ?></p>
        </div>
    <?php endif; ?>
    <form action="<?= e(url('/login')) ?>" method="post">
        <?= csrfField() ?>
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" value="<?= e($username) ?>">
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password">
        </div>
        <button type="submit">Log in</button>
    </form>
    <p>Don't have an account? <a href="<?= e(url('/register')) ?>">Register</a></p>
</section>
