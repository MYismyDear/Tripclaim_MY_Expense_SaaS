<?php

declare(strict_types=1);

namespace TripClaim\Services;

use RuntimeException;
use TripClaim\Core\Database;
use TripClaim\Integrations\CurrencyProviderInterface;
use TripClaim\Integrations\OcrProviderInterface;
use TripClaim\Repositories\AdvanceRepository;
use TripClaim\Repositories\ClaimRepository;
use TripClaim\Repositories\CompanyRepository;
use TripClaim\Repositories\TripRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\FileUploadValidator;
use TripClaim\Security\FinancialMath;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

final class ClaimService
{
    public const ALLOWED_CATEGORIES = [
        'Petrol',
        'Toll',
        'Parking',
        'Hotel',
        'Meals',
        'Public Transportation',
        'Flight Tickets',
        'Grab / Taxi',
        'Client Entertainment',
        'Office Supplies',
        'Medical Expenses',
        'Other Expenses',
    ];

    private ClaimRepository $claims;
    private CompanyRepository $companies;
    private TripRepository $trips;
    private AdvanceRepository $advances;
    private CurrencyProviderInterface $currency;
    private OcrProviderInterface $ocr;
    private FileUploadValidator $uploadValidator;
    private AuditLogger $audit;
    private string $storageRoot;

    public function __construct(
        ClaimRepository $claims,
        CompanyRepository $companies,
        TripRepository $trips,
        AdvanceRepository $advances,
        CurrencyProviderInterface $currency,
        OcrProviderInterface $ocr,
        FileUploadValidator $uploadValidator,
        AuditLogger $audit,
        string $storageRoot
    ) {
        $this->claims = $claims;
        $this->companies = $companies;
        $this->trips = $trips;
        $this->advances = $advances;
        $this->currency = $currency;
        $this->ocr = $ocr;
        $this->uploadValidator = $uploadValidator;
        $this->audit = $audit;
        $this->storageRoot = rtrim($storageRoot, '/\\');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listVisible(TenantContext $ctx, ?string $status = null): array
    {
        $companyId = $ctx->requireCompanyId();
        if ($ctx->hasPermission('claim.view_all')) {
            return $this->claims->list($companyId, null, null, $status);
        }
        if ($ctx->hasPermission('claim.view_team')) {
            return $this->claims->list($companyId, null, $ctx->departmentId(), $status);
        }
        return $this->claims->list($companyId, $ctx->userId(), null, $status);
    }

    /**
     * @return array<string, mixed>
     */
    public function getDetail(TenantContext $ctx, int $claimId): array
    {
        $companyId = $ctx->requireCompanyId();
        $claim = $this->claims->findById($companyId, $claimId);
        if ($claim === null) {
            throw new RuntimeException('Expense claim not found.');
        }

        $isOwner = (int) $claim['user_id'] === $ctx->userId();
        $isTeam = $ctx->hasPermission('claim.view_team') && (int) $claim['department_id'] === $ctx->departmentId();
        $isAll = $ctx->hasPermission('claim.view_all');

        if (!$isOwner && !$isTeam && !$isAll) {
            throw new RuntimeException('Forbidden: cannot view this expense claim.');
        }

        $claim['items'] = $this->claims->getItems($companyId, $claimId);
        $claim['receipts'] = $this->claims->listReceiptsForClaim($companyId, $claimId);
        $claim['approvals'] = $this->claims->getApprovals($companyId, $claimId);
        return $claim;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createDraft(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $title = Validator::requiredString($input['title'] ?? null, 3, 180);
        $departmentId = Validator::positiveInt($input['department_id'] ?? $ctx->departmentId());
        $tripId = Validator::positiveInt($input['business_trip_id'] ?? null);
        $projectId = Validator::positiveInt($input['project_id'] ?? null);
        $advanceId = Validator::positiveInt($input['cash_advance_id'] ?? null);

        if ($title === null || $departmentId === null) {
            throw new RuntimeException('Claim title and department are required.');
        }

        if ($tripId !== null) {
            $trip = $this->trips->findById($companyId, $tripId);
            if ($trip === null || (int) $trip['user_id'] !== $ctx->userId()) {
                throw new RuntimeException('Referenced business trip is invalid.');
            }
            if (!in_array($trip['status'], ['approved', 'active', 'completed'], true)) {
                throw new RuntimeException('Referenced business trip must be approved or active.');
            }
        }

        if ($advanceId !== null) {
            $adv = $this->advances->findById($companyId, $advanceId);
            if ($adv === null || (int) $adv['user_id'] !== $ctx->userId()) {
                throw new RuntimeException('Referenced cash advance is invalid.');
            }
            if (!in_array($adv['status'], ['disbursed', 'partially_settled'], true)) {
                throw new RuntimeException('Only disbursed cash advances can be linked to claims.');
            }
        }

        $claimCode = 'CLM-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $claimId = $this->claims->createClaim($companyId, [
            'claim_code' => $claimCode,
            'user_id' => $ctx->userId(),
            'department_id' => $departmentId,
            'business_trip_id' => $tripId,
            'project_id' => $projectId,
            'cash_advance_id' => $advanceId,
            'title' => $title,
        ]);

        $this->audit->log($companyId, $ctx->userId(), 'claim.created', 'expense_claim', $claimId, null, [
            'claim_code' => $claimCode,
        ], $ip, $ua);

        return $claimId;
    }

