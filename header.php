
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

            <details class="nav-dropdown">
                <summary>Medewerkers</summary>

                <div class="nav-dropdown-menu">
                    <a href="medewerkers.php">Nieuw medewerker</a>
                    <a href="medewerkers-bewerken.php">Medewerker aanpassen</a>
                </div>
            </details>

            <a href="afdelingen.php">Afdelingen</a>
            <a href="admin.php">Aanvragen</a>

        <?php endif; ?>

        <button
            type="button"
            id="theme-toggle"
            class="button secondary"
            aria-label="Wissel tussen light en dark mode"
        >
            <span id="theme-toggle-icon">🌙</span>
            <span id="theme-toggle-text">Dark mode</span>
        </button>

        <a href="export.php" class="button secondary">Export CSV</a>
        <a href="logout.php" class="button secondary">Uitloggen</a>
    </nav>
</header>
