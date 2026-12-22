<?php

declare(strict_types=1);

namespace TripClaim\Security;

use PDO;

/**
 * Immutable security & financial audit logger with automatic secret/PII redaction.
 */
final class AuditLogger
{
    private const REDACTED_KEYS = [
        'password',
        'password_hash',
        'token',
        'csrf_token',
        '_csrf_token',
        'mfa_secret',
        'mfa_secret_enc',
        'session_id',
        'authorization',
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public function log(
        ?int $companyId,
        ?int $actorUserId,
        string $eventType,
        string $entityType,
        ?int $entityId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        $oldJson = $oldValues !== null ? $this->encodeRedacted($oldValues) : null;
        $newJson = $newValues !== null ? $this->encodeRedacted($newValues) : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_logs (
                company_id, actor_user_id, event_type, entity_type, entity_id,
                old_values_json, new_values_json, ip_address, user_agent, created_at
             ) VALUES (
                :company_id, :actor_user_id, :event_type, :entity_type, :entity_id,
                :old_values_json, :new_values_json, :ip_address, :user_agent, :created_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':actor_user_id' => $actorUserId,
            ':event_type' => substr($eventType, 0, 80),
            ':entity_type' => substr($entityType, 0, 60),
            ':entity_id' => $entityId,
            ':old_values_json' => $oldJson,
            ':new_values_json' => $newJson,
            ':ip_address' => $ipAddress !== null ? substr($ipAddress, 0, 45) : null,
            ':user_agent' => $userAgent !== null ? substr($userAgent, 0, 255) : null,
            ':created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encodeRedacted(array $data): string
    {
        $redacted = $this->redactRecursive($data);
        $encoded = json_encode($redacted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded !== false ? $encoded : '{}';
    }

    /**
     * @param array<string|int, mixed> $data
     * @return array<string|int, mixed>
     */
    private function redactRecursive(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                $out[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $out[$key] = $this->redactRecursive($value);
                continue;
            }
            $out[$key] = $value;
        }
        return $out;
    }
}
