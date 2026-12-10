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
    protected $description = 'Write a private backup of PTMS accounts, projects, tasks, and activity.';

    public function run(array $params): int
    {
        try {
            CLI::write('Backup created at ' . (new DatabaseBackup())->create(), 'green');

            return EXIT_SUCCESS;
        } catch (Throwable) {
            CLI::error('PTMS backup failed. Check the database connection and writable directory permissions.');

            return EXIT_ERROR;
        }
    }
}
