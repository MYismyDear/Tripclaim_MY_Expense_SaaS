<?php
/** @var \TripClaim\Core\View $view */
/** @var \TripClaim\Security\TenantContext $ctx */
/** @var string $pageTitle */
/** @var string $content */
$role = $ctx->roleCode();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= $view->e($view->csrfToken()) ?>">
    <meta name="app-base" content="<?= $view->e($view->url('')) ?>">
    <title><?= $view->e($pageTitle ?? 'TripClaim MY') ?></title>
    <link rel="stylesheet" href="<?= $view->e($view->url('/assets/css/app.css')) ?>">
</head>
<body>
    <div id="toast-container" class="toast-container" aria-live="polite"></div>
    <div class="app-shell">
        <aside id="app-sidebar" class="sidebar" aria-label="Primary Navigation">
            <div class="sidebar-brand">
                <span class="brand-title">TripClaim MY</span>
                <span class="brand-tag"><?= $view->e(strtoupper(str_replace('_', ' ', $role))) ?></span>
            </div>
            <nav class="sidebar-nav">
                <div class="nav-section-label">Workspace</div>
                <button type="button" class="nav-item-btn active" data-tab="overview">Dashboard</button>
                <?php if ($role !== 'super_admin'): ?>
                    <button type="button" class="nav-item-btn" data-tab="trips">Business Trips</button>
                    <button type="button" class="nav-item-btn" data-tab="claims">Expense Claims</button>
                    <button type="button" class="nav-item-btn" data-tab="advances">Cash Advances</button>
                    <button type="button" class="nav-item-btn" data-tab="reimbursements">Reimbursements</button>
                    <?php if (in_array($role, ['manager', 'finance', 'company_admin'], true)): ?>
                        <button type="button" class="nav-item-btn" data-tab="budgets">Budgets &amp; Alerts</button>
                    <?php endif; ?>
                    <?php if ($role === 'company_admin'): ?>
                        <div class="nav-section-label">Administration</div>
                        <button type="button" class="nav-item-btn" data-tab="company">Company &amp; Policies</button>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="nav-section-label">SaaS Platform</div>
                    <button type="button" class="nav-item-btn" data-tab="platform">Companies &amp; Tenants</button>
                <?php endif; ?>
            </nav>
            <div class="sidebar-footer">
                <div><strong><?= $view->e($ctx->fullName()) ?></strong></div>
                <div><?= $view->e($ctx->email()) ?></div>
            </div>
        </aside>

        <div class="main-area">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" id="mobile-menu-toggle" class="mobile-menu-btn">Menu</button>
                    <strong><?= $view->e($pageTitle ?? 'Dashboard') ?></strong>
                </div>
                <div class="topbar-right">
                    <span class="badge badge-active"><?= $view->e(str_replace('_', ' ', $role)) ?></span>
                    <button type="button" id="logout-btn" class="btn btn-sm btn-secondary">Sign Out</button>
                </div>
            </header>

            <main class="page-content">
                <?= $content ?>
            </main>
        </div>

        <?php if ($role !== 'super_admin'): ?>
            <nav class="mobile-bottom-nav" aria-label="Mobile Quick Navigation">
                <button type="button" class="mobile-bottom-btn active" data-tab="overview">Home</button>
                <button type="button" class="mobile-bottom-btn" data-tab="trips">Trips</button>
                <button type="button" class="mobile-bottom-btn" data-tab="claims">Claims</button>
                <button type="button" class="mobile-bottom-btn" data-tab="advances">Advances</button>
                <button type="button" class="mobile-bottom-btn" data-tab="reimbursements">Payouts</button>
            </nav>
        <?php endif; ?>
    </div>

    <script nonce="<?= $view->e($view->nonce()) ?>" src="<?= $view->e($view->url('/assets/js/charts.js')) ?>" defer></script>
    <script nonce="<?= $view->e($view->nonce()) ?>" src="<?= $view->e($view->url('/assets/js/app.js')) ?>" defer></script>
</body>
</html>
