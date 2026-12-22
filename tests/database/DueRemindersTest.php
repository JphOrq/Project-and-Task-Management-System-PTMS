<?php

use App\Libraries\DueReminders;
use App\Libraries\Notifications;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use PHPUnit\Framework\TestCase;

final class DueRemindersTest extends TestCase
{
    private BaseConnection $db;
    private ReminderMailRecorder $mail;

    protected function setUp(): void
    {
        $this->db = Database::connect(['DBDriver' => 'SQLite3', 'database' => ':memory:'], false);
        $this->db->query('CREATE TABLE ptms_users (id INTEGER PRIMARY KEY, name TEXT, username TEXT, email TEXT, status INTEGER)');
        $this->db->query('CREATE TABLE ptms_projects (
            id INTEGER PRIMARY KEY, title TEXT, owner_id INTEGER, assignee_id INTEGER, status TEXT, due_date DATE
        )');
        $this->db->query('CREATE TABLE ptms_tasks (
            id INTEGER PRIMARY KEY, project_id INTEGER, title TEXT, assignee_id INTEGER, status TEXT, priority TEXT, due_date DATE
        )');
        $this->db->query('CREATE TABLE ptms_due_reminders (
            delivery_key VARCHAR(100) PRIMARY KEY, user_id INTEGER, sent_at DATETIME
        )');
        $this->db->query("INSERT INTO ptms_users VALUES
            (1, 'Owner', 'alex01', 'owner@example.test', 1),
            (2, 'Member', 'alex02', 'member@example.test', 1),
            (3, 'Inactive', 'alex03', 'inactive@example.test', 0)");
        $this->mail = new ReminderMailRecorder();
    }

    protected function tearDown(): void
    {
        $this->db->close();
    }

    public function testGroupsByAssigneeAndFallsBackToActiveOwner(): void
    {
        $this->db->query("INSERT INTO ptms_projects VALUES
            (1, 'Research & Design', 1, 2, 'active', '2026-12-19'),
            (2, 'Launch', 1, 3, 'planned', '2026-12-19')");
        $this->db->query("INSERT INTO ptms_tasks VALUES
            (1, 1, 'Draft', 2, 'todo', 'high', '2026-12-19'),
            (2, 1, 'Review', NULL, 'in_progress', 'normal', '2026-12-19'),
            (3, 1, 'Publish', 3, 'todo', 'low', '2026-12-19')");

        $this->assertRun(2, 5);
        self::assertCount(2, $this->mail->messages);
        $messages = array_column($this->mail->messages, null, 'recipient');
        $member = $messages['member@example.test'];
        $owner = $messages['owner@example.test'];
        self::assertStringContainsString('Research &amp; Design', $member['htmlMessage']);
        self::assertStringContainsString('Research & Design', $member['plainMessage']);
        self::assertStringContainsString('tasks/1', $member['htmlMessage']);
        self::assertStringNotContainsString('tasks/2', $member['htmlMessage']);
        self::assertStringContainsString('projects/2', $owner['htmlMessage']);
        self::assertStringContainsString('alex01', $owner['subject']);
        self::assertStringNotContainsString('alex03', $owner['plainMessage']);
        self::assertStringContainsString('tasks/2', $owner['htmlMessage']);
        self::assertStringContainsString('tasks/3', $owner['htmlMessage']);
        self::assertStringNotContainsString('tasks/1', $owner['htmlMessage']);
    }

    public function testSkipsInactiveRecipientsAndClosedUndatedOrFutureWork(): void
    {
        $this->db->query("INSERT INTO ptms_projects VALUES
            (1, 'Future', 1, NULL, 'active', '2026-12-20'),
            (2, 'Complete', 1, NULL, 'completed', '2026-12-19'),
            (3, 'Archive', 1, 2, 'archived', '2026-12-19'),
            (4, 'No date', 1, 2, 'planned', NULL),
            (5, 'No active owner', 3, NULL, 'active', '2026-12-19')");
        $this->db->query("INSERT INTO ptms_tasks VALUES
            (1, 1, 'Finished', 2, 'done', 'high', '2026-12-19'),
            (2, 2, 'Closed parent', 2, 'todo', 'low', '2026-12-19'),
            (3, 3, 'Archived parent', 2, 'todo', 'normal', '2026-12-19'),
            (4, 1, 'Future', 2, 'todo', 'normal', '2026-12-20'),
            (5, 1, 'Undated', 2, 'todo', 'normal', NULL),
            (6, 1, 'Reviewed', 2, 'closed', 'high', '2026-12-19')");

        self::assertSame([], (new DueReminders($this->db, $this->mail))->pendingToday('2026-12-19'));
        $this->assertRun(0, 0);
        self::assertSame([], $this->mail->messages);
    }

    public function testManualSendIncludesOnlyTheSelectedAccountsWorkDueToday(): void
    {
        $day = '2026-12-19';
        $this->db->query("INSERT INTO ptms_projects VALUES
            (1, 'Launch', 1, 3, 'active', '2026-12-19'),
            (2, 'Earlier project', 1, NULL, 'active', '2026-12-18')");
        $this->db->query("INSERT INTO ptms_tasks VALUES
            (1, 1, 'Review', NULL, 'todo', 'normal', '2026-12-19'),
            (2, 1, 'Publish', 2, 'in_progress', 'high', '2026-12-19'),
            (3, 1, 'Earlier task', 1, 'todo', 'low', '2026-12-18')");
        $service = new DueReminders($this->db, $this->mail);
        $groups = $service->pendingToday($day);

        self::assertSame([], $this->mail->messages);
        self::assertCount(2, $groups);
        self::assertSame('alex01', $groups[1]['user']['username']);
        self::assertEqualsCanonicalizing(['Launch', 'Review'], array_column($groups[1]['items'], 'title'));
        self::assertSame(['Publish'], array_column($groups[2]['items'], 'title'));
        self::assertSame('changed', $service->sendToday($day, 2, $groups[1]['version']));
        self::assertSame('sent', $service->sendToday($day, 1, $groups[1]['version']));
        self::assertSame('changed', $service->sendToday($day, 1, $groups[1]['version']));
        self::assertCount(1, $this->mail->messages);
        self::assertSame('owner@example.test', $this->mail->messages[0]['recipient']);
        self::assertStringNotContainsString('Earlier', $this->mail->messages[0]['plainMessage']);
        self::assertStringNotContainsString('Publish', $this->mail->messages[0]['plainMessage']);
        self::assertSame([2], array_keys($service->pendingToday($day)));
        $records = $service->recordedToday($day);
        self::assertCount(1, $records);
        self::assertSame('alex01', $records[0]['username']);
        self::assertSame('Owner', $records[0]['name']);
        self::assertSame(2, (int) $records[0]['item_count']);
        self::assertNotEmpty($records[0]['last_sent']);

        // The scheduled run still sends overdue work and the other account's reminder.
        $this->assertRun(2, 3);
        self::assertSame([], $service->pendingToday($day));
        self::assertSame('changed', $service->sendToday($day, 2, $groups[2]['version']));
        self::assertCount(3, $this->mail->messages);
        $counts = array_column($service->recordedToday($day), 'item_count', 'username');
        self::assertSame(2, (int) $counts['alex01']);
        self::assertSame(1, (int) $counts['alex02']);
        self::assertSame([], $service->recordedToday('2026-12-18'));
        self::assertSame([], $service->recordedToday('2026-12-20'));
    }

    public function testManualSendRejectsChangedAddressOrWorkSincePreview(): void
    {
        $day = '2026-12-19';
        $this->db->query("INSERT INTO ptms_projects VALUES (1, 'Launch', 1, 2, 'active', '2026-12-19')");
        $service = new DueReminders($this->db, $this->mail);
        $version = $service->pendingToday($day)[2]['version'];
        $this->db->query("UPDATE ptms_users SET email = 'new@example.test' WHERE id = 2");
        self::assertSame('changed', $service->sendToday($day, 2, $version));

        $version = $service->pendingToday($day)[2]['version'];
        $this->db->query("INSERT INTO ptms_tasks VALUES (1, 1, 'Review', 2, 'todo', 'high', '2026-12-19')");
        self::assertSame('changed', $service->sendToday($day, 2, $version));

        $version = $service->pendingToday($day)[2]['version'];
        $this->db->query("UPDATE ptms_projects SET status = 'completed' WHERE id = 1");
        self::assertSame('changed', $service->sendToday($day, 2, $version));
        self::assertSame([], $this->mail->messages);
        self::assertSame(0, $this->db->table('ptms_due_reminders')->countAll());
    }

    public function testFailedManualReminderCanBeRetried(): void
    {
        $day = '2026-12-19';
        $this->db->query("INSERT INTO ptms_projects VALUES (1, 'Report', 1, NULL, 'planned', '2026-12-19')");
        $service = new DueReminders($this->db, $this->mail);
        $version = $service->pendingToday($day)[1]['version'];
        $this->mail->failFor = 'owner@example.test';
        self::assertSame('failed', $service->sendToday($day, 1, $version));
        self::assertSame(0, $this->db->table('ptms_due_reminders')->countAll());

        $this->mail->failFor = null;
        self::assertSame('sent', $service->sendToday($day, 1, $service->pendingToday($day)[1]['version']));
        $this->assertRun(0, 0);
        self::assertCount(2, $this->mail->messages);
    }

    public function testDryRunAndFirstOverdueReminderNeverDuplicateSentItems(): void
    {
        $this->db->query("INSERT INTO ptms_projects VALUES (1, 'Release', 1, NULL, 'active', '2026-12-19')");

        $preview = (new DueReminders($this->db, $this->mail))->run('2026-12-19', true);
        self::assertSame(1, $preview['emails']);
        self::assertSame(1, $preview['items']);
        self::assertSame([], $this->mail->messages);
        self::assertSame(0, $this->db->table('ptms_due_reminders')->countAll());

        $this->assertRun(1, 1);
        $this->assertRun(0, 0);
        $this->assertRun(1, 1, '2026-12-20');
        $this->assertRun(0, 0, '2026-12-21');
        self::assertCount(2, $this->mail->messages);
        self::assertStringContainsString('Due today', $this->mail->messages[0]['htmlMessage']);
        self::assertStringContainsString('Overdue', $this->mail->messages[1]['htmlMessage']);
    }

    public function testRetriesOnlyTheFailedRecipient(): void
    {
        $this->db->query("INSERT INTO ptms_projects VALUES
            (1, 'Report', 1, NULL, 'active', '2026-12-19'),
            (2, 'Meeting', 1, 2, 'active', '2026-12-19')");
        $this->mail->failFor = 'member@example.test';
        $this->assertRun(1, 2, failed: 1);

        $this->mail->failFor = null;
        $this->assertRun(1, 1);
        $this->assertRun(0, 0);
        self::assertCount(3, $this->mail->messages);
        self::assertSame('member@example.test', $this->mail->messages[2]['recipient']);
    }

    public function testSharedMailboxKeepsAccountsSeparateAfterChanges(): void
    {
        $this->db->query("UPDATE ptms_users SET name = 'Alex Lee', email = 'shared@example.test' WHERE id IN (1, 2)");
        $this->db->query("INSERT INTO ptms_projects VALUES (1, 'Launch', 1, NULL, 'active', '2026-12-19')");
        $this->db->query("INSERT INTO ptms_tasks VALUES (1, 1, 'Checklist', 2, 'todo', 'high', '2026-12-19')");

        $this->assertRun(2, 2);
        $this->assertRun(0, 0);
        self::assertCount(2, $this->mail->messages);
        $expected = [
            ['alex01', 'projects/1', 'alex02', 'tasks/1'],
            ['alex02', 'tasks/1', 'alex01', 'projects/1'],
        ];
        foreach ($expected as [$username, $link, $other, $otherLink]) {
            $matches = array_filter($this->mail->messages, static fn(array $mail) => str_contains($mail['subject'], $username));
            self::assertCount(1, $matches);
            $mail = reset($matches);
            self::assertSame('shared@example.test', $mail['recipient']);
            self::assertStringNotContainsString($other, $mail['subject']);
            foreach ([$mail['htmlMessage'], $mail['plainMessage']] as $body) {
                self::assertStringContainsString('Alex Lee', $body);
                self::assertStringContainsString($username, $body);
                self::assertStringNotContainsString($other, $body);
                self::assertStringContainsString($link, $body);
                self::assertStringNotContainsString($otherLink, $body);
            }
        }

        $this->db->query('UPDATE ptms_tasks SET assignee_id = 1 WHERE id = 1');
        $this->assertRun(1, 1);
        self::assertStringContainsString('alex01', end($this->mail->messages)['subject']);
        $this->db->query("UPDATE ptms_projects SET due_date = '2026-12-20' WHERE id = 1");
        $this->assertRun(0, 0);
        $this->assertRun(1, 2, '2026-12-20');
        self::assertStringContainsString('1 overdue, 1 due today', end($this->mail->messages)['plainMessage']);
        $this->assertRun(0, 0, '2026-12-20');
    }

    public function testTaskAssignmentAndCompletionIdentifyDifferentAccountsInOneInbox(): void
    {
        $this->db->query("UPDATE ptms_users SET email = 'shared@example.test' WHERE id IN (1, 2)");
        $users = new UserModel($this->db);
        $task = ['id' => 7, 'title' => 'Review', 'status' => 'todo', 'priority' => 'normal', 'due_date' => null];
        $this->mail->sendTaskAssignment($users->managementRecord(2), 'Owner', 'Launch', $task);
        $this->mail->sendTaskCompletion($users->managementRecord(1), $task);

        [$assignment, $completion] = $this->mail->messages;
        self::assertSame('shared@example.test', $assignment['recipient']);
        self::assertSame('shared@example.test', $completion['recipient']);
        foreach (['subject', 'plainMessage', 'htmlMessage'] as $part) {
            self::assertStringContainsString('alex02', $assignment[$part]);
            self::assertStringNotContainsString('alex01', $assignment[$part]);
            self::assertStringContainsString('alex01', $completion[$part]);
            self::assertStringNotContainsString('alex02', $completion[$part]);
        }
    }

    public function testCompletionEmailShowsWhoMarkedTheTaskDoneAndLinksToTheTask(): void
    {
        $owner = (new UserModel($this->db))->managementRecord(1);
        $task = [
            'id' => 8,
            'title' => 'Review <draft> & notes',
            'project_title' => 'Research & Design',
            'status' => 'in_progress',
            'assignee_name' => 'Assignee',
        ];
        $this->mail->sendTaskCompletion($owner, $task, 'Alex & Sam');

        self::assertCount(1, $this->mail->messages);
        $mail = $this->mail->messages[0];
        self::assertSame('PTMS [alex01] - Task completed', $mail['subject']);
        self::assertSame('owner@example.test', $mail['recipient']);
        self::assertStringContainsString('Review &lt;draft&gt; &amp; notes', $mail['htmlMessage']);
        self::assertStringContainsString('Research &amp; Design', $mail['htmlMessage']);
        self::assertStringContainsString('Alex &amp; Sam', $mail['htmlMessage']);
        self::assertStringNotContainsString('<draft>', $mail['htmlMessage']);
        self::assertStringContainsString('href="' . esc(site_url('tasks/8')) . '"', $mail['htmlMessage']);
        self::assertMatchesRegularExpression('/Review\s+task/', $mail['htmlMessage']);
        self::assertStringContainsString($task['title'], $mail['plainMessage']);
        self::assertStringContainsString($task['project_title'], $mail['plainMessage']);
        self::assertStringContainsString('Alex & Sam', $mail['plainMessage']);
        self::assertStringContainsString(site_url('tasks/8'), $mail['plainMessage']);
        foreach (['plainMessage', 'htmlMessage'] as $part) {
            self::assertStringNotContainsString('In progress', $mail[$part]);
            self::assertStringNotContainsString('Assignee', $mail[$part]);
        }
    }

    private function assertRun(int $emails, int $items, string $day = '2026-12-19', int $failed = 0): void
    {
        $result = (new DueReminders($this->db, $this->mail))->run($day, false);
        self::assertSame($emails, $result['emails']);
        self::assertSame($items, $result['items']);
        self::assertSame($failed, $result['failed']);
    }
}

final class ReminderMailRecorder extends Notifications
{
    public array $messages = [];
    public ?string $failFor = null;

    public function send(string $recipient, string $subject, string $message): bool
    {
        return $this->sendHtml($recipient, $subject, '', $message);
    }

    public function sendHtml(string $recipient, string $subject, string $htmlMessage, string $plainMessage = ''): bool
    {
        $this->messages[] = compact('recipient', 'subject', 'htmlMessage', 'plainMessage');

        return $recipient !== $this->failFor;
    }
}
