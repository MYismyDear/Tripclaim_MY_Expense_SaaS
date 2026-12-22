<?php
/** @var \TripClaim\Core\View $view */
/** @var \TripClaim\Security\TenantContext $ctx */
?>
<section id="tab-overview" class="tab-panel active">
    <div class="alert alert-info">
        <strong>TripClaim MY Platform Super Admin</strong> — Monitor SaaS tenant health, subscription plans, and platform-wide audit events.
    </div>

    <div id="kpi-grid" class="kpi-grid"></div>
</section>

<?= $view->renderPartial('partials/workspace_panels', ['ctx' => $ctx]) ?>
