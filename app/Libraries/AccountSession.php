<?php

namespace App\Libraries;

use App\Models\ActivityModel;
use App\Models\UserModel;
use DateTimeImmutable;
use DateTimeZone;

class AccountSession
{
    public const PASSWORD_DAYS = 60;

    private const IDLE_LIMIT = 1800;
    private const MAX_AGE = 43200;
    private const KEY = 'ptms_account';
    private const RENEWAL_KEY = 'ptms_password_renewal';
    private const RENEWAL_LIFETIME = 900;

    public static function current(bool $touch = true): ?array
    {
        $session = session();
        $state = $session->get(self::KEY);
        if (!is_array($state)) {
            return null;
        }

        $now = time();
        $account = (new UserModel())->accountRecord($state['id']);
        if (
            $account === null || (int) $account['status'] !== UserModel::ACTIVE
            || (int) $account['session_version'] !== $state['version']
            || $now - $state['last_seen'] >= self::IDLE_LIMIT || $now - $state['signed_in'] >= self::MAX_AGE
        ) {
            $session->remove(self::KEY);
            $session->regenerate(true);

            return null;
        }

        // Recheck the stored date even for sessions that were already signed in.
        $expiry = self::passwordExpiry($account);
        if ($touch) {
            $state['last_seen'] = $now;
        }
        if ($touch || ($state['password_expires_at'] ?? null) !== $expiry) {
            $state['password_expires_at'] = $expiry;
            $session->set(self::KEY, $state);
        }

        return $account;
    }

    private static function passwordDate(array $account): ?DateTimeImmutable
    {
        $lastSet = $account['last_password_reset']
            ?? (new ActivityModel())->lastPasswordChange((int) $account['id'])
            ?? $account['created_at'];
        $zone = new DateTimeZone(config('App')->appTimezone);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $lastSet, $zone);

        return $date && $date->format('Y-m-d H:i:s') === $lastSet ? $date : null;
    }

    private static function passwordExpiry(array $account): int
    {
        return self::passwordDate($account)?->modify('+' . self::PASSWORD_DAYS . ' days')->getTimestamp() ?? 0;
    }

    public static function passwordExpired(array $account): bool
    {
        return time() >= self::passwordExpiry($account);
    }

    public static function passwordAgeDays(array $account): ?int
    {
        $date = self::passwordDate($account);

        return $date?->diff(new DateTimeImmutable('now', $date->getTimezone()))->days;
    }

    public static function passwordExpiresAt(): int
    {
        return session()->get(self::KEY)['password_expires_at'] ?? 0;
    }

    public static function passwordChangeRequired(): bool
    {
        return session()->has(self::RENEWAL_KEY) || time() >= self::passwordExpiresAt();
    }

    // Password verification alone never creates a workspace session.
    public static function beginRenewal(array $account): void
    {
        self::clearAccess();
        session()->set(self::RENEWAL_KEY, [
            'id' => (int) $account['id'],
            'version' => (int) $account['session_version'],
            'expires' => time() + self::RENEWAL_LIFETIME,
        ]);
    }

    public static function pendingRenewal(): ?array
    {
        $state = session()->get(self::RENEWAL_KEY);
        if (!is_array($state)) {
            return null;
        }

        $account = (new UserModel())->accountRecord($state['id']);
        if (
            $account === null || (int) $account['status'] !== UserModel::ACTIVE
            || (int) $account['session_version'] !== $state['version']
            || time() >= $state['expires'] || !self::passwordExpired($account)
        ) {
            self::clearAccess();

            return null;
        }

        return $account;
    }

    public static function clearAccess(): void
    {
        $session = session();
        $session->remove([self::KEY, self::RENEWAL_KEY]);
        $session->regenerate(true);
        service('security')->generateHash();
    }

    public static function start(array $account): void
    {
        $session = session();
        self::clearAccess();
        $session->set(self::KEY, [
            'id' => (int) $account['id'],
            'version' => (int) $account['session_version'],
            'password_expires_at' => self::passwordExpiry($account),
            'signed_in' => time(),
            'last_seen' => time(),
        ]);
    }

    public static function end(): void
    {
        $session = session();
        $session->remove([self::KEY, self::RENEWAL_KEY]);
        $session->destroy();
    }
}
