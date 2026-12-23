<?php

namespace App\Libraries;

use App\Models\ActivityModel;
use App\Models\ProjectModel;
use App\Models\TaskModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

class DatabaseBackup
{
    private const VERSION = 14;

    private const TABLES = [
        'ptms_users' => [
            'id',
            'name',
            'username',
            'email',
            'password_hash',
            'role',
            'status',
            'created_at',
            'updated_at',
            'last_password_reset',
            '2FA',
            'ip_address',
            'ip_created',
            'profile_photo',
            'profile_photo_mime',
        ],
        'ptms_projects' => ['id', 'owner_id', 'assignee_id', 'title', 'description', 'status', 'due_date', 'created_at', 'updated_at'],
        'ptms_tasks' => ['id', 'project_id', 'assignee_id', 'title', 'description', 'status', 'priority', 'due_date', 'created_at', 'updated_at'],
        'ptms_activity' => ['id', 'actor_id', 'action', 'subject_type', 'subject_id', 'description', 'created_at'],
        'ptms_task_updates' => ['id', 'project_id', 'task_id', 'author_id', 'message', 'status', 'created_at'],
        'ptms_documents' => ['id', 'project_id', 'task_id', 'original_name', 'stored_name', 'size_bytes', 'task_update_id'],
        'ptms_due_reminders' => ['delivery_key', 'user_id', 'sent_at'],
    ];

