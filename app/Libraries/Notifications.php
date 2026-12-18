<?php

namespace App\Libraries;

use App\Models\TaskModel;
use Config\Services;
use DateTimeImmutable;
use Throwable;

class Notifications
{
    public function sendTaskAssignment(
        string $recipient,
        string $assigneeName,
        string $assignedBy,
        string $projectTitle,
        array $task,
    ): bool {
        $title = $task['title'];
        $priority = TaskModel::PRIORITIES[$task['priority']];
        $status = TaskModel::STATUSES[$task['status']];
        $dueDate = $task['due_date'] === null
            ? 'No due date'
            : (new DateTimeImmutable($task['due_date']))->format('M j, Y');
        $url = site_url('tasks/' . $task['id']);

        $html = view('emails/task_assignment', [
            'assigneeName' => $assigneeName,
            'assignedBy' => $assignedBy,
            'projectTitle' => $projectTitle,
            'title' => $title,
            'priority' => $priority,
            'highPriority' => $task['priority'] === 'high',
            'status' => $status,
            'dueDate' => $dueDate,
            'url' => $url,
        ], ['saveData' => false, 'debug' => false]);

        $plain = <<<TEXT
        Hi {$assigneeName},

        {$assignedBy} assigned you a task in {$projectTitle}.

        Task: {$title}
        Priority: {$priority}
        Due date: {$dueDate}
        Status: {$status}

        View task in PTMS:
        {$url}

        This is an automated email from PTMS. Please do not reply.
        TEXT;

        return $this->sendHtml($recipient, 'You have a new PTMS task', $html, $plain);
    }

    public function send(string $recipient, string $subject, string $message): bool
    {
        $settings = config('Email');
        if (!filter_var($settings->fromEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            $email = Services::email($settings, false);
            $email->setFrom($settings->fromEmail, $settings->fromName ?: 'PTMS');
            $email->setTo($recipient);
            $email->setSubject($subject);
            $email->setMessage($message);

            if ($email->send()) {
                return true;
            }
        } catch (Throwable) {
            // SMTP errors can contain credentials or message content.
        }

        log_message('error', 'PTMS email delivery failed. Check the configured mail transport.');

        return false;
    }

    public function sendHtml(string $recipient, string $subject, string $htmlMessage, string $plainMessage = ''): bool
    {
        $settings = config('Email');
        if (!filter_var($settings->fromEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            $email = Services::email($settings, false);
            $email->setFrom($settings->fromEmail, $settings->fromName ?: 'PTMS');
            $email->setTo($recipient);
            $email->setSubject($subject);
            $email->setMailType('html');
            $email->setAltMessage($plainMessage !== '' ? $plainMessage : strip_tags($htmlMessage));
            $email->setMessage($htmlMessage);

            if ($email->send()) {
                return true;
            }
        } catch (Throwable) {
            // SMTP errors can contain credentials or message content.
        }

        log_message('error', 'PTMS email delivery failed. Check the configured mail transport.');

        return false;
    }
}
