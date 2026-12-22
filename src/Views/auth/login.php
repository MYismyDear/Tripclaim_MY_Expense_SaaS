<?php
/** @var \TripClaim\Core\View $view */
/** @var string $flashMessage */
/** @var string $flashType */
?>
<section class="auth-card">
    <div class="auth-logo">TripClaim MY</div>
    <div class="auth-subtitle">Malaysian SME Business Travel &amp; Expense SaaS</div>

    <?php if (!empty($flashMessage)): ?>
        <div class="alert alert-<?= $view->e($flashType ?: 'info') ?>">
            <?= $view->e($flashMessage) ?>
        </div>
    <?php endif; ?>

    <form id="login-form" method="post" action="<?= $view->e($view->url('/api/auth/login')) ?>">
        <?= $view->csrfField() ?>
        <div class="form-group">
            <label class="form-label" for="login-email">Work Email</label>
            <input id="login-email" name="email" type="email" class="form-control" required autocomplete="email">
        </div>
        <div class="form-group">
            <label class="form-label" for="login-password">Password</label>
            <input id="login-password" name="password" type="password" class="form-control" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primary">Sign In</button>
    </form>

    <div class="form-group">
        <p>
            <a href="<?= $view->e($view->url('/forgot-password')) ?>">Forgot password?</a>
            &middot;
            <a href="<?= $view->e($view->url('/register')) ?>">Register Malaysian SME</a>
        </p>
    </div>
</section>
