<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

class Transaction
{
    public static function run(callable $work, ?BaseConnection $database = null): mixed
    {
        $database ??= db_connect();
        if (!$database->transBegin()) {
            throw new RuntimeException('Unable to start database transaction.');
        }

        try {
            $result = $work($database);
            if ($result === false || !$database->transStatus() || !$database->transCommit()) {
                throw new RuntimeException('Unable to save database changes.');
            }

            return $result;
        } catch (Throwable $exception) {
            $database->transRollback();
            throw $exception;
        } finally {
            $database->resetTransStatus();
        }
    }
}
