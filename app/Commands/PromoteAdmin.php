<?php

namespace App\Commands;

use App\Libraries\Transaction;
use App\Models\ActivityModel;
use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;

class PromoteAdmin extends BaseCommand
{
    protected $group = 'PTMS';
    protected $name = 'ptms:admin';
    protected $description = 'Grant administrator access to an existing PTMS account.';
    protected $usage = 'ptms:admin <email>';

    public function run(array $params): int
    {
        $email = mb_strtolower(trim($params[0] ?? ''));
        $users = new UserModel();
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) ? $users->byEmail($email) : null;
        if ($user === null) {
            CLI::error('Register the PTMS account first, then supply its email address.');

            return EXIT_ERROR;
        }

        Transaction::run(static function () use ($users, $user): void {
            if ($user['role'] === 'admin') {
                return;
            }
            if (!$users->update($user['id'], ['role' => 'admin'])) {
                throw new RuntimeException('Unable to grant administrator access.');
            }
            (new ActivityModel())->record(null, 'role_changed', 'account', (int) $user['id'], 'Granted administrator access to ' . $user['name']);
        });
        CLI::write('Administrator access granted.', 'green');

        return EXIT_SUCCESS;
    }
}
