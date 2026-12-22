<?php
/** @var \TripClaim\Core\View $view */
/** @var \TripClaim\Security\TenantContext $ctx */
$role = $ctx->roleCode();
?>

<?php if ($role !== 'super_admin'): ?>
<!-- Business Trips Tab -->
<section id="tab-trips" class="tab-panel">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Submit Business Trip Request</h2>
        </div>
        <div class="card-body">
            <form id="trip-create-form">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="trip-title">Trip Title</label>
                        <input id="trip-title" name="title" class="form-control" required minlength="3">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="trip-dest">Destination</label>
                        <input id="trip-dest" name="destination" class="form-control" required placeholder="Penang / Singapore">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="trip-dep">Departure Date</label>
                        <input id="trip-dep" name="departure_date" type="date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="trip-ret">Return Date</label>
                        <input id="trip-ret" name="return_date" type="date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="trip-budget">Estimated Budget (MYR)</label>
                        <input id="trip-budget" name="estimated_budget_myr" type="number" step="0.01" min="0" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="trip-transport">Transportation Method</label>
                        <select id="trip-transport" name="transportation_method" class="form-control" required>
                            <option value="Company / Personal Car">Company / Personal Car</option>
                            <option value="Flight">Flight</option>
                            <option value="ETS / Train">ETS / Train</option>
                            <option value="Grab / Taxi">Grab / Taxi</option>
                            <option value="Bus">Bus</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="trip-accom">Accommodation Requirements</label>
                        <input id="trip-accom" name="accommodation_requirements" class="form-control" placeholder="e.g. 2 nights near client site">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="trip-notes">Additional Notes</label>
                        <input id="trip-notes" name="additional_notes" class="form-control">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="trip-purpose">Business Purpose</label>
                    <textarea id="trip-purpose" name="business_purpose" class="form-control" rows="2" required minlength="5"></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Submit Trip Request</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Business Trips</h2>
            <div class="toolbar">
                <select id="trip-filter-status" class="form-control" aria-label="Filter trips by status">
                    <option value="">All Statuses</option>
                    <option value="submitted">Submitted</option>
                    <option value="approved">Approved</option>
                    <option value="active">Active</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code</th><th>Title</th><th>Destination</th><th>Dates</th><th>Budget</th><th>Employee</th><th>Status</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="trips-tbody"></tbody>
            </table>
        </div>
    </div>
</section>