    public function create(): string
    {
        $directory = WRITEPATH . 'backups';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create the PTMS backup directory.');
        }
        $tables = Transaction::run(static function (BaseConnection $database): array {
            $tables = [];
            foreach (self::TABLES as $table => $fields) {
                if ($table === 'ptms_users') {
                    // Keep the photo field name used in existing backups.
                    $fields = array_diff($fields, ['profile_photo_mime']);
                    $fields[] = 'photo_format AS profile_photo_mime';
                }
                $key = $table === 'ptms_due_reminders' ? 'delivery_key' : 'id';
                $tables[$table] = $database->table($table)->select($fields)->orderBy($key)->get()->getResultArray();
            }
            foreach ($tables['ptms_users'] as &$user) {
                self::checkPasswordDate($user['last_password_reset']);
                if ($user['profile_photo'] !== null) {
                    $user['profile_photo'] = base64_encode($user['profile_photo']);
                }
            }
            unset($user);

            return $tables;
        });
        $json = json_encode(['version' => self::VERSION, 'created_at' => date(DATE_ATOM), 'tables' => $tables], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $path = $directory . '/ptms-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.json';
        $temporary = $path . '.tmp';

        $copies = [];
        try {
            $this->copyDocuments($tables['ptms_documents'], $path . '.files', false, $copies);
            if (file_put_contents($temporary, $json, LOCK_EX) !== strlen($json) || !rename($temporary, $path)) {
                throw new RuntimeException('Unable to write the PTMS backup.');
            }
        } finally {
            if (!is_file($path)) {
                foreach ($copies as $copy) {
                    unlink($copy);
                }
            }
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        return $path;
    }

    public function restore(string $filename): void
    {
        if (!preg_match('/\Aptms-\d{8}-\d{6}-[a-f0-9]{12}\.json\z/', $filename)) {
            throw new RuntimeException('Supply the backup filename from writable/backups.');
        }
        $path = WRITEPATH . 'backups/' . $filename;
        if (!is_file($path) || !is_readable($path) || is_link($path)) {
            throw new RuntimeException('Backup file is unavailable.');
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Unable to read the PTMS backup.');
        }
        $backup = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        $tables = $this->validate($backup);

        $copies = [];
        try {
            $this->copyDocuments($tables['ptms_documents'], $path . '.files', true, $copies);
            $previous = $this->restoreTables($tables);
        } catch (Throwable $error) {
            foreach ($copies as $copy) {
                unlink($copy);
            }
            throw $error;
        }
        foreach (array_diff($previous, array_column($tables['ptms_documents'], 'stored_name')) as $name) {
            SupportingDocuments::remove($name);
        }
    }

    // Keep large binaries beside the JSON so backups don't load every file into memory.
    private function copyDocuments(array $documents, string $directory, bool $restore, array &$copies): void
    {
        foreach ($documents as $document) {
            $live = SupportingDocuments::path($document['stored_name']);
            $backup = $directory . '/' . $document['stored_name'];
            [$source, $target] = $restore ? [$backup, $live] : [$live, $backup];
            if (is_link($directory) || is_link($source) || !is_file($source) || filesize($source) !== (int) $document['size_bytes']) {
                throw new RuntimeException('Supporting document unavailable.');
            }
            if (file_exists($target) || is_link($target)) {
                if ($restore && !is_link($target) && is_file($target) && hash_file('sha256', $source) === hash_file('sha256', $target)) {
                    continue;
                }
                throw new RuntimeException('Conflicting supporting document.');
            }
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true)) {
                throw new RuntimeException('Unable to create document directory.');
            }
            if (!copy($source, $target)) {
                throw new RuntimeException('Unable to copy a supporting document.');
            }
            $copies[] = $target;
            if (filesize($target) !== (int) $document['size_bytes']) {
                throw new RuntimeException('Incomplete supporting document copy.');
            }
        }
    }

    private function restoreTables(array $tables): array
    {
        return Transaction::run(static function (BaseConnection $database) use ($tables): array {
            $previous = $database->table('ptms_documents')->select('stored_name')->get()->getResultArray();
            foreach (array_reverse(array_keys(self::TABLES)) as $table) {
                if (!$database->table($table)->emptyTable()) {
                    throw new RuntimeException('Unable to clear a PTMS table during restoration.');
                }
            }
            if (!$database->table('ptms_rate_limits')->emptyTable()) {
                throw new RuntimeException('Unable to clear expired authentication state.');
            }
            $users = new UserModel($database);
            foreach ($tables as $table => $rows) {
                $photos = [];
                if ($table === 'ptms_users') {
                    foreach ($rows as &$row) {
                        $row['session_version'] = random_int(1, 2147483647);
                        if (isset($row['profile_photo'])) {
                            $photos[$row['id']] = [$row['profile_photo'], $row['profile_photo_mime']];
                        }
                        unset($row['profile_photo'], $row['profile_photo_mime']);
                    }
                    unset($row);
                }
                foreach (array_chunk($rows, 100) as $batch) {
                    if ($database->table($table)->insertBatch($batch) === false) {
                        throw new RuntimeException('Unable to restore a PTMS table.');
                    }
                }
                foreach ($photos as $id => [$photo, $mime]) {
                    if (!$users->saveProfilePhoto((int) $id, $photo, $mime)) {
                        throw new RuntimeException('Unable to restore a profile photo.');
                    }
                }
            }
            (new ActivityModel())->record(null, 'backup_restored', 'system', null, 'Restored the PTMS database');

            return array_column($previous, 'stored_name');
        });
    }

    private function validate(mixed $backup): array
    {
        if (
            !is_array($backup) || !in_array($backup['version'] ?? null, range(1, self::VERSION), true) || !is_array($backup['tables'] ?? null)
        ) {
            throw new RuntimeException('Unsupported PTMS backup format.');
        }

        $version = $backup['version'];
        $tables = $backup['tables'];
        if ($version < 11) {
            $tables['ptms_documents'] = [];
        }
        if ($version < 12 && array_key_last($tables) === 'ptms_documents') {
            // Preserve insertion order so parent updates are restored before their documents.
            $documents = array_pop($tables);
            $tables['ptms_task_updates'] = [];
            $tables['ptms_documents'] = $documents;
        }
        if ($version < 13) {
            $tables['ptms_due_reminders'] = [];
        }
        if (array_keys($tables) !== array_keys(self::TABLES)) {
            throw new RuntimeException('Unsupported PTMS backup tables.');
        }
        $usernames = [];
        $updates = [];
        $utc = new DateTimeZone('UTC');
        $applicationTimezone = new DateTimeZone(date_default_timezone_get());
        foreach (self::TABLES as $table => $fields) {
            $records = $tables[$table];
            if (!is_array($records) || !array_is_list($records)) {
                throw new RuntimeException('Invalid PTMS backup table.');
            }
            if ($version === 1 && $table === 'ptms_users') {
                $fields = array_values(array_diff($fields, ['username']));
            }
            if ($version < 4 && $table === 'ptms_users') {
                $fields = array_values(array_diff($fields, ['2FA', 'ip_address', 'ip_created']));
            }
            if ($version < 9 && $table === 'ptms_users') {
                $fields = array_values(array_diff($fields, ['profile_photo', 'profile_photo_mime']));
            }
            if ($version < 10 && $table === 'ptms_users') {
                $fields = array_values(array_diff($fields, ['status']));
            }
            if ($version < 14 && $table === 'ptms_users') {
                $fields = array_values(array_diff($fields, ['last_password_reset']));
            }
            $legacyProject = $version < 3 && $table === 'ptms_projects';
            if ($legacyProject) {
                $fields = array_values(array_diff($fields, ['assignee_id']));
            }
            $legacyTimestamps = $version < 6 ? ['created_at', 'updated_at'] : [];
            if ($version === 4 && $table === 'ptms_users') {
                $legacyTimestamps[] = 'ip_created';
            }
            foreach ($records as $index => $row) {
                if ($version < 12 && $table === 'ptms_documents' && is_array($row)) {
                    $row['task_update_id'] = null;
                    $tables[$table][$index] = $row;
                }
                if ($version < 8 && $table === 'ptms_users') {
                    unset($row['first_name'], $row['last_name']);
                    unset($tables[$table][$index]['first_name'], $tables[$table][$index]['last_name']);
                }
                $idField = $table === 'ptms_due_reminders' ? 'user_id' : 'id';
                if (
                    !is_array($row) || array_keys($row) !== $fields
                    || (!is_int($row[$idField]) && !is_string($row[$idField])) || !ctype_digit((string) $row[$idField])
                ) {
                    throw new RuntimeException('Invalid PTMS backup record.');
                }
                foreach ($row as $value) {
                    if ($value !== null && !is_int($value) && !is_string($value)) {
                        throw new RuntimeException('Invalid PTMS backup value.');
                    }
                }
                $valid = match ($table) {
                    'ptms_users' => isset(UserModel::ROLES[$row['role']]) && is_string($row['name']) && is_string($row['password_hash'])
                        && password_get_info($row['password_hash'])['algo'] !== null
                        && filter_var($row['email'], FILTER_VALIDATE_EMAIL) !== false
                        && ($version < 10 || in_array((string) $row['status'], ['0', '1'], true)),
                    'ptms_projects' => isset(ProjectModel::STATUSES[$row['status']]),
                    'ptms_tasks' => isset(TaskModel::STATUSES[$row['status']], TaskModel::PRIORITIES[$row['priority']]),
                    'ptms_due_reminders' => is_string($row['delivery_key']) && is_string($row['sent_at'])
                        && str_starts_with($row['delivery_key'], $row['user_id'] . ':')
                        && preg_match('/\A\d+:(Project|Task):\d+:\d{4}-\d{2}-\d{2}:(today|overdue)\z/', $row['delivery_key'])
                        && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $row['sent_at']),
                    'ptms_task_updates' => is_string($row['message']) && mb_strlen($row['message']) <= 2000
                        && ($row['status'] === null || isset(TaskModel::STATUSES[$row['status']]))
                        && ctype_digit((string) $row['project_id']) && ctype_digit((string) $row['task_id'])
                        && ($row['author_id'] === null || ctype_digit((string) $row['author_id'])),
                    'ptms_documents' => is_string($row['stored_name']) && is_string($row['original_name'])
                        && ($row['task_update_id'] === null || ($updates[$row['task_update_id']] ?? null)
                            === [(string) $row['project_id'], (string) $row['task_id']])
                        && preg_match('/\A[\pL\pM\pN.() _-]+\z/u', $row['original_name'])
                        && in_array(pathinfo($row['original_name'], PATHINFO_EXTENSION), SupportingDocuments::EXTENSIONS, true)
                        && (int) $row['size_bytes'] > 0 && (int) $row['size_bytes'] <= SupportingDocuments::MAX_BYTES,
                    default => true,
                };
                if (!$valid) {
                    throw new RuntimeException('Invalid PTMS backup record.');
                }
                if ($table === 'ptms_task_updates') {
                    $updates[$row['id']] = [(string) $row['project_id'], (string) $row['task_id']];
                }
                if ($table === 'ptms_users') {
                    $username = $version === 1 ? Username::available(Username::fromFullName($row['name']), $usernames) : $row['username'];
                    if (!is_string($username) || strlen($username) > Username::MAX_LENGTH
                        || !preg_match('/\A[a-z0-9]+\z/', $username) || isset($usernames[$username])) {
                        throw new RuntimeException('Invalid or duplicate username in PTMS backup.');
                    }
                    $usernames[$username] = true;
                    $tables[$table][$index]['username'] = $username;
                    if ($version < 4) {
                        $tables[$table][$index] += ['2FA' => 1, 'ip_address' => null, 'ip_created' => null];
                    }
                    if ($version >= 9) {
                        $tables[$table][$index]['profile_photo'] = $this->decodePhoto($row['profile_photo'], $row['profile_photo_mime']);
                    }
                }
                if ($legacyProject) {
                    $tables[$table][$index]['assignee_id'] = null;
                }
                foreach ($legacyTimestamps as $field) {
                    if (isset($row[$field])) {
                        $timestamp = new DateTimeImmutable($row[$field], $utc);
                        $tables[$table][$index][$field] = $timestamp->setTimezone($applicationTimezone)->format('Y-m-d H:i:s');
                    }
                }
            }
        }

        // Older backups store password changes in the activity log. Use the converted local timestamps.
        $lastChange = [];
        if ($version < 14) {
            foreach ($tables['ptms_activity'] as $event) {
                $id = $event['actor_id'];
                if (
                    $id !== null && (string) $id === (string) $event['subject_id']
                    && $event['subject_type'] === 'account'
                    && in_array($event['action'], [ActivityModel::PASSWORD_CHANGED, ActivityModel::PASSWORD_RESET], true)
                ) {
                    self::checkPasswordDate($event['created_at']);
                    $lastChange[$id] = max($lastChange[$id] ?? '', $event['created_at']);
                }
            }
        }
        foreach ($tables['ptms_users'] as &$user) {
            if ($version < 14) {
                $user['last_password_reset'] = $lastChange[$user['id']] ?? $user['created_at'];
            }
            self::checkPasswordDate($user['last_password_reset']);
        }
        unset($user);

        return $tables;
    }

    private static function checkPasswordDate(mixed $value): void
    {
        $date = is_string($value) && !str_contains($value, "\0")
            ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value)
            : false;
        if (!$date || $date->format('Y-m-d H:i:s') !== $value || $value < '1000-01-01 00:00:00') {
            throw new RuntimeException('Invalid password reset date in PTMS backup.');
        }
    }

    private function decodePhoto(mixed $encoded, mixed $mime): ?string
    {
        if ($encoded === null && $mime === null) {
            return null;
        }
        if (!is_string($encoded) || strlen($encoded) > 4 * intdiv(ProfilePhoto::MAX_BYTES + 2, 3)
            || !in_array($mime, ProfilePhoto::MIME_TYPES, true)) {
            throw new RuntimeException('Invalid profile photo in PTMS backup.');
        }
        $photo = base64_decode($encoded, true);
        if ($photo === false || ProfilePhoto::mimeType($photo) !== $mime) {
            throw new RuntimeException('Invalid profile photo in PTMS backup.');
        }

        return $photo;
    }
}
