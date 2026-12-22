<?php
/** @var \TripClaim\Core\View $view */
?>
<section class="auth-card">
    <div class="auth-logo">Register Company — TripClaim MY</div>
    <div class="auth-subtitle">Start your 14-day Business Plan trial (MYR)</div>

    <form id="register-form" method="post" action="<?= $view->e($view->url('/api/auth/register')) ?>">
        <?= $view->csrfField() ?>
        <div class="form-group">
            <label class="form-label" for="reg-company">Company Legal Name (Sdn Bhd / Enterprise)</label>
            <input id="reg-company" name="company_name" type="text" class="form-control" required minlength="2" maxlength="180">
        </div>
        <div class="form-group">
            <label class="form-label" for="reg-ssm">SSM / Business Registration No. (BRN)</label>
            <input id="reg-ssm" name="ssm_reg_no" type="text" class="form-control" required minlength="4" maxlength="50" placeholder="202001012345">
        </div>
        <div class="form-group">
            <label class="form-label" for="reg-tin">LHDN TIN (Optional)</label>
            <input id="reg-tin" name="tin_no" type="text" class="form-control" maxlength="50" placeholder="C12345678090">
        </div>
        <div class="form-group">
            <label class="form-label" for="reg-name">Admin Full Name</label>
            <input id="reg-name" name="full_name" type="text" class="form-control" required minlength="2" maxlength="150">
        </div>
        <div class="form-group">
            <label class="form-label" for="reg-email">Admin Work Email</label>
            <input id="reg-email" name="email" type="email" class="form-control" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="reg-phone">Phone (Optional)</label>
            <input id="reg-phone" name="phone" type="text" class="form-control" placeholder="+60123456789">
        </div>
        <div class="form-group">
            <label class="form-label" for="reg-password">Password (10+ chars, upper, lower, number)</label>
            <input id="reg-password" name="password" type="password" class="form-control" required minlength="10" maxlength="128">
        </div>
        <button type="submit" class="btn btn-primary">Create Company Account</button>
    </form>

    <p><a href="<?= $view->e($view->url('/login')) ?>">Already registered? Sign in</a></p>
</section>
