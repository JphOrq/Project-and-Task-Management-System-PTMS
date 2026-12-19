<?php

namespace App\Commands;

use App\Libraries\DatabaseBackup;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

class Backup extends BaseCommand
{
    protected $group = 'PTMS';
    protected $name = 'ptms:backup';
    protected $description = 'Write a private backup of PTMS accounts, projects, tasks, task updates, documents, and activity.';

    public function run(array $params): int
    {
        try {
            $path = (new DatabaseBackup())->create();
            CLI::write('Backup created at ' . $path, 'green');
            if (is_dir($path . '.files')) {
                CLI::write('Keep the matching .files folder beside the JSON backup.');
            }

            return EXIT_SUCCESS;
        } catch (Throwable) {
            CLI::error('PTMS backup failed. Check the database connection and writable directory permissions.');

            return EXIT_ERROR;
        }
    }
}
