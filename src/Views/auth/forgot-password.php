<?php
/** @var \TripClaim\Core\View $view */
?>
<section class="auth-card">
    <div class="auth-logo">Forgot Password</div>
    <div class="auth-subtitle">Enter your work email to receive a reset link</div>

    <form id="forgot-form" method="post" action="<?= $view->e($view->url('/api/auth/forgot-password')) ?>">
        <?= $view->csrfField() ?>
        <div class="form-group">
            <label class="form-label" for="forgot-email">Work Email</label>
            <input id="forgot-email" name="email" type="email" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary">Send Reset Link</button>
    </form>

    <p><a href="<?= $view->e($view->url('/login')) ?>">Back to Sign In</a></p>
</section>
