<?php

namespace App\Commands;

use App\Libraries\DueReminders;
use App\Libraries\Notifications;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class SendDueReminders extends BaseCommand
{
    protected $group = 'PTMS';
    protected $name = 'ptms:reminders';
    protected $description = 'Email active PTMS users about project and task deadlines.';
    protected $usage = 'ptms:reminders [--dry-run]';
    protected $options = ['--dry-run' => 'Count pending reminders without sending or marking them as sent.'];

    public function run(array $params): int
    {
        if (array_diff(array_keys($params), ['dry-run', 'no-header']) !== []) {
            CLI::error('Usage: php spark ptms:reminders [--dry-run]');

            return EXIT_ERROR;
        }
        $dryRun = array_key_exists('dry-run', $params);
        $today = (new DateTimeImmutable('now', new DateTimeZone(config('App')->appTimezone)))->format('Y-m-d');
        try {
            $db = db_connect();
            if (!$db->tableExists('ptms_due_reminders')) {
                CLI::error('The reminder table is missing. Apply the PTMS database migrations first.');

                return EXIT_ERROR;
            }
            // A database lock serializes overlapping runs, even from different hosts.
            $lock = 'ptms-reminders-' . substr(hash('sha256', $db->getDatabase()), 0, 32);
            if ((int) $db->query('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->getRow()->acquired !== 1) {
                CLI::error('Another PTMS reminder job is running.');

                return EXIT_ERROR;
            }
            try {
                $counts = (new DueReminders($db, new Notifications()))->run($today, $dryRun);
            } finally {
                $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        } catch (Throwable $error) {
            log_message('error', 'PTMS reminder job failed ({type}).', ['type' => $error::class]);
            CLI::error('Unable to process reminders. Check database access, migrations and PTMS logs.');

            return EXIT_ERROR;
        }

        $action = $dryRun ? 'would send' : 'sent';
        CLI::write("{$today} — {$counts['items']} pending items, {$action} {$counts['emails']} emails, {$counts['failed']} failed.");
        if ($counts['failed'] > 0) {
            CLI::error('Check mail delivery settings. Unsent reminders can be retried.');

            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }
}
