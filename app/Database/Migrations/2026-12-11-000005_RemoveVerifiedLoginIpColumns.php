<?php

namespace App\Database\Migrations;

use App\Libraries\Transaction;
use App\Models\ActivityModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

class RemoveVerifiedLoginIpColumns extends Migration
{
    private const COLUMNS = [
        'otp_verified_ip' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
        'otp_verified_on' => ['type' => 'DATE', 'null' => true],
    ];

    public function up(): void
    {
        $columns = array_intersect(array_keys(self::COLUMNS), $this->db->getFieldNames('ptms_users'));
        if (count($columns) === count(self::COLUMNS)) {
            $this->preserveVerifiedSignIns();
        }
        if ($columns !== [] && !$this->forge->dropColumn('ptms_users', $columns)) {
            throw new RuntimeException('Unable to remove the verified sign-in IP columns.');
        }
    }

    public function down(): void
    {
        $columns = array_diff_key(self::COLUMNS, array_flip($this->db->getFieldNames('ptms_users')));
        if ($columns !== [] && !$this->forge->addColumn('ptms_users', $columns)) {
            throw new RuntimeException('Unable to recreate the verified sign-in IP columns.');
        }
    }

    private function preserveVerifiedSignIns(): void
    {
        $day = date('Y-m-d');
        Transaction::run(static function (BaseConnection $database) use ($day): bool {
            $accounts = $database->table('ptms_users')->select('id')->where('otp_verified_on', $day)->get()->getResultArray();
            $users = new UserModel($database);
            $activity = new ActivityModel($database);

            foreach ($accounts as $row) {
                $id = (int) $row['id'];
                $account = $users->forLoginUpdate($id);
                if ($account === null || (string) $account['2FA'] === '0' || $account['otp_verified_on'] !== $day
                    || $account['otp_verified_ip'] === null || $account['otp_verified_ip'] !== UserModel::latestLoginIp($account)) {
                    continue;
                }
                $last = $activity->latestLoginEvent($id);
                if (($last['action'] ?? null) === ActivityModel::SIGNED_IN && substr($last['created_at'], 0, 10) === $day
                    && !$activity->update($last['id'], ['action' => ActivityModel::VERIFIED_SIGN_IN])) {
                    return false;
                }
            }

            return true;
        }, $this->db);
    }
}
