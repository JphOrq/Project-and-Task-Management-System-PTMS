<?php

namespace App\Models;

use CodeIgniter\Model;
use RuntimeException;

class ActivityModel extends Model
{
    public const SIGNED_IN = 'signed_in';
    public const VERIFIED_SIGN_IN = 'signed_in_verified';
    public const SIGN_IN_CHALLENGED = 'sign_in_challenged';
    public const PASSWORD_RESET = 'password_reset';
    public const EMAIL_CHANGED = 'email_changed';
    public const PASSWORD_CHANGED = 'password_changed';
    public const PASSWORD_RENEWED = 'password_renewed';

    protected $table = 'ptms_activity';
    protected $allowedFields = ['actor_id', 'action', 'subject_type', 'subject_id', 'description', 'created_at'];

    public function record(?int $actorId, string $action, string $type, ?int $subjectId, string $description, ?int $occurredAt = null): void
    {
        if (
            $this->insert([
                'actor_id' => $actorId,
                'action' => $action,
                'subject_type' => $type,
                'subject_id' => $subjectId,
                'description' => mb_substr($description, 0, 255),
                'created_at' => date('Y-m-d H:i:s', $occurredAt ?? time()),
            ]) === false
        ) {
            throw new RuntimeException('Unable to record activity.');
        }
    }

    public function lastPasswordChange(int $accountId): ?string
    {
        $event = $this->select('created_at')
            ->where('actor_id', $accountId)
            ->where('subject_type', 'account')
            ->where('subject_id', $accountId)
            ->whereIn('action', [self::PASSWORD_CHANGED, self::PASSWORD_RESET, self::PASSWORD_RENEWED])
            ->orderBy('id', 'DESC')
            ->first();

        return $event['created_at'] ?? null;
    }

    // An abandoned challenge must still require verification on the next attempt, even in another browser.
    public function renewalOtpRequired(int $accountId): bool
    {
        $event = $this->select('action')
            ->where('actor_id', $accountId)
            ->whereIn('action', [self::PASSWORD_RENEWED, self::VERIFIED_SIGN_IN])
            ->orderBy('id', 'DESC')
            ->first();

        return ($event['action'] ?? null) === self::PASSWORD_RENEWED;
    }

    public function latestLoginEvent(int $accountId): ?array
    {
        return $this->select('id, action, created_at')
            ->groupStart()
                ->where('actor_id', $accountId)
                ->whereIn('action', [
                    self::SIGNED_IN, self::VERIFIED_SIGN_IN, self::SIGN_IN_CHALLENGED, self::PASSWORD_RESET,
                self::PASSWORD_CHANGED,
                self::PASSWORD_RENEWED,
                ])
            ->groupEnd()
            ->orGroupStart()
                ->where('subject_type', 'account')
                ->where('subject_id', $accountId)
                ->where('action', self::EMAIL_CHANGED)
            ->groupEnd()
            ->orGroupStart()
                ->where('actor_id', null)
                ->where('action', 'backup_restored')
            ->groupEnd()
            ->orderBy('id', 'DESC')
            ->first();
    }

    public function withActor(): self
    {
        return $this->select('ptms_activity.*, ptms_users.name AS actor_name')
            ->join('ptms_users', 'ptms_users.id = ptms_activity.actor_id', 'left');
    }
}
