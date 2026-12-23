<?php

use App\Libraries\DueReminders;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class TodayReminderAccessTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const PAGE = 'admin/reminders/today';

    protected function tearDown(): void
    {
        db_connect()->close();
        parent::tearDown();
    }

    private function signInAs(string $role): void
    {
        $db = db_connect();
        self::assertSame(':memory:', $db->getDatabase());
        $users = $db->prefixTable('ptms_users');
        $db->query("CREATE TABLE {$users} (id INTEGER PRIMARY KEY, name, username, email, role, status, session_version,
            password_hash, reset_hash, reset_expires_at, created_at, updated_at, last_password_reset DATETIME, \"2FA\", ip_address, ip_created,
            generated_otp, otp_expires, photo_format)");
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_activity') . ' (id INTEGER PRIMARY KEY, actor_id, action, subject_type, subject_id, description, created_at)');
        $db->table('ptms_users')->insert([
            'id' => 1,
            'name' => 'Alex',
            'username' => 'alex01',
            'email' => 'shared@example.test',
            'role' => $role,
            'status' => 1,
            'session_version' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'last_password_reset' => date('Y-m-d H:i:s'),
        ]);
        $this->withSession([
            'ptms_account' => [
                'id' => 1,
                'version' => 1,
                'signed_in' => time(),
                'last_seen' => time(),
            ]
        ]);
    }

    public function testGuestCannotSeeThePage(): void
    {
        $this->get(self::PAGE)->assertRedirectTo(site_url('login'));
    }

    public function testMemberCannotSeeOrSendReminders(): void
    {
        $this->signInAs('member');
        $this->get(self::PAGE)->assertStatus(403);
        $this->post(self::PAGE . '/1', [csrf_token() => csrf_hash()])->assertStatus(403);
    }

    public function testAdminCanPreviewWithoutWritingHistory(): void
    {
        $this->signInAs('admin');
        $db = db_connect();
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_projects') . ' (id, title, status, due_date, owner_id, assignee_id)');
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_tasks') . ' (id, title, status, priority, due_date, project_id, assignee_id)');
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_due_reminders') . ' (delivery_key, user_id, sent_at)');
        $db->resetDataCache();
        $db->table('ptms_projects')->insert([
            'id' => 1,
            'title' => 'Launch review',
            'status' => 'active',
            'due_date' => DueReminders::today(),
            'owner_id' => 1,
        ]);
        $result = $this->get(self::PAGE);
        $result->assertStatus(200);
        $result->assertSee('Launch review');
        $result->assertSee('Send reminder');
        self::assertStringContainsString('name="confirm" value="yes" required', $result->getBody());
        self::assertStringContainsString('name="version"', $result->getBody());
        self::assertStringContainsString('name="' . csrf_token() . '"', $result->getBody());
        self::assertSame(0, $db->table('ptms_due_reminders')->countAll());
    }
}
