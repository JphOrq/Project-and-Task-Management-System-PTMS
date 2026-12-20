<?php

namespace App\Controllers;

use App\Libraries\DueReminders;
use App\Libraries\Notifications;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class TodayReminders extends BaseController
{
    private const PATH = 'admin/reminders/today';

    public function index(): ResponseInterface
    {
        $day = DueReminders::today();
        try {
            $db = db_connect();
            if (!$db->tableExists('ptms_due_reminders')) {
                return redirect()->to(site_url('dashboard'))->with('error', 'The reminder history table is missing. Check the PTMS migration.');
            }
            $reminders = new DueReminders($db, new Notifications());
            $groups = $reminders->pendingToday($day);
            $history = $reminders->recordedToday($day);
        } catch (Throwable $error) {
            log_message('error', 'PTMS reminder preview failed ({type}).', ['type' => $error::class]);

            return redirect()->to(site_url('dashboard'))->with('error', 'Unable to load reminders. Check the PTMS database and logs.');
        }

        return $this->page('admin/today_reminders', compact('day', 'groups', 'history') + [
            'title' => 'Due today',
            'section' => 'today_reminders',
        ]);
    }

    public function send(int $id): ResponseInterface
    {
        $day = DueReminders::today();
        $version = $this->input('version');
        if ($this->input('confirm') !== 'yes' || $this->input('day') !== $day || $version === '') {
            return $this->error('Review today’s deadlines and confirm the recipient before sending.');
        }

        try {
            $reminders = new DueReminders(db_connect(), new Notifications());
            $result = $reminders->withLock(static fn() => $reminders->sendToday($day, $id, $version));
        } catch (Throwable $error) {
            log_message('error', 'PTMS manual reminder failed ({type}).', ['type' => $error::class]);

            return $this->error('Delivery could not be confirmed. Check your mail service and reminder history before retrying.');
        }

        return match ($result) {
            'sent' => $this->nextPage(self::PATH, 'One email sent. PTMS recorded each deadline in the email.'),
            'changed' => $this->error('The preview changed or the reminder was already sent. No new email was sent.'),
            'failed' => $this->error('The mail service did not confirm delivery. No reminders were marked as sent.'),
            default => $this->error('Unable to start sending. Check whether another reminder job is running.'),
        };
    }

    private function error(string $message): ResponseInterface
    {
        return redirect()->to(site_url(self::PATH), 303)->with('error', $message);
    }
}
