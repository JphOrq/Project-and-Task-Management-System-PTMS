<?php

use App\Libraries\Deadline;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

final class OverdueAccessTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $db = db_connect();
        self::assertSame(':memory:', $db->getDatabase());
        $users = $db->prefixTable('ptms_users');
        $projects = $db->prefixTable('ptms_projects');
        $tasks = $db->prefixTable('ptms_tasks');
        $db->query("CREATE TABLE {$users} (id INTEGER PRIMARY KEY, name, username, email, role, status, session_version,
            password_hash, reset_hash, reset_expires_at, created_at DEFAULT CURRENT_TIMESTAMP, updated_at,
            last_password_reset DATETIME DEFAULT CURRENT_TIMESTAMP, \"2FA\", ip_address, ip_created,
            generated_otp, otp_expires, photo_format)");
        $db->query("INSERT INTO {$users} (id, name, role, status, session_version) VALUES
            (1, 'Owner', 'member', 1, 1), (2, 'Assignee', 'member', 1, 1), (3, 'Admin', 'admin', 1, 1)");
        $db->query("CREATE TABLE {$projects} (id INTEGER PRIMARY KEY, title, owner_id INTEGER, assignee_id INTEGER,
            description DEFAULT '', status DEFAULT 'active', due_date, created_at DEFAULT CURRENT_TIMESTAMP, updated_at DEFAULT CURRENT_TIMESTAMP)");
        $db->query("CREATE TABLE {$tasks} (id INTEGER PRIMARY KEY, title, project_id INTEGER, assignee_id INTEGER,
            description DEFAULT '', status DEFAULT 'todo', priority DEFAULT 'normal', due_date,
            created_at DEFAULT CURRENT_TIMESTAMP, updated_at DEFAULT CURRENT_TIMESTAMP)");
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_task_updates') . ' (id INTEGER PRIMARY KEY, project_id, task_id, author_id, message, status, created_at)');
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_activity') . ' (id INTEGER PRIMARY KEY, actor_id, action, subject_type, subject_id, description, created_at)');
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_documents') . ' (id, project_id, task_id, task_update_id, original_name, size_bytes)');
        $today = Deadline::today();
        $past = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
        $db->query("INSERT INTO {$projects} (id, title, owner_id, due_date) VALUES
            (1, 'Current project', 1, ?), (2, 'Late project', 1, ?)", [$today, $past]);
        $db->query("INSERT INTO {$tasks} (id, title, project_id, assignee_id, due_date) VALUES
            (1, 'Late task', 1, 2, ?), (2, 'Current task', 2, 2, ?)", [$past, $today]);
        $db->resetDataCache();
    }

    protected function tearDown(): void
    {
        db_connect()->close();
        parent::tearDown();
    }

    private function signIn(int $id): void
    {
        $this->withSession([
            'ptms_account' => [
                'id' => $id,
                'version' => 1,
                'signed_in' => time(),
                'last_seen' => time(),
            ]
        ]);
    }

    private function assertLocked(TestResponse $response, string $detail): void
    {
        $response->assertRedirectTo(site_url($detail));
        $response->assertSessionHas('error');
    }

    private function assertUploadLocked(): void
    {
        // Access must be checked before validating or storing an upload.
        service('superglobals')->setFilesArray([
            'documents' => [
                'name' => ['notes.pdf'],
                'tmp_name' => [''],
                'size' => [0],
                'type' => ['application/pdf'],
                'error' => [UPLOAD_ERR_PARTIAL],
            ],
        ]);
        try {
            $this->post('tasks/1/status', [csrf_token() => csrf_hash()])->assertStatus(403);
        } finally {
            service('superglobals')->setFilesArray([]);
        }
    }

    public function testOnlyAnAdminCanCloseADoneTaskInTheConversation(): void
    {
        // The member owns the project, so marking the task done sends no email.
        $this->signIn(1);
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
        $this->post('tasks/2/status', [csrf_token() => csrf_hash(), 'status' => 'done'])
            ->assertJSONFragment(['status' => 'done', 'locked' => false, 'canClose' => false]);
        foreach ([1, 2] as $id) {
            $this->signIn($id);
            self::assertFalse($this->get('tasks/2')->seeXPath('//select[@name="status"]/option[@value="closed"]'));
            $this->post('tasks/2/status', [csrf_token() => csrf_hash(), 'status' => 'closed'])->assertStatus(403);
        }

        $this->signIn(3);
        self::assertTrue($this->get('tasks/2')->seeXPath('//select[@name="status"]/option[@value="closed"]'));
        $this->get('tasks/2/updates')->assertJSONFragment(['canClose' => true]);
        $this->post('tasks/2/status', [csrf_token() => csrf_hash(), 'status' => 'closed'])
            ->assertJSONFragment(['status' => 'closed', 'locked' => true, 'canClose' => false]);
        $updates = db_connect()->table('ptms_task_updates')->orderBy('id')->get()->getResultArray();
        self::assertSame(['done', 'closed'], array_column($updates, 'status'));
    }

    public function testNoOneCanSkipDoneOrCreateAClosedTask(): void
    {
        $this->signIn(3);
        $fields = ['title' => 'Changed', 'status' => 'closed', 'priority' => 'normal'];
        foreach (['projects/1/tasks', 'tasks/2/update'] as $path) {
            $response = $this->post($path, [csrf_token() => csrf_hash(), 'original_status' => 'done'] + $fields);
            self::assertContains($response->response()->getStatusCode(), [403, 422]);
        }
        self::assertFalse($this->get('tasks/2')->seeXPath('//select[@name="status"]/option[@value="closed"]'));
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('tasks/2/status', [csrf_token() => csrf_hash(), 'status' => 'closed'])->assertStatus(422);
        self::assertSame(2, db_connect()->table('ptms_tasks')->where('status', 'todo')->countAllResults());
        self::assertSame(2, db_connect()->table('ptms_tasks')->countAllResults());
        self::assertSame(0, db_connect()->table('ptms_task_updates')->countAllResults());
    }

    public function testAdminCanCloseFromEditAndDashboardCountsBothTasksAsDone(): void
    {
        db_connect()->table('ptms_tasks')->update(['status' => 'done']);
        $fields = ['title' => 'Current task', 'status' => 'closed', 'priority' => 'normal', 'assignee_id' => '2'];
        $option = '//select[@data-edit-status]/option[@value="closed"]';
        $this->signIn(1);
        self::assertFalse($this->get('tasks/2/edit')->seeXPath($option));
        foreach (['done', 'closed'] as $original) {
            $response = $this->post('tasks/2/update', [csrf_token() => csrf_hash(), 'original_status' => $original] + $fields);
            self::assertContains($response->response()->getStatusCode(), [403, 422]);
        }

        $this->signIn(3);
        self::assertTrue($this->get('tasks/2/edit')->seeXPath($option));
        $this->post('tasks/2/update', [csrf_token() => csrf_hash(), 'original_status' => 'done'] + $fields)
            ->assertRedirectTo(site_url('tasks/2'));
        $this->get('tasks/2/updates')->assertJSONFragment(['status' => 'closed', 'locked' => true]);
        $dashboard = $this->get('dashboard');
        self::assertTrue($dashboard->seeXPath('//label[starts-with(normalize-space(.), "Done")]/progress[@value="2" and @max="2"]'));
        self::assertFalse($dashboard->seeXPath('//label[starts-with(normalize-space(.), "Closed")]/progress'));
        $done = $this->get('tasks', ['status' => 'done']);
        $done->assertSee('Current task', 'a.item-link');
        $done->assertSee('Late task', 'a.item-link');
        $closed = $this->get('tasks', ['status' => 'closed']);
        $closed->assertSee('Current task', 'a.item-link');
        $closed->assertDontSee('Late task', 'a.item-link');
    }

    public function testClosedTaskIsReadOnlyForMembersAndAdmins(): void
    {
        db_connect()->table('ptms_tasks')->where('id', 1)->update(['status' => 'closed']);
        $this->signIn(1);
        $this->assertLocked($this->post('projects/1/delete', [csrf_token() => csrf_hash()]), 'projects/1');
        foreach ([1, 2, 3] as $id) {
            $this->signIn($id);
            $page = $this->withHeaders([])->get('tasks/1');
            $page->assertSee('Closed', 'span');
            self::assertTrue($page->seeXPath('//fieldset[@disabled]//textarea[@name="message"]'));
            self::assertTrue($page->seeXPath('//fieldset[@disabled]//input[@type="file"]'));
            self::assertTrue($page->seeXPath('//*[@data-closed-notice and not(@hidden)]'));
            if ($id !== 2) {
                $this->assertLocked($this->get('tasks/1/edit'), 'tasks/1');
                $this->assertLocked($this->post('tasks/1/update', [
                    csrf_token() => csrf_hash(),
                    'title' => 'Reopened',
                    'status' => 'todo',
                    'priority' => 'normal',
                ]), 'tasks/1');
                $this->assertLocked($this->post('tasks/1/delete', [csrf_token() => csrf_hash()]), 'tasks/1');
            }
            $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
            foreach ([['message' => 'Blocked'], ['status' => 'in_progress']] as $update) {
                $blocked = $this->post('tasks/1/status', [csrf_token() => csrf_hash()] + $update);
                $blocked->assertStatus(403);
                $blocked->assertJSONFragment(['status' => 'closed', 'locked' => true]);
            }
            $this->assertUploadLocked();
        }
        self::assertSame('closed', db_connect()->table('ptms_tasks')->where('id', 1)->get()->getRow()->status);
        self::assertSame(0, db_connect()->table('ptms_task_updates')->countAllResults());
        self::assertSame(0, db_connect()->table('ptms_documents')->countAllResults());
    }

    public function testOwnerCannotChangeAnOverdueProjectOrCreateTasksInIt(): void
    {
        $this->signIn(1);
        $this->get('projects/2')->assertSee('Overdue', 'span');
        $this->assertLocked($this->get('projects/2/edit'), 'projects/2');
        $this->assertLocked($this->get('projects/2/tasks/new'), 'projects/2');
        $this->assertLocked($this->post('projects/2/update', [
            csrf_token() => csrf_hash(),
            'title' => 'Changed',
            'status' => 'active',
            'due_date' => '2099-01-01',
        ]), 'projects/2');
        $this->assertLocked($this->post('projects/2/tasks', [
            csrf_token() => csrf_hash(),
            'title' => 'New task',
            'status' => 'todo',
            'priority' => 'normal',
        ]), 'projects/2');
        $this->assertLocked($this->post('projects/2/delete', [csrf_token() => csrf_hash()]), 'projects/2');
        self::assertSame('Late project', db_connect()->table('ptms_projects')->where('id', 2)->get()->getRow()->title);
        self::assertSame(2, db_connect()->table('ptms_tasks')->countAll());
    }

    public function testTaskDeadlineIsIndependentOfItsProjectsDeadline(): void
    {
        $this->signIn(1);
        // Task 2 is due today but its project is overdue.
        $this->get('tasks/2/edit')->assertStatus(200);
        $this->get('tasks/2/updates')->assertJSONFragment(['locked' => false]);
        // Project 1 is due today but deleting it would remove an overdue task.
        $this->assertLocked($this->post('projects/1/delete', [csrf_token() => csrf_hash()]), 'projects/1');
        self::assertSame(2, db_connect()->table('ptms_projects')->countAll());
    }

    public function testOwnerCannotBypassAnOverdueTaskByPostingANewDate(): void
    {
        $this->signIn(1);
        $this->get('tasks/1')->assertSee('Overdue', 'span');
        $this->assertLocked($this->get('tasks/1/edit'), 'tasks/1');
        $this->assertLocked($this->post('tasks/1/update', [
            csrf_token() => csrf_hash(),
            'title' => 'Changed',
            'status' => 'todo',
            'priority' => 'high',
            'due_date' => '2099-01-01',
        ]), 'tasks/1');
        $this->assertLocked($this->post('tasks/1/delete', [csrf_token() => csrf_hash()]), 'tasks/1');
        self::assertSame('Late task', db_connect()->table('ptms_tasks')->where('id', 1)->get()->getRow()->title);
    }

    public function testAssigneeCannotManageOverdueTask(): void
    {
        $this->signIn(2);
        foreach (['edit', 'update', 'delete'] as $action) {
            try {
                $response = $action === 'edit'
                    ? $this->get('tasks/1/edit')
                    : $this->post('tasks/1/' . $action, [csrf_token() => csrf_hash()]);
                $this->assertLocked($response, 'tasks/1');
            } catch (PageNotFoundException $denied) {
                self::assertSame(404, $denied->getCode());
            }
        }
    }

    public function testOwnerAndAssigneeCanReadButCannotPostOnOverdueTask(): void
    {
        foreach ([1, 2] as $id) {
            $this->signIn($id);
            $page = $this->withHeaders([])->get('tasks/1');
            $page->assertSee('Late task');
            self::assertTrue($page->seeXPath('//fieldset[@disabled]//textarea[@name="message"]'));
            $this->assertLocked($this->post('tasks/1/status', [
                csrf_token() => csrf_hash(),
                'status' => 'in_progress',
            ]), 'tasks/1');
            $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
            $feed = $this->get('tasks/1/updates');
            $feed->assertJSONFragment(['locked' => true, 'status' => 'todo']);
            self::assertStringContainsString('Overdue', json_decode($feed->getJSON(), true)['label']);
            $blocked = $this->post('tasks/1/status', [csrf_token() => csrf_hash(), 'message' => 'Blocked']);
            $blocked->assertStatus(403);
            $blocked->assertJSONFragment(['locked' => true]);
            $this->assertUploadLocked();
        }
        self::assertSame('todo', db_connect()->table('ptms_tasks')->where('id', 1)->get()->getRow()->status);
        self::assertSame(0, db_connect()->table('ptms_task_updates')->countAll());
        self::assertSame(0, db_connect()->table('ptms_documents')->countAll());
    }

    public function testAdminCanEditAndMembersRegainAccessAfterExtension(): void
    {
        $this->signIn(3);
        $this->get('tasks/1/updates')->assertJSONFragment(['locked' => false]);
        foreach (['tasks/1', 'projects/2'] as $path) {
            $form = $this->get($path . '/edit');
            $form->assertStatus(200);
            self::assertTrue($form->seeXPath('//input[@name="due_date" and not(@disabled)]'));
            self::assertTrue($form->seeXPath('//select[@name="status" and not(@disabled)]'));
        }

        // Simulate an admin extension without using the MySQL-only locking write path.
        db_connect()->table('ptms_tasks')->where('id', 1)->update(['due_date' => Deadline::today()]);
        db_connect()->table('ptms_projects')->where('id', 2)->update(['due_date' => Deadline::today()]);
        $this->signIn(1);
        $this->get('tasks/1/edit')->assertStatus(200);
        $this->get('projects/2/edit')->assertStatus(200);
        $this->get('projects/2/tasks/new')->assertStatus(200);
        $this->signIn(2);
        $this->get('tasks/1/updates')->assertJSONFragment(['locked' => false]);
    }

    public function testOverdueFiltersExcludeItemsDueTodayForOwnersAndAdmins(): void
    {
        db_connect()->table('ptms_projects')->insert([
            'title' => 'Finished project',
            'status' => 'completed',
            'owner_id' => 1,
            'due_date' => '2001-01-01',
        ]);
        db_connect()->table('ptms_tasks')->insert([
            'title' => 'Finished task',
            'status' => 'done',
            'project_id' => 1,
            'due_date' => '2001-01-01',
        ]);
        foreach ([1, 3] as $id) {
            $this->signIn($id);
            foreach (['projects' => 'project', 'tasks' => 'task'] as $path => $type) {
                $list = $this->get($path, ['status' => 'overdue']);
                $list->assertSee("Late {$type}", 'a.item-link');
                $list->assertSee('Overdue', 'span');
                $list->assertDontSee("Current {$type}", 'a.item-link');
                $list->assertDontSee("Finished {$type}", 'a.item-link');
            }
        }
    }
}