<!-- Expense Claims Tab -->
<section id="tab-claims" class="tab-panel">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">New Expense Claim Draft</h2>
        </div>
        <div class="card-body">
            <form id="claim-create-form">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="claim-title">Claim Title</label>
                        <input id="claim-title" name="title" class="form-control" required placeholder="e.g. Penang Client Visit Claims">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="claim-trip-id">Business Trip ID (Optional)</label>
                        <input id="claim-trip-id" name="business_trip_id" type="number" min="1" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="claim-adv-id">Cash Advance ID (Optional)</label>
                        <input id="claim-adv-id" name="cash_advance_id" type="number" min="1" class="form-control">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Create Claim &amp; Add Items</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Expense Claims</h2>
            <div class="toolbar">
                <select id="claim-filter-status" class="form-control" aria-label="Filter claims by status">
                    <option value="">All Statuses</option>
                    <option value="draft">Draft</option>
                    <option value="submitted">Submitted</option>
                    <option value="manager_approved">Manager Approved</option>
                    <option value="approved">Approved</option>
                    <option value="paid">Paid</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code</th><th>Title</th><th>Employee</th><th>Gross MYR</th><th>Advance Offset</th><th>Net Payable</th><th>Status</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="claims-tbody"></tbody>
            </table>
        </div>
    </div>

    <!-- Claim Item & Receipt Modal -->
    <div id="claim-detail-modal" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="claim-modal-title">
        <div class="modal-box">
            <div class="modal-header">
                <h3 id="claim-modal-title" class="card-title">Claim Line Items &amp; Receipts</h3>
                <button type="button" id="close-claim-modal" class="btn btn-sm btn-secondary">Close</button>
            </div>
            <div class="modal-body">
                <div id="claim-modal-body" class="form-group"></div>

                <hr>
                <h4>Add Expense / Mileage Item</h4>
                <form id="claim-item-form">
                    <input type="hidden" id="item-claim-id" name="claim_id" value="">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label" for="item-date">Expense Date</label>
                            <input id="item-date" name="expense_date" type="date" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-cat">Category</label>
                            <select id="item-cat" name="category" class="form-control">
                                <option value="Petrol">Petrol</option>
                                <option value="Toll">Toll</option>
                                <option value="Parking">Parking</option>
                                <option value="Hotel">Hotel</option>
                                <option value="Meals">Meals</option>
                                <option value="Public Transportation">Public Transportation</option>
                                <option value="Flight Tickets">Flight Tickets</option>
                                <option value="Grab / Taxi">Grab / Taxi</option>
                                <option value="Client Entertainment">Client Entertainment</option>
                                <option value="Office Supplies">Office Supplies</option>
                                <option value="Medical Expenses">Medical Expenses</option>
                                <option value="Other Expenses">Other Expenses</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-curr">Currency</label>
                            <select id="item-curr" name="original_currency" class="form-control">
                                <option value="MYR">MYR</option>
                                <option value="SGD">SGD</option>
                                <option value="USD">USD</option>
                                <option value="THB">THB</option>
                                <option value="JPY">JPY</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-amt">Amount (or leave if Mileage)</label>
                            <input id="item-amt" name="original_amount" type="number" step="0.01" min="0.01" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-desc">Description</label>
                            <input id="item-desc" name="description" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-mileage">Mileage Claim?</label>
                            <select id="item-mileage" name="is_mileage" class="form-control">
                                <option value="0">Standard Expense</option>
                                <option value="1">Business Mileage (KM x Rate)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-origin">Mileage Origin</label>
                            <input id="item-origin" name="mileage_origin" class="form-control" placeholder="KL Sentral">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-dest">Mileage Destination</label>
                            <input id="item-dest" name="mileage_destination" class="form-control" placeholder="Ipoh">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-km">Distance (KM)</label>
                            <input id="item-km" name="distance_km" type="number" step="0.01" min="0.01" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="item-vehicle">Vehicle Type</label>
                            <select id="item-vehicle" name="vehicle_type" class="form-control">
                                <option value="Car">Car</option>
                                <option value="Motorcycle">Motorcycle</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">Add Item to Claim</button>
                </form>

                <hr>
                <h4>Upload Receipt / LHDN e-Invoice Supporting Document</h4>
                <form id="receipt-upload-form" enctype="multipart/form-data">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label" for="upload-item-id">Expense Item ID</label>
                            <input id="upload-item-id" name="item_id" class="form-control" readonly placeholder="Click Upload on an item row">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="upload-class">Document Type</label>
                            <select id="upload-class" name="doc_classification" class="form-control">
                                <option value="receipt">Receipt</option>
                                <option value="tax_invoice">Tax Invoice</option>
                                <option value="e_invoice">LHDN e-Invoice</option>
                                <option value="boarding_pass">Boarding Pass</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="upload-einv">e-Invoice UUID (Optional)</label>
                            <input id="upload-einv" name="einvoice_uuid" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="upload-file">File (JPG, PNG, PDF max 5MB)</label>
                            <input id="upload-file" name="receipt" type="file" class="form-control" accept=".jpg,.jpeg,.png,.pdf" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-secondary">Upload Receipt</button>
                </form>
            </div>
        </div>
    </div>
</section>

<!-- Cash Advances Tab -->
<section id="tab-advances" class="tab-panel">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Request Cash Advance</h2></div>
        <div class="card-body">
            <form id="advance-create-form">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="adv-purpose">Purpose</label>
                        <input id="adv-purpose" name="purpose" class="form-control" required minlength="5">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="adv-amount">Requested Amount (MYR)</label>
                        <input id="adv-amount" name="requested_amount_myr" type="number" step="0.01" min="1" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="adv-trip">Business Trip ID (Optional)</label>
                        <input id="adv-trip" name="business_trip_id" type="number" min="1" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="adv-date">Needed By Date</label>
                        <input id="adv-date" name="needed_by_date" type="date" class="form-control">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Request Advance</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Cash Advances &amp; Settlements</h2></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code</th><th>Employee</th><th>Purpose</th><th>Requested</th><th>Disbursed</th><th>Remaining</th><th>Status</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="advances-tbody"></tbody>
            </table>
        </div>
    </div>
</section>

<!-- Reimbursements Tab -->
<section id="tab-reimbursements" class="tab-panel">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Reimbursements &amp; Payment Tracking</h2>
            <?php if (in_array($role, ['finance', 'company_admin'], true)): ?>
                <div class="toolbar">
                    <a class="btn btn-sm btn-secondary" href="<?= $view->e($view->url('/api/reports/reimbursements.csv')) ?>">Export CSV</a>
                    <a class="btn btn-sm btn-secondary" href="<?= $view->e($view->url('/api/reports/reimbursements.pdf')) ?>">Export PDF</a>
                </div>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Reimb Code</th><th>Claim Code</th><th>Payee</th><th>Gross</th><th>Adv Offset</th><th>Payable</th><th>Status</th><th>Payment Ref</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="reimbursements-tbody"></tbody>
            </table>
        </div>
    </div>
