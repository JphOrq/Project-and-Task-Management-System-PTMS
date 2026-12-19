<?php

namespace App\Libraries;

use App\Models\UserModel;

class AccountSession
{
    private const IDLE_LIMIT = 1800;
    private const MAX_AGE = 43200;
    private const KEY = 'ptms_account';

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

        if ($touch) {
            $state['last_seen'] = $now;
            $session->set(self::KEY, $state);
        }

        return $account;
    }

    public static function start(array $account): void
    {
        $session = session();
        $session->regenerate(true);
        $session->set(self::KEY, [
            'id' => (int) $account['id'],
            'version' => (int) $account['session_version'],
            'signed_in' => time(),
            'last_seen' => time(),
        ]);
        service('security')->generateHash();
    }

    public static function end(): void
    {
        $session = session();
        $session->remove(self::KEY);
        $session->destroy();
    }
}
