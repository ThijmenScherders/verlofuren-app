
<header class="topbar">
    <a class="brand" href="index.php">
        <span class="brand-mark small-mark">V</span>
        Verlofuren
    </a>

    <nav>
        <span class="user-greeting">
            <span class="user-name"><?= e($user['name']) ?></span>

            <span class="user-role">
                <?= $user['role'] === 'admin' ? 'Beheerder' : 'Medewerker' ?>
            </span>

            <?php if (!empty($user['work_number'])): ?>
                <span class="user-work-number">
                    Werknummer: <?= e($user['work_number']) ?>
                </span>
            <?php endif; ?>
        </span>

        <?php if ($user['role'] === 'admin'): ?>
            <a href="medewerkers.php">Medewerkers</a>
            <a href="afdelingen.php">Afdelingen</a>
            <a href="admin.php">Aanvragen</a>
        <?php endif; ?>

        <a href="export.php" class="button secondary">Export CSV</a>
        <a href="logout.php" class="button secondary">Uitloggen</a>
    </nav>
</header>
