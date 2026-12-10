<?php

namespace App\Commands;

use App\Libraries\DatabaseBackup;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

class Restore extends BaseCommand
{
    protected $group = 'PTMS';
    protected $name = 'ptms:restore';
    protected $description = 'Replace PTMS data with a private backup.';
    protected $usage = 'ptms:restore <backup-file> --confirm';
    protected $options = ['--confirm' => 'Confirm replacement of data in the configured database.'];

    public function run(array $params): int
    {
        if (!isset($params[0]) || (CLI::getOption('confirm') === null && !array_key_exists('confirm', $params))) {
            CLI::error('Usage: php spark ptms:restore <backup-file> --confirm');

            return EXIT_ERROR;
        }

        try {
            (new DatabaseBackup())->restore($params[0]);
            CLI::write('PTMS database restored. Existing sessions and reset codes have expired.', 'green');

            return EXIT_SUCCESS;
        } catch (Throwable) {
            CLI::error('Restore failed. Check that the selected backup is valid and the target database has been migrated.');

            return EXIT_ERROR;
        }
    }
}
