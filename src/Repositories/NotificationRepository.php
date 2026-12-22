<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

final class NotificationRepository extends BaseTenantRepository
{
    public function create(
        int $companyId,
        int $userId,
        string $title,
        string $message,
        ?string $entityType = null,
        ?int $entityId = null,
        string $channel = 'in_app'
    ): int {
        $stmt = $this->pdo->prepare(
            "INSERT INTO notifications (
                company_id, user_id, channel, title, message, entity_type, entity_id,
                is_read, delivery_status, created_at
             ) VALUES (
                :company_id, :user_id, :channel, :title, :message, :entity_type, :entity_id,
                0, 'sent', :now
             )"
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':user_id' => $userId,
            ':channel' => $channel,
            ':title' => $title,
            ':message' => $message,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':now' => $this->nowUtc(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(int $companyId, int $userId, int $limit = 20): array
    {
        $safeLimit = max(1, min(50, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT * FROM notifications
             WHERE company_id = :company_id AND user_id = :user_id AND channel = 'in_app'
             ORDER BY created_at DESC, id DESC LIMIT {$safeLimit}"
        );
        $stmt->execute([':company_id' => $companyId, ':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function markRead(int $companyId, int $userId, int $notificationId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE notifications
             SET is_read = 1, read_at = :now
             WHERE company_id = :company_id AND user_id = :user_id AND id = :id'
        );
        $stmt->execute([
            ':now' => $this->nowUtc(),
            ':company_id' => $companyId,
            ':user_id' => $userId,
            ':id' => $notificationId,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCompanyAuditLogs(int $companyId, int $limit = 50): array
    {
        $safeLimit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT a.*, u.full_name AS actor_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.actor_user_id
             WHERE a.company_id = :company_id
             ORDER BY a.created_at DESC, a.id DESC LIMIT {$safeLimit}"
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listPlatformAuditLogs(int $limit = 50): array
    {
        $safeLimit = max(1, min(200, $limit));
        $stmt = $this->pdo->query(
            "SELECT a.*, u.full_name AS actor_name, c.name AS company_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.actor_user_id
             LEFT JOIN companies c ON c.id = a.company_id
             ORDER BY a.created_at DESC, a.id DESC LIMIT {$safeLimit}"
        );
        return $stmt->fetchAll();
    }
}
