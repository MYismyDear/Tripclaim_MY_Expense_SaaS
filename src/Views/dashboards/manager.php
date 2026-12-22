<?php
/** @var \TripClaim\Core\View $view */
/** @var \TripClaim\Security\TenantContext $ctx */
?>
<section id="tab-overview" class="tab-panel active">
    <div class="alert alert-info">
        <strong>Manager Workspace</strong> — Review pending team business trips, approve department expense claims, and monitor department budgets.
    </div>

    <div id="kpi-grid" class="kpi-grid"></div>

    <div class="two-col-grid">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Team Spend by Category (MYR)</h2></div>
            <div class="card-body"><canvas id="chart-categories" class="chart-canvas"></canvas></div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Monthly Trend (MYR)</h2></div>
            <div class="card-body"><canvas id="chart-monthly" class="chart-canvas"></canvas></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Approval Alerts &amp; Notifications</h2></div>
        <div id="notifications-list" class="card-body"></div>
    </div>
</section>

<?= $view->renderPartial('partials/workspace_panels', ['ctx' => $ctx]) ?>