    /**
     * Adds an expense or mileage line item, performs FX conversion & duplicate check, and recalculates totals.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function addItem(TenantContext $ctx, int $claimId, array $input, string $ip, string $ua): array
    {
        $companyId = $ctx->requireCompanyId();
        $isMileage = filter_var($input['is_mileage'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return Database::transaction(function () use ($ctx, $companyId, $claimId, $input, $isMileage, $ip, $ua): array {
            $claim = $this->claims->findById($companyId, $claimId, true);
            if ($claim === null || (int) $claim['user_id'] !== $ctx->userId()) {
                throw new RuntimeException('Expense claim not found.');
            }
            if (!in_array($claim['status'], ['draft', 'revision_requested'], true)) {
                throw new RuntimeException('Items can only be added when claim is in draft or revision requested state.');
            }

            $expenseDate = Validator::dateYmd($input['expense_date'] ?? null);
            $description = Validator::requiredString($input['description'] ?? null, 2, 255);
            if ($expenseDate === null || $description === null) {
                throw new RuntimeException('Valid expense date and description are required.');
            }

            $projectId = Validator::positiveInt($input['project_id'] ?? ($claim['project_id'] ?? null));

            if ($isMileage) {
                if (!$ctx->hasFeature('mileage')) {
                    throw new RuntimeException('Mileage claims require Business or Professional plan.');
                }
                $category = 'Petrol';
                $origin = Validator::requiredString($input['mileage_origin'] ?? null, 2, 150);
                $dest = Validator::requiredString($input['mileage_destination'] ?? null, 2, 150);
                $distanceKm = Validator::decimal($input['distance_km'] ?? null, 2);
                $vehicleType = Validator::requiredString($input['vehicle_type'] ?? null, 2, 50);

                if ($origin === null || $dest === null || $distanceKm === null || $vehicleType === null) {
                    throw new RuntimeException('Valid origin, destination, distance (KM), and vehicle type are required.');
                }

                $rateRow = $this->companies->findActiveMileageRate($companyId, $vehicleType, $expenseDate);
                $ratePerKm = $rateRow !== null ? (string) $rateRow['rate_per_km_myr'] : '0.7000';
                $origCurrency = 'MYR';
                $fxRate = '1.000000';
                $origAmount = FinancialMath::mul($distanceKm, $ratePerKm, 2);
                $myrAmount = $origAmount;
            } else {
                $category = Validator::inAllowlist($input['category'] ?? null, self::ALLOWED_CATEGORIES);
                $origAmount = Validator::decimal($input['original_amount'] ?? null, 2);
                $origCurrency = Validator::currencyCode($input['original_currency'] ?? 'MYR');

                if ($category === null || $origAmount === null || $origCurrency === null) {
                    throw new RuntimeException('Valid expense category, positive amount, and 3-letter currency are required.');
                }

                if ($origCurrency !== 'MYR' && !$ctx->hasFeature('multi_currency')) {
                    throw new RuntimeException('Multi-currency claims require Business or Professional plan.');
                }

                $fxRate = $origCurrency === 'MYR'
                    ? '1.000000'
                    : $this->currency->getRateToMyr($origCurrency, $expenseDate);
                $myrAmount = $origCurrency === 'MYR'
                    ? $origAmount
                    : FinancialMath::mul($origAmount, $fxRate, 2);
            }

            $fingerprint = hash(
                'sha256',
                implode('|', [$companyId, $ctx->userId(), $expenseDate, $category, $origAmount, $origCurrency])
            );

            if ($this->claims->hasDuplicateFingerprint($companyId, $fingerprint)) {
                throw new RuntimeException('Potential duplicate expense detected (matching date, category, and amount).');
            }

            $policyFlag = $this->evaluatePolicyFlag($companyId, $category, $myrAmount);

            $itemId = $this->claims->addItem($companyId, $claimId, [
                'user_id' => $ctx->userId(),
                'expense_date' => $expenseDate,
                'category' => $category,
                'description' => $description,
                'original_amount' => $origAmount,
                'original_currency' => $origCurrency,
                'exchange_rate' => $fxRate,
                'myr_amount' => $myrAmount,
                'conversion_date' => $expenseDate,
                'is_mileage' => $isMileage ? 1 : 0,
                'mileage_origin' => $isMileage ? $origin : null,
                'mileage_destination' => $isMileage ? $dest : null,
                'distance_km' => $isMileage ? $distanceKm : null,
                'vehicle_type' => $isMileage ? $vehicleType : null,
                'rate_per_km_myr' => $isMileage ? $ratePerKm : null,
                'project_id' => $projectId,
                'duplicate_fingerprint' => $fingerprint,
                'policy_flag' => $policyFlag,
            ]);

            $totals = $this->recalculateClaimTotals($companyId, $claim);

            $this->audit->log($companyId, $ctx->userId(), 'claim.item_added', 'expense_item', $itemId, null, [
                'claim_id' => $claimId,
                'category' => $category,
                'myr_amount' => $myrAmount,
                'policy_flag' => $policyFlag,
            ], $ip, $ua);

            return [
                'item_id' => $itemId,
                'myr_amount' => $myrAmount,
                'exchange_rate' => $fxRate,
                'policy_flag' => $policyFlag,
                'totals' => $totals,
            ];
        });
    }

    public function submitClaim(TenantContext $ctx, int $claimId, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();

        Database::transaction(function () use ($ctx, $companyId, $claimId, $ip, $ua): void {
            $claim = $this->claims->findById($companyId, $claimId, true);
            if ($claim === null || (int) $claim['user_id'] !== $ctx->userId()) {
                throw new RuntimeException('Expense claim not found.');
            }
            if (!in_array($claim['status'], ['draft', 'revision_requested'], true)) {
                throw new RuntimeException('Claim cannot be submitted from its current status.');
            }

            $items = $this->claims->getItems($companyId, $claimId);
            if ($items === []) {
                throw new RuntimeException('Cannot submit an empty expense claim.');
            }

            foreach ($items as $item) {
                $policy = $this->companies->findPolicyByCategory($companyId, (string) $item['category']);
                $reqAbove = $policy !== null ? (string) $policy['receipt_required_above_myr'] : '0.00';
                if (
                    (int) $item['is_mileage'] === 0 &&
                    (int) $item['receipt_count'] === 0 &&
                    FinancialMath::compare((string) $item['myr_amount'], $reqAbove, 2) > 0
                ) {
                    throw new RuntimeException(
                        'Receipt attachment required for "' . $item['category'] . '" above RM' . $reqAbove . '.'
                    );
                }
            }

            $this->recalculateClaimTotals($companyId, $claim);
            $this->claims->updateStatus($companyId, $claimId, 'submitted', 1, gmdate('Y-m-d H:i:s'));

            $this->audit->log($companyId, $ctx->userId(), 'claim.submitted', 'expense_claim', $claimId, [
                'status' => $claim['status'],
            ], [
                'status' => 'submitted',
            ], $ip, $ua);
        });
    }

    /**
     * Securely validates and stores a receipt file outside public/ for an expense item.
     *
     * @param array<string, mixed> $file
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public function uploadReceipt(
        TenantContext $ctx,
        int $itemId,
        array $file,
        array $meta,
        bool $requireUploadedFile = true,
        string $ip = '127.0.0.1',
        string $ua = ''
    ): array {
        $companyId = $ctx->requireCompanyId();
        $item = $this->claims->findItem($companyId, $itemId);
        if ($item === null || (int) $item['user_id'] !== $ctx->userId()) {
            throw new RuntimeException('Expense item not found.');
        }
        if (!in_array($item['claim_status'], ['draft', 'revision_requested'], true)) {
            throw new RuntimeException('Receipts can only be attached to draft or revision-requested claims.');
        }

        $validated = $this->uploadValidator->validate($file, $requireUploadedFile);
        if ($this->claims->hasDuplicateReceiptHash($companyId, $validated['sha256'])) {
            throw new RuntimeException('Duplicate receipt file detected: this exact document was already uploaded.');
        }

        $companyDir = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($ctx->companyUuid() ?? ('company_' . $companyId)));
        $subDir = 'receipts/' . $companyDir . '/' . gmdate('Y/m');
        $targetDir = $this->storageRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subDir);
        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Failed to create private receipt directory.');
        }

        $storedFilename = bin2hex(random_bytes(16)) . '.' . $validated['ext'];
        $relPath = $subDir . '/' . $storedFilename;
        $destPath = $targetDir . DIRECTORY_SEPARATOR . $storedFilename;

        $moved = $requireUploadedFile
            ? move_uploaded_file($validated['tmp_path'], $destPath)
            : copy($validated['tmp_path'], $destPath);

        if (!$moved) {
            throw new RuntimeException('Failed to persist uploaded receipt securely.');
        }

        $docClass = Validator::inAllowlist($meta['doc_classification'] ?? 'receipt', [
            'receipt', 'tax_invoice', 'e_invoice', 'boarding_pass', 'mileage_proof', 'other',
        ]) ?? 'receipt';

        $receiptId = $this->claims->createReceipt($companyId, [
            'expense_item_id' => $itemId,
            'uploaded_by' => $ctx->userId(),
            'original_filename' => $validated['original_name'],
            'stored_filename' => $storedFilename,
            'storage_rel_path' => $relPath,
            'mime_type' => $validated['mime'],
            'file_ext' => $validated['ext'],
            'file_size_bytes' => $validated['size'],
            'file_sha256' => $validated['sha256'],
            'doc_classification' => $docClass,
            'einvoice_uuid' => Validator::optionalString($meta['einvoice_uuid'] ?? null, 100),
            'einvoice_supplier_tin' => Validator::optionalString($meta['einvoice_supplier_tin'] ?? null, 50),
            'einvoice_invoice_no' => Validator::optionalString($meta['einvoice_invoice_no'] ?? null, 100),
        ]);

        $this->audit->log($companyId, $ctx->userId(), 'receipt.uploaded', 'receipt', $receiptId, null, [
            'expense_item_id' => $itemId,
            'doc_classification' => $docClass,
            'sha256' => $validated['sha256'],
        ], $ip, $ua);

        return [
            'receipt_id' => $receiptId,
            'doc_classification' => $docClass,
            'sha256' => $validated['sha256'],
        ];
    }

    /**
     * Authorizes receipt access and resolves its absolute storage path safely.
     *
     * @return array{receipt: array<string, mixed>, path: string}
     */
    public function authorizeReceiptAccess(TenantContext $ctx, int $receiptId, string $ip, string $ua): array
    {
        $companyId = $ctx->requireCompanyId();
        $receipt = $this->claims->findReceipt($companyId, $receiptId);
        if ($receipt === null) {
            throw new RuntimeException('Receipt not found.');
        }

        $isOwner = (int) $receipt['owner_user_id'] === $ctx->userId();
        $isTeam = $ctx->hasPermission('claim.view_team') && (int) $receipt['department_id'] === $ctx->departmentId();
        $isFinanceOrAll = $ctx->hasPermission('claim.view_all') || $ctx->hasPermission('claim.verify_finance');

        if (!$isOwner && !$isTeam && !$isFinanceOrAll) {
            throw new RuntimeException('Forbidden: unauthorized receipt access.');
        }

        $fullPath = FileUploadValidator::resolveSafePath($this->storageRoot, (string) $receipt['storage_rel_path']);
        if (!is_file($fullPath)) {
            throw new RuntimeException('Receipt file missing on storage.');
        }

        $this->audit->log($companyId, $ctx->userId(), 'receipt.accessed', 'receipt', $receiptId, null, null, $ip, $ua);

        return ['receipt' => $receipt, 'path' => $fullPath];
    }

