<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'Study Group Finder') ?> — Study Group Finder</title>
</head>

<body>

<header>

    <h1>Study Group Finder</h1>

    <nav>
        <a href="<?= e(url('/')) ?>">Home</a>

        <a href="<?= e(url('/team')) ?>">Team</a>

        <?php if (isset($_SESSION['user_id'])): ?>

            <span>
                Logged in as
                <?= e($_SESSION['display_name']) ?>
            </span>

            <span>
                <a href="<?= e(url('/my-groups')) ?>">My groups</a>
            </span>

            <form method="post" action="<?= e(url('/logout')) ?>">
                <?= csrfField() ?>
                <button type="submit">Log out</button>
            </form>

        <?php else: ?>

            <a href="<?= e(url('/login')) ?>">Log in</a>

            <a href="<?= e(url('/register')) ?>">Register</a>

        <?php endif; ?>

    </nav>

</header>

<main class="container">

<?= $content ?>

</main>

<footer>

    <p>COMP1230 - Study Group Finder</p>

    <p>&copy; 2026 Study Group Finder</p>

</footer>

</body>
</html>
