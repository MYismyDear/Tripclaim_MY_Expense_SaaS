<?php
/** @var \TripClaim\Core\View $view */
/** @var string $token */
/** @var string $tokenType */
?>
<section class="auth-card">
    <div class="auth-logo">Set New Password</div>
    <div class="auth-subtitle">Choose a strong password (10+ characters with uppercase, lowercase, and numbers)</div>

    <form id="reset-form" method="post" action="<?= $view->e($view->url('/api/auth/reset-password')) ?>">
        <?= $view->csrfField() ?>
        <input type="hidden" name="token" value="<?= $view->e($token ?? '') ?>">
        <input type="hidden" name="token_type" value="<?= $view->e($tokenType ?? 'password_reset') ?>">
        <div class="form-group">
            <label class="form-label" for="reset-pass">New Password</label>
            <input id="reset-pass" name="password" type="password" class="form-control" required minlength="10" maxlength="128">
        </div>
        <button type="submit" class="btn btn-primary">Update Password</button>
    </form>

    <p><a href="<?= $view->e($view->url('/login')) ?>">Back to Sign In</a></p>
</section>