</section>

<?php if (in_array($role, ['manager', 'finance', 'company_admin'], true)): ?>
<!-- Budgets Tab -->
<section id="tab-budgets" class="tab-panel">
    <?php if (in_array($role, ['finance', 'company_admin'], true)): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Configure Budget</h2></div>
            <div class="card-body">
                <form id="budget-create-form">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label" for="bud-scope">Scope</label>
                            <select id="bud-scope" name="scope_type" class="form-control" required>
                                <option value="department">Department</option>
                                <option value="project">Project</option>
                                <option value="trip">Business Trip</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="bud-dept">Department / Project / Trip ID</label>
                            <input id="bud-dept" name="department_id" type="number" min="1" class="form-control" placeholder="Department ID">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="bud-start">Period Start</label>
                            <input id="bud-start" name="period_start" type="date" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="bud-end">Period End</label>
                            <input id="bud-end" name="period_end" type="date" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="bud-amt">Budget Limit (MYR)</label>
                            <input id="bud-amt" name="budget_amount_myr" type="number" step="0.01" min="1" class="form-control" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">Save Budget</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Budget Utilization &amp; Overspending Alerts</h2></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Scope</th><th>Period</th><th>Budget</th><th>Utilized</th><th>Remaining (%)</th><th>Alert State</th>
                    </tr>
                </thead>
                <tbody id="budgets-tbody"></tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($role === 'company_admin'): ?>
<!-- Company Admin Tab -->
<section id="tab-company" class="tab-panel">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Company Profile (Malaysian SSM &amp; LHDN TIN)</h2></div>
        <div class="card-body">
            <form id="company-profile-form">
                <div class="form-grid">
                    <div class="form-group"><label class="form-label">Company Name</label><input name="name" class="form-control" required></div>
                    <div class="form-group"><label class="form-label">SSM Reg No.</label><input name="ssm_reg_no" class="form-control" required></div>
                    <div class="form-group"><label class="form-label">LHDN TIN</label><input name="tin_no" class="form-control"></div>
                    <div class="form-group"><label class="form-label">SST No.</label><input name="sst_no" class="form-control"></div>
                    <div class="form-group"><label class="form-label">Company Email</label><input name="email" type="email" class="form-control" required></div>
                    <div class="form-group"><label class="form-label">Phone</label><input name="phone" class="form-control"></div>
                </div>
                <button type="submit" class="btn btn-primary">Update Company Profile</button>
            </form>
        </div>
    </div>

    <div class="two-col-grid">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Invite Employee</h2></div>
            <div class="card-body">
                <form id="invite-employee-form">
                    <div class="form-group"><label class="form-label">Full Name</label><input name="full_name" class="form-control" required></div>
                    <div class="form-group"><label class="form-label">Work Email</label><input name="email" type="email" class="form-control" required></div>
                    <div class="form-group">
                        <label class="form-label">Role</label>
                        <select name="role_code" class="form-control" required>
                            <option value="employee">Employee</option>
                            <option value="manager">Manager</option>
                            <option value="finance">Finance</option>
                            <option value="company_admin">Company Admin</option>
                        </select>
                    </div>
                    <div class="form-group"><label class="form-label">Employee Code</label><input name="employee_code" class="form-control" placeholder="EMP-002"></div>
                    <button type="submit" class="btn btn-primary">Send Invitation</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">SaaS Subscription Plan</h2></div>
            <div class="card-body">
                <p id="subscription-summary" class="alert alert-info">Loading subscription...</p>
                <form id="subscription-change-form">
                    <div class="form-group">
                        <label class="form-label">Select Plan (Proposed Test Pricing)</label>
                        <select name="plan_code" class="form-control">
                            <option value="starter">Starter — RM39/month (up to 10 employees)</option>
                            <option value="business">Business — RM89/month (up to 30 employees)</option>
                            <option value="professional">Professional — RM169/month (up to 100 employees)</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Switch Plan</button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Company Directory</h2></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr><th>Code</th><th>Name</th><th>Email</th><th>Role</th><th>Department</th><th>Status</th></tr>
                </thead>
                <tbody id="employees-tbody"></tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>

<?php else: ?>
<!-- Super Admin Platform Tab -->
<section id="tab-platform" class="tab-panel">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Registered SME Companies &amp; Subscriptions</h2></div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr><th>Company</th><th>SSM Reg No.</th><th>Subscription</th><th>Seats Used</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody id="platform-companies-tbody"></tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>
