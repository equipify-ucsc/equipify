<?php
declare(strict_types=1);
require_once __DIR__ . '/ComplaintModel.php';

final class ComplaintActionModel
{
    public static function changeStatus(int $id, string $status, int $actorId, ?int $expectedVersion = null, ?string $reason = null): array
    {
        if (!in_array($status, ComplaintModel::STATUSES, true)) throw new InvalidArgumentException('Invalid status.');
        return self::mutate($id, $actorId, $expectedVersion, ['status' => $status], $reason);
    }

    public static function classify(int $id, int $actorId, int $expectedVersion, ?string $severity, ?string $priority): array
    {
        if (($severity !== null && !in_array($severity, ComplaintModel::SEVERITIES, true))
            || ($priority !== null && !in_array($priority, ComplaintModel::PRIORITIES, true))) {
            throw new InvalidArgumentException('Invalid severity or priority.');
        }
        if (!ComplaintModel::classificationSupported()) throw new DomainException('Complaint classification migration is pending.', 409);
        return self::mutate($id, $actorId, $expectedVersion, ['severity' => $severity, 'priority' => $priority]);
    }

    private static function mutate(int $id, int $actorId, ?int $expectedVersion, array $changes, ?string $reason = null): array
    {
        $db = getDbConnection();
        $supported = ComplaintModel::classificationSupported();
        if ($supported && ($expectedVersion === null || $expectedVersion < 0 || $expectedVersion > 4294967295)) throw new DomainException('A nonnegative expected_version is required.', 422);
        $owns = !$db->inTransaction();
        if ($owns) $db->beginTransaction(); else $db->exec('SAVEPOINT complaint_mutation');
        try {
            // Every complaint mutation locks/revalidates its actor before the complaint.
            $stmt = $db->prepare('SELECT role, account_status FROM users WHERE user_id = ? FOR UPDATE');
            $stmt->execute([$actorId]);
            $actor = $stmt->fetch();
            if (!$actor || $actor['role'] !== 'admin' || $actor['account_status'] !== 'active') throw new DomainException('Active Admin required.', 403);
            $stmt = $db->prepare('SELECT * FROM complaints WHERE complaint_id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $previous = $stmt->fetch();
            if (!$previous) throw new DomainException('Complaint not found.', 404);
            if (!$supported && array_key_exists('complaint_version', $previous)) throw new DomainException('Complaint migration is incomplete. Contact an administrator.', 409);
            if ($supported && (int) $previous['complaint_version'] !== $expectedVersion) throw new DomainException('This complaint changed. Reload its details before saving again.', 409);
            $workflow = array_key_exists('status', $changes);
            if ($workflow) {
                if (!ComplaintModel::workflowSupported()) throw new DomainException('Complaint workflow migration is pending or incomplete.', 409);
                if (!in_array($changes['status'], ComplaintModel::TRANSITIONS[$previous['status']] ?? [], true)) throw new DomainException('Invalid complaint workflow transition.', 422);
                if (($reason !== null && mb_strlen($reason) > 2000)
                    || (in_array($changes['status'], ['resolved','dismissed','escalated'], true) && ($reason === null || trim($reason) === ''))) throw new DomainException('Provide a reason or resolution outcome of at most 2000 characters.', 422);
                $reason = $reason === null ? null : trim($reason);
            }
            $changed = [];
            foreach ($changes as $field => $value) if ($previous[$field] !== $value) $changed[$field] = $value;
            if ($changed) {
                $sets = array_map(static fn($field) => "$field = ?", array_keys($changed));
                $updateValues = array_values($changed);
                if ($workflow) {
                    $prefix = ['resolved' => 'resolved', 'dismissed' => 'dismissed', 'escalated' => 'escalated'][$changes['status']] ?? null;
                    if ($prefix !== null) {
                        $textField = ['resolved'=>'resolution_outcome','dismissed'=>'dismissal_reason','escalated'=>'escalation_reason'][$prefix];
                        $sets[] = "$textField = ?";
                        $updateValues[] = $reason;
                        $sets[] = $prefix . '_by = ' . $actorId;
                        $sets[] = $prefix . '_at = CURRENT_TIMESTAMP';
                    }
                }
                if ($supported) $sets[] = 'complaint_version = complaint_version + 1';
                $stmt = $db->prepare('UPDATE complaints SET ' . implode(', ', $sets) . ' WHERE complaint_id = ?');
                $stmt->execute(array_merge($updateValues, [$id]));
                foreach ($changed as $field => $value) {
                    $columns = ['complaint_id','actor_user_id','action_type','description','previous_status','new_status'];
                    $description = $field === 'status' ? 'Status changed to ' . $value : ucfirst($field) . ' changed';
                    $values = [$id, $actorId, $field . '_changed', $description, $previous['status'], $changes['status'] ?? $previous['status']];
                    if ($supported) {
                        $columns = array_merge($columns, ['previous_severity','new_severity','previous_priority','new_priority']);
                        $values = array_merge($values, [$previous['severity'], array_key_exists('severity', $changes) ? $changes['severity'] : $previous['severity'],
                            $previous['priority'], array_key_exists('priority', $changes) ? $changes['priority'] : $previous['priority']]);
                    }
                    if ($workflow) { $columns[] = 'workflow_reason'; $values[] = $reason; }
                    $stmt = $db->prepare('INSERT INTO complaint_actions (' . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')');
                    $stmt->execute($values);
                }
            }
            if ($changed && $workflow) NotificationService::complaintWorkflow($previous, (int)$previous['complaint_version'] + 1, $changes['status']);
            $result = ComplaintModel::find($id);
            if ($owns) $db->commit(); else $db->exec('RELEASE SAVEPOINT complaint_mutation');
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                if ($owns) $db->rollBack();
                else { $db->exec('ROLLBACK TO SAVEPOINT complaint_mutation'); $db->exec('RELEASE SAVEPOINT complaint_mutation'); }
            }
            throw $e;
        }
    }
}
