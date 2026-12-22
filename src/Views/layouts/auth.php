<?php
/** @var \TripClaim\Core\View $view */
/** @var string $pageTitle */
/** @var string $content */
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
    <main class="auth-page">
        <?= $content ?>
    </main>
    <script nonce="<?= $view->e($view->nonce()) ?>" src="<?= $view->e($view->url('/assets/js/app.js')) ?>" defer></script>
</body>
</html>