    /**
     * Runs OCR extraction for a receipt (Professional plan).
     *
     * @return array<string, mixed>
     */
    public function runReceiptOcr(TenantContext $ctx, int $receiptId, string $ip, string $ua): array
    {
        $access = $this->authorizeReceiptAccess($ctx, $receiptId, $ip, $ua);
        $receipt = $access['receipt'];
        $extracted = $this->ocr->extractReceiptData($access['path'], (string) $receipt['mime_type']);
        $json = json_encode($extracted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $this->claims->saveReceiptOcr($ctx->requireCompanyId(), $receiptId, 'completed', $json);
        $this->audit->log($ctx->requireCompanyId(), $ctx->userId(), 'receipt.ocr_extracted', 'receipt', $receiptId, null, $extracted, $ip, $ua);

        return $extracted;
    }

    /**
     * @param array<string, mixed> $claim
     * @return array{total_myr: string, advance_offset_myr: string, net_payable_myr: string}
     */
    private function recalculateClaimTotals(int $companyId, array $claim): array
    {
        $claimId = (int) $claim['id'];
        $items = $this->claims->getItems($companyId, $claimId);
        $total = '0.00';
        foreach ($items as $item) {
            $total = FinancialMath::add($total, (string) $item['myr_amount'], 2);
        }

        $offset = '0.00';
        if (!empty($claim['cash_advance_id'])) {
            $adv = $this->advances->findById($companyId, (int) $claim['cash_advance_id']);
            if ($adv !== null && in_array($adv['status'], ['disbursed', 'partially_settled'], true)) {
                $remainingAdv = (string) $adv['remaining_balance_myr'];
                $offset = FinancialMath::compare($total, $remainingAdv, 2) >= 0 ? $remainingAdv : $total;
            }
        }

        $netPayable = FinancialMath::maxZero(FinancialMath::sub($total, $offset, 2), 2);
        $this->claims->updateTotals($companyId, $claimId, $total, $offset, $netPayable);

        return [
            'total_myr' => $total,
            'advance_offset_myr' => $offset,
            'net_payable_myr' => $netPayable,
        ];
    }

    private function evaluatePolicyFlag(int $companyId, string $category, string $myrAmount): ?string
    {
        $policy = $this->companies->findPolicyByCategory($companyId, $category);
        if ($policy === null || $policy['per_item_limit_myr'] === null) {
            return null;
        }
        $limit = (string) $policy['per_item_limit_myr'];
        if (FinancialMath::compare($myrAmount, $limit, 2) > 0) {
            return 'EXCEEDS_ITEM_LIMIT_RM' . $limit;
        }
        return null;
    }
}
