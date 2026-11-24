<?php
// Shared navigation keeps labels, active states and mobile controls consistent.
function fittrackIcon(string $name): string {
    $paths = [
        'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'weight'=>'<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M8 8a6 6 0 0 1 8 0M12 11l2-4"/>',
        'training'=>'<path d="M6 8v8M3 10v4M18 8v8M21 10v4M6 12h12"/>',
        'nutrition'=>'<path d="M5 3v6a3 3 0 0 0 6 0V3M8 3v18M19 3v18M19 3c-4 2-4 9 0 9"/>',
        'group_analytics'=>'<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
        'profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close'=>'<path d="m6 6 12 12M18 6 6 18"/>',
    ];
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name] ?? $paths['dashboard']).'</svg>';
}
function renderFittrackNavigation(string $page, array $user): void {
    $active = in_array($page, ['add_nutrition', 'convenience_store'], true) ? 'nutrition' : $page;
    $labels = ['dashboard'=>'Dashboard','weight'=>'Weight','training'=>'Training','nutrition'=>'Nutrition','group_analytics'=>'Community','profile'=>'Profile'];
    $escape = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
    $name = $escape($user['name']);
    $initial = $escape(mb_strtoupper(mb_substr($user['name'], 0, 1)));
    ?>
    <a class="skip-link" href="#main-content">Skip to content</a>
    <header class="app-mobile-header">
        <button type="button" id="app-menu-toggle" aria-label="Open navigation" aria-controls="app-navigation" aria-expanded="false"><?= fittrackIcon('menu') ?></button>
        <a href="dashboard.php" class="app-brand"><span class="app-brand-mark" aria-hidden="true">F</span>FitTrack</a>
    </header>
    <aside class="app-sidebar" id="app-navigation" aria-label="App navigation">
        <div class="app-brand-row">
            <a href="dashboard.php" class="app-brand"><span class="app-brand-mark" aria-hidden="true">F</span>FitTrack</a>
            <button type="button" class="app-nav-close" aria-label="Close navigation"><?= fittrackIcon('close') ?></button>
        </div>
        <p class="app-nav-label">WORKSPACE</p>
        <nav>
            <?php foreach ($labels as $key=>$label): ?>
                <a href="<?= $key ?>.php" <?= $key === $active ? 'class="is-active" aria-current="page"' : '' ?>><?= fittrackIcon($key) ?><span><?= $label ?></span></a>
            <?php endforeach; ?>
        </nav>
        <a href="profile.php" class="app-account"><span class="app-avatar"><?= $initial ?></span><span><strong><?= $name ?></strong><small>Personal account</small></span></a>
    </aside>
    <div class="app-nav-overlay" id="app-nav-overlay" hidden></div>
    <?php
    $notice = $_SESSION['fittrack_success'] ?? null;
    unset($_SESSION['fittrack_success']);
    if (is_string($notice) && $notice !== ''):
    ?>
        <div class="app-success-notice" id="app-success-notice">
            <p role="status" aria-live="polite"><?= $escape($notice) ?></p>
            <button type="button" id="app-dismiss-notice" aria-label="Dismiss notification"><?= fittrackIcon('close') ?></button>
        </div>
    <?php endif; ?>
    <?php
}
