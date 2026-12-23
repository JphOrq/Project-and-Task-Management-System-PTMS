<?php

use App\Libraries\Notifications;
use App\Models\ActivityModel;
use App\Models\UserModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;

final class PasswordExpiryTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const CHANGE = 'profile/password';
    private array $messages = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Disable the real transport even if a request bypasses the stub.
        config('Email')->fromEmail = '';
        $mail = $this->createStub(Notifications::class);
        $mail->method('sendHtml')->willReturnCallback(function (string $recipient, string $subject, string $html, string $plain): bool {
            $this->messages[] = $plain;

            return true;
        });
        Factories::injectMock('libraries', Notifications::class, $mail);

        $db = db_connect();
        self::assertSame(':memory:', $db->getDatabase());
        $users = $db->prefixTable('ptms_users');
        $db->query("CREATE TABLE {$users} (id INTEGER PRIMARY KEY, name, username, email, role, status, session_version,
            password_hash, reset_hash, reset_expires_at, created_at, updated_at, last_password_reset DATETIME, \"2FA\", ip_address, ip_created,
            generated_otp, otp_expires, photo_format)");
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_activity') . ' (
            id INTEGER PRIMARY KEY, actor_id, action, subject_type, subject_id, description, created_at)');
        $db->query('CREATE TABLE ' . $db->prefixTable('ptms_rate_limits') . ' (
            bucket TEXT PRIMARY KEY, hits INTEGER, expires_at INTEGER)');
        $now = new DateTimeImmutable('now', new DateTimeZone(config('App')->appTimezone));
        $created = $now->modify('-180 days')->format('Y-m-d H:i:s');
        $updated = $now->modify('-5 days')->format('Y-m-d H:i:s');
        $db->query("INSERT INTO {$users} (id, name, username, email, role, status, session_version, created_at, updated_at, last_password_reset) VALUES
            (1, 'Alex', 'alex01', 'shared@example.test', 'member', 1, 1, ?, ?, ?),
            (2, 'Alex', 'alex02', 'shared@example.test', 'admin', 1, 1, ?, ?, ?)", [
            $created,
            $updated,
            $now->modify('-60 days')->format('Y-m-d H:i:s'),
            $created,
            $updated,
            $now->modify('-120 days')->format('Y-m-d H:i:s'),
        ]);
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

    private function assertChangeRequired(TestResponse $response): void
    {
        $response->assertStatus(303);
        $response->assertRedirectTo(site_url(self::CHANGE));
    }

    private function lastReset(int $id): ?string
    {
        return db_connect()->table('ptms_users')->select('last_password_reset')
            ->where('id', $id)->get()->getRow()->last_password_reset;
    }

    private function profileUpdatedAt(int $id): string
    {
        return db_connect()->table('ptms_users')->select('updated_at')
            ->where('id', $id)->get()->getRow()->updated_at;
    }

    private function assertResetSince(int $id, int $started): string
    {
        $reset = $this->lastReset($id);
        self::assertNotNull($reset);
        self::assertGreaterThanOrEqual($started, strtotime($reset));
        self::assertLessThanOrEqual(time(), strtotime($reset));

        return $reset;
    }

    public function testExpiryPageShowsActualAgeForEachRole(): void
    {
        foreach ([1 => 60, 2 => 120] as $id => $age) {
            $this->signIn($id);
            $page = $this->get(self::CHANGE);
            $page->assertStatus(200);
            $text = html_entity_decode(strip_tags($page->getBody()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            self::assertMatchesRegularExpression('/\b' . $age . '\s+days\s+ago\b/iu', $text);
        }
    }

    public function testMemberAndAdminMustRenewBeforeReadingOrWritingWorkspaceData(): void
    {
        foreach ([1, 2] as $id) {
            $this->signIn($id);
            foreach (['dashboard', 'profile', 'profile/photo', 'documents/1', 'reports/tasks/pdf'] as $path) {
                $this->assertChangeRequired($this->get($path));
            }
            foreach (['profile/email', 'profile/photo', 'tasks/1/status'] as $path) {
                $this->assertChangeRequired($this->post($path, [csrf_token() => csrf_hash()]));
            }
        }
        $this->signIn(2);
        $this->assertChangeRequired($this->get('admin/users'));
        $this->assertChangeRequired($this->post('admin/users/1/status', [csrf_token() => csrf_hash(), 'status' => '0']));
        self::assertSame(1, db_connect()->table('ptms_users')->where('id', 1)->get()->getRow()->status);
    }

    public function testExpiredSessionCanSubmitPasswordFormAndSignOut(): void
    {
        $this->signIn(1);
        $page = $this->get(self::CHANGE);
        $page->assertStatus(200);
        self::assertTrue($page->seeXPath('//details[not(@open)]/summary[contains(., "Update password")]'));
        self::assertTrue($page->seeXPath('//button[@name="recover" and @value="1"]'));
        $invalid = $this->post(self::CHANGE, [csrf_token() => csrf_hash(), 'password' => 'short']);
        $invalid->assertStatus(422);
        self::assertTrue($invalid->seeXPath('//details[@open]//form[@id="profile-password-form"]'));
        foreach ([$page, $invalid] as $response) {
            self::assertTrue($response->seeXPath('//form[@method="post" and @action="' . site_url(self::CHANGE) . '"]//input[@name="current_password"]'));
            self::assertFalse($response->seeXPath('//aside[@class="sidebar"]'));
            self::assertFalse($response->seeXPath('//form[@action="' . site_url('profile/email') . '"]'));
        }
        $this->assertChangeRequired($this->get('profile'));
        self::assertSame(0, db_connect()->table('ptms_activity')->countAllResults());
        $this->post('logout', [csrf_token() => csrf_hash()])->assertRedirectTo(site_url('login'));
    }

    public function testExpiredSessionCanSignOutToStartPasswordRecovery(): void
    {
        $this->get(self::CHANGE)->assertRedirectTo(site_url('login'));
        $this->signIn(2);
        $this->post('logout', [csrf_token() => csrf_hash(), 'recover' => '1'])
            ->assertRedirectTo(site_url('forgot-password'));
    }

    public function testExpiredConversationReadsAndWritesReturnTheRenewalUrl(): void
    {
        $this->signIn(2);
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
        $read = $this->get('tasks/1/updates');
        $write = $this->post('tasks/1/status', [csrf_token() => csrf_hash(), 'status' => 'done']);
        foreach ([$read, $write] as $response) {
            $response->assertStatus(403);
            $response->assertJSONFragment(['passwordChangeRequired' => true, 'url' => site_url(self::CHANGE)]);
        }
    }

    public function testRegistrationStartsThePasswordClock(): void
    {
        $started = time();
        $password = 'Example-Test-Password-51';
        $this->post('register', [
            csrf_token() => csrf_hash(),
            'first_name' => 'Sam',
            'last_name' => 'Test',
            'email' => 'sam@example.test',
            'password' => $password,
            'confirmation' => $password,
        ])->assertRedirectTo(site_url('login'));
        $registered = db_connect()->table('ptms_users')->where('email', 'sam@example.test')->get()->getRow();
        self::assertNotNull($registered);
        $this->assertResetSince((int) $registered->id, $started);
    }

    public function testActiveSessionChecksStoredResetDateAtSixtyDays(): void
    {
        $expired = $this->lastReset(1);
        $recent = date('Y-m-d H:i:s', strtotime('-59 days'));
        db_connect()->table('ptms_users')->where('id', 1)->update(['last_password_reset' => $recent]);
        $this->signIn(1);
        $profile = $this->get('profile');
        $profile->assertStatus(200);
        self::assertTrue($profile->seeXPath(
            '//time[@datetime="' . date(DATE_ATOM, strtotime($recent . ' +60 days')) . '"]'
        ));
        db_connect()->table('ptms_users')->where('id', 1)->update(['last_password_reset' => $expired]);
        $this->assertChangeRequired($this->withSession()->get('profile'));
    }

    public function testStoredResetDateOverridesActivityAndIsIndependentForEachAccount(): void
    {
        $activity = new ActivityModel();
        $activity->record(1, ActivityModel::PASSWORD_RESET, 'account', 1, 'Recent reset');
        $activity->record(2, ActivityModel::PASSWORD_CHANGED, 'account', 2, 'Old change', strtotime('-90 days'));
        $recent = date('Y-m-d H:i:s', strtotime('-10 days'));
        db_connect()->table('ptms_users')->where('id', 2)->update(['last_password_reset' => $recent]);
        $this->signIn(1);
        $this->assertChangeRequired($this->get('profile'));
        $this->signIn(2);
        $this->get('profile')->assertStatus(200);
        $started = time();
        $this->post('profile/email', [csrf_token() => csrf_hash(), 'email' => 'updated@example.test'])
            ->assertRedirectTo(site_url('profile'));
        $updated = strtotime($this->profileUpdatedAt(2));
        self::assertGreaterThanOrEqual($started, $updated);
        self::assertLessThanOrEqual(time(), $updated);
        self::assertSame($recent, $this->lastReset(2));
    }

    public function testVoluntaryPasswordChangePreservesProfileUpdateDate(): void
    {
        $old = 'Old-Test-Password-71';
        $new = 'New-Test-Password-82';
        db_connect()->table('ptms_users')->where('id', 1)->update([
            'password_hash' => password_hash($old, PASSWORD_ARGON2ID),
            'last_password_reset' => date('Y-m-d H:i:s', strtotime('-10 days')),
        ]);
        $updated = $this->profileUpdatedAt(1);
        $this->signIn(1);
        $started = time();
        $this->post(self::CHANGE, [
            csrf_token() => csrf_hash(),
            'current_password' => $old,
            'password' => $new,
            'confirmation' => $new,
        ])->assertRedirectTo(site_url('profile'));
        $this->assertResetSince(1, $started);
        self::assertSame($updated, $this->profileUpdatedAt(1));
    }

    public function testLegacyNullDateUsesOnlyOwnPasswordEventsForAccountsSharingEmail(): void
    {
        db_connect()->table('ptms_users')->update(['last_password_reset' => null]);
        db_connect()->table('ptms_users')->where('id', 1)->update(['created_at' => date('Y-m-d H:i:s', strtotime('-2 days'))]);
        $this->signIn(1);
        $this->get('profile')->assertStatus(200);
        db_connect()->table('ptms_users')->where('id', 1)->update(['created_at' => date('Y-m-d H:i:s', strtotime('-90 days'))]);
        $activity = new ActivityModel();
        $activity->record(1, ActivityModel::PASSWORD_CHANGED, 'account', 1, 'Password changed');
        $this->signIn(1);
        $this->get('profile')->assertStatus(200);

        $activity->record(2, ActivityModel::PASSWORD_RESET, 'account', 2, 'Old reset', strtotime('-61 days'));
        $activity->record(2, ActivityModel::VERIFIED_SIGN_IN, 'account', 2, 'Signed in');
        $activity->record(2, ActivityModel::EMAIL_CHANGED, 'account', 2, 'Email changed');
        $activity->record(1, ActivityModel::PASSWORD_CHANGED, 'account', 2, 'Other actor');
        $activity->record(2, ActivityModel::PASSWORD_CHANGED, 'account', 1, 'Other subject');
        $activity->record(2, ActivityModel::PASSWORD_CHANGED, 'task', 2, 'Other subject type');
        $this->signIn(2);
        $this->assertChangeRequired($this->get('profile'));

        $activity->record(2, ActivityModel::PASSWORD_RESET, 'account', 2, 'Password reset');
        $this->signIn(2);
        $this->get('profile')->assertStatus(200);
    }

    private function login(int $id, string $password): TestResponse
    {
        return $this->withSession([])->post('login', [
            csrf_token() => csrf_hash(),
            'username' => 'alex0' . $id,
            'password' => $password,
        ]);
    }

    private function submitOtp(): TestResponse
    {
        self::assertCount(1, $this->messages);
        self::assertSame(1, preg_match('/\b[0-9]{6}\b/', $this->messages[0], $matches));

        return $this->withSession()->post('verify-otp', [csrf_token() => csrf_hash(), 'otp' => $matches[0]]);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testPasswordReachingSixtyDaysDuringOtpRequiresRenewalWithoutSigningIn(bool $resend): void
    {
        $password = 'Old-Test-Password-71';
        db_connect()->table('ptms_users')->where('id', 2)->update([
            '2FA' => 1,
            'password_hash' => password_hash($password, PASSWORD_ARGON2ID),
            'last_password_reset' => date('Y-m-d H:i:s', strtotime('-59 days')),
        ]);
        $this->login(2, $password)->assertRedirectTo(site_url('verify-otp'));
        db_connect()->table('ptms_users')->where('id', 2)->update([
            'last_password_reset' => date('Y-m-d H:i:s', strtotime('-60 days')),
        ]);
        $result = $resend
            ? $this->withSession()->post('resend-otp', [csrf_token() => csrf_hash()])
            : $this->submitOtp();
        $this->assertChangeRequired($result);
        self::assertCount(1, $this->messages);
        self::assertNull(session()->get('ptms_account'));
        self::assertNull(session()->get('ptms_login_otp'));
        self::assertNull(db_connect()->table('ptms_users')->where('id', 2)->get()->getRow()->generated_otp);
        $this->assertChangeRequired($this->withSession()->get('admin/users'));
    }

    #[TestWith([1, -1, false])]
    #[TestWith([2, 600, false])]
    #[TestWith([1, 600, true])]
    public function testStaleRenewalCannotGrantWorkspaceAccess(int $version, int $lifetime, bool $changed): void
    {
        $renewal = ['id' => 1, 'version' => 1, 'expires' => time() + $lifetime];
        db_connect()->table('ptms_users')->where('id', 1)->update([
            'session_version' => $version,
            'last_password_reset' => $changed ? date('Y-m-d H:i:s') : $this->lastReset(1),
        ]);
        $this->withSession(['ptms_password_renewal' => $renewal])->get('profile')->assertRedirectTo(site_url('login'));
        self::assertNull(session()->get('ptms_password_renewal'));
        self::assertNull(session()->get('ptms_account'));
    }

    #[TestWith([1, 0, false])]
    #[TestWith([2, 1, false])]
    #[TestWith([2, 1, true])]
    public function testExpiredLoginRequiresPasswordChangeThenFreshCredentialsAndOtp(int $id, int $twoFactor, bool $trustedIp): void
    {
        $old = 'Old-Test-Password-71';
        $new = 'New-Test-Password-82';
        $previousDate = $this->lastReset($id);
        $profileUpdated = $this->profileUpdatedAt($id);
        $otherId = $id === 1 ? 2 : 1;
        $otherDate = $this->lastReset($otherId);
        service('superglobals')->setServer('REMOTE_ADDR', '127.0.0.1');
        if ($trustedIp) {
            (new ActivityModel())->record($id, ActivityModel::VERIFIED_SIGN_IN, 'account', $id, 'Signed in');
        }
        db_connect()->table('ptms_users')->where('id', $id)->update([
            // A login-time hash upgrade must not restart the password clock.
            'password_hash' => password_hash($old, PASSWORD_BCRYPT),
            '2FA' => $twoFactor,
            'ip_address' => $trustedIp ? '127.0.0.1' : null,
            'ip_created' => $trustedIp ? date('Y-m-d H:i:s') : null,
        ]);
        $this->login($id, $new)->assertStatus(422);
        self::assertNull(session()->get('ptms_password_renewal'));
        $this->assertChangeRequired($this->login($id, $old));
        self::assertSame($id, session()->get('ptms_password_renewal')['id']);
        self::assertNull(session()->get('ptms_account'));
        self::assertNull(session()->get('ptms_login_otp'));
        self::assertSame([], $this->messages);
        self::assertSame((int) $trustedIp, db_connect()->table('ptms_activity')->countAllResults());
        self::assertNull(db_connect()->table('ptms_users')->where('id', $id)->get()->getRow()->generated_otp);
        $this->withSession()->get(self::CHANGE)->assertStatus(200);
        $this->assertChangeRequired($this->withSession()->get('dashboard'));
        $this->withSession()->post(self::CHANGE, [
            csrf_token() => csrf_hash(),
            'current_password' => $old,
            'password' => $old,
            'confirmation' => $old,
        ])->assertStatus(422);
        $this->assertChangeRequired($this->withSession()->get('profile'));
        self::assertSame($previousDate, $this->lastReset($id));
        $started = time();
        $updated = $this->withSession()->post(self::CHANGE, [
            csrf_token() => csrf_hash(),
            'current_password' => $old,
            'password' => $new,
            'confirmation' => $new,
        ]);
        $updated->assertStatus(303);
        $updated->assertRedirectTo(site_url('login'));
        self::assertStringContainsString('Sign in with your username and new password', session()->getFlashdata('success'));
        self::assertNull(session()->get('ptms_password_renewal'));
        self::assertNull(session()->get('ptms_account'));
        self::assertNull(session()->get('ptms_login_otp'));
        self::assertSame([], $this->messages);
        $changed = $this->assertResetSince($id, $started);
        self::assertSame($profileUpdated, $this->profileUpdatedAt($id));
        self::assertSame($otherDate, $this->lastReset($otherId));
        self::assertNotNull((new ActivityModel())->lastPasswordChange($id));

        $this->login($id, $old)->assertStatus(422);
        $this->login($id, $new)->assertRedirectTo(site_url('verify-otp'));
        self::assertNull(session()->get('ptms_account'));
        self::assertSame($id, session()->get('ptms_login_otp')['id']);
        $this->withSession()->get('profile')->assertRedirectTo(site_url('login'));
        $this->submitOtp()->assertRedirectTo(site_url('dashboard'));
        self::assertNull(session()->get('ptms_login_otp'));
        $state = session()->get('ptms_account');
        self::assertSame($id, $state['id']);
        self::assertSame(2, $state['version']);
        self::assertSame(strtotime($changed . ' +60 days'), $state['password_expires_at']);
        $this->withSession()->get('profile')->assertStatus(200);
        $this->signIn($id);
        $this->get('profile')->assertRedirectTo(site_url('login'));
    }

    public function testRenewalFromAnActiveSessionRequiresOtpUntilVerifiedEvenAfterRestartingLogin(): void
    {
        $old = 'Old-Test-Password-71';
        $new = 'New-Test-Password-82';
        db_connect()->table('ptms_users')->where('id', 1)->update([
            '2FA' => 0,
            'password_hash' => password_hash($old, PASSWORD_ARGON2ID),
        ]);
        $this->signIn(1);
        $this->post(self::CHANGE, [
            csrf_token() => csrf_hash(),
            'current_password' => $old,
            'password' => $new,
            'confirmation' => $new,
        ])->assertRedirectTo(site_url('login'));
        self::assertNull(session()->get('ptms_account'));
        self::assertSame([], $this->messages);

        $this->login(1, $new)->assertRedirectTo(site_url('verify-otp'));
        self::assertCount(1, $this->messages);
        $this->messages = [];
        // Start over in an empty browser session without completing the first challenge.
        $this->login(1, $new)->assertRedirectTo(site_url('verify-otp'));
        self::assertNull(session()->get('ptms_account'));
        $this->submitOtp()->assertRedirectTo(site_url('dashboard'));
        $this->login(1, $new)->assertRedirectTo(site_url('dashboard'));
        self::assertCount(1, $this->messages);
    }

    public function testInvalidatingAnUndeliveredResetLeavesBothDatesUnchanged(): void
    {
        $users = new UserModel();
        $updated = $this->profileUpdatedAt(1);
        $reset = $this->lastReset(1);
        $hash = hash('sha256', 'undelivered-reset');
        self::assertTrue($users->issuePasswordReset(1, 1, $hash, time() + 600));
        $users->invalidateReset(1, $hash);
        self::assertNull($users->resetAccount($hash));
        self::assertSame($updated, $this->profileUpdatedAt(1));
        self::assertSame($reset, $this->lastReset(1));
    }

    public function testResetCannotReusePasswordAndOnlySuccessfulResetRestartsClock(): void
    {
        $old = 'Old-Test-Password-71';
        $new = 'New-Test-Password-82';
        $token = bin2hex(random_bytes(32));
        $previousDate = $this->lastReset(2);
        $profileUpdated = $this->profileUpdatedAt(2);
        $otherDate = $this->lastReset(1);
        db_connect()->table('ptms_users')->where('id', 2)->update([
            'password_hash' => password_hash($old, PASSWORD_ARGON2ID),
            'reset_hash' => hash('sha256', $token),
            'reset_expires_at' => date('Y-m-d H:i:s', time() + 600),
            '2FA' => 0,
        ]);
        foreach ([$old, 'onlylowercase'] as $rejected) {
            $this->post('reset-password', [
                csrf_token() => csrf_hash(),
                'token' => $token,
                'password' => $rejected,
                'confirmation' => $rejected,
            ])->assertStatus(422);
            self::assertNull((new ActivityModel())->lastPasswordChange(2));
            self::assertSame($previousDate, $this->lastReset(2));
        }
        $started = time();
        $this->post('reset-password', [
            csrf_token() => csrf_hash(),
            'token' => $token,
            'password' => $new,
            'confirmation' => $new,
        ])->assertRedirectTo(site_url('login'));
        self::assertNotNull((new ActivityModel())->lastPasswordChange(2));
        $reset = $this->assertResetSince(2, $started);
        self::assertSame($profileUpdated, $this->profileUpdatedAt(2));
        self::assertSame($otherDate, $this->lastReset(1));
        $this->post('login', [
            csrf_token() => csrf_hash(),
            'username' => 'alex02',
            'password' => $new,
        ])->assertRedirectTo(site_url('dashboard'));
        self::assertSame($reset, $this->lastReset(2));
        $this->withSession()->get('profile')->assertStatus(200);
    }
}
