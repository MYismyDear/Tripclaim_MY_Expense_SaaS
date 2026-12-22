<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

final class TripRepository extends BaseTenantRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $companyId, int $tripId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT bt.*, u.full_name AS employee_name, u.manager_user_id, d.name AS department_name,
                       d.manager_user_id AS department_manager_id, p.name AS project_name
                FROM business_trips bt
                INNER JOIN users u ON u.id = bt.user_id AND u.company_id = bt.company_id
                INNER JOIN departments d ON d.id = bt.department_id AND d.company_id = bt.company_id
                LEFT JOIN projects p ON p.id = bt.project_id AND p.company_id = bt.company_id
                WHERE bt.company_id = :company_id AND bt.id = :id LIMIT 1';
        if ($forUpdate) {
            $sql .= $this->forUpdateClause();
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':company_id' => $companyId, ':id' => $tripId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(int $companyId, ?int $userId = null, ?int $departmentId = null, ?string $status = null): array
    {
        $sql = 'SELECT bt.*, u.full_name AS employee_name, d.name AS department_name, p.name AS project_name
                FROM business_trips bt
                INNER JOIN users u ON u.id = bt.user_id AND u.company_id = bt.company_id
                INNER JOIN departments d ON d.id = bt.department_id AND d.company_id = bt.company_id
                LEFT JOIN projects p ON p.id = bt.project_id AND p.company_id = bt.company_id
                WHERE bt.company_id = :company_id';
        $params = [':company_id' => $companyId];

        if ($userId !== null) {
            $sql .= ' AND bt.user_id = :user_id';
            $params[':user_id'] = $userId;
        }
        if ($departmentId !== null) {
            $sql .= ' AND bt.department_id = :dept_id';
            $params[':dept_id'] = $departmentId;
        }
        if ($status !== null && $status !== '') {
            $sql .= ' AND bt.status = :status';
            $params[':status'] = $status;
        }

        $sql .= ' ORDER BY bt.created_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $companyId, array $data): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO business_trips (
                company_id, trip_code, user_id, department_id, project_id, title, destination,
                departure_date, return_date, business_purpose, estimated_budget_myr,
                transportation_method, accommodation_requirements, additional_notes,
                status, submitted_at, created_at, updated_at
             ) VALUES (
                :company_id, :trip_code, :user_id, :dept_id, :project_id, :title, :destination,
                :dep_date, :ret_date, :purpose, :est_budget,
                :transport, :accommodation, :notes,
                :status, :submitted_at, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':trip_code' => $data['trip_code'],
            ':user_id' => $data['user_id'],
            ':dept_id' => $data['department_id'],
            ':project_id' => $data['project_id'],
            ':title' => $data['title'],
            ':destination' => $data['destination'],
            ':dep_date' => $data['departure_date'],
            ':ret_date' => $data['return_date'],
            ':purpose' => $data['business_purpose'],
            ':est_budget' => $data['estimated_budget_myr'],
            ':transport' => $data['transportation_method'],
            ':accommodation' => $data['accommodation_requirements'],
            ':notes' => $data['additional_notes'],
            ':status' => $data['status'],
            ':submitted_at' => $data['submitted_at'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateStatus(int $companyId, int $tripId, string $status, ?string $approvedAt = null): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE business_trips
             SET status = :status,
                 approved_at = COALESCE(:approved_at, approved_at),
                 updated_at = :now
             WHERE company_id = :company_id AND id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':approved_at' => $approvedAt,
            ':now' => $this->nowUtc(),
            ':company_id' => $companyId,
            ':id' => $tripId,
        ]);
    }

    public function recordApproval(
        int $companyId,
        int $tripId,
        int $approverId,
        string $action,
        ?string $comments,
        ?int $delegatedFromId = null
    ): void {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO trip_approvals (
                company_id, business_trip_id, approver_user_id, delegated_from_user_id,
                step_order, action, comments, acted_at, created_at
             ) VALUES (
                :company_id, :trip_id, :approver_id, :delegated_from, 1, :action, :comments, :acted_at, :created_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':trip_id' => $tripId,
            ':approver_id' => $approverId,
            ':delegated_from' => $delegatedFromId,
            ':action' => $action,
            ':comments' => $comments,
            ':acted_at' => $now,
            ':created_at' => $now,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getApprovals(int $companyId, int $tripId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ta.*, u.full_name AS approver_name
             FROM trip_approvals ta
             INNER JOIN users u ON u.id = ta.approver_user_id AND u.company_id = ta.company_id
             WHERE ta.company_id = :company_id AND ta.business_trip_id = :trip_id
             ORDER BY ta.acted_at ASC'
        );
        $stmt->execute([':company_id' => $companyId, ':trip_id' => $tripId]);
        return $stmt->fetchAll();
    }
}
