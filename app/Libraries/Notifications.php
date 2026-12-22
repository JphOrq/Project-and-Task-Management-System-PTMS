<?php

namespace App\Libraries;

use App\Models\TaskModel;
use Config\Services;
use DateTimeImmutable;
use Throwable;

class Notifications
{
    // Put the username first so even a short inbox preview identifies the account.
    private function workSubject(string $username, string $subject): string
    {
        return "PTMS [{$username}] - {$subject}";
    }

    public function sendDueReminder(array $recipient, array $items): bool
    {
        $name = $recipient['name'];
        $username = $recipient['username'];
        $overdue = count(array_filter($items, static fn(array $item): bool => $item['overdue']));
        $today = count($items) - $overdue;
        $summary = [];
        if ($overdue) {
            $summary[] = "{$overdue} overdue";
        }
        if ($today) {
            $summary[] = "{$today} due today";
        }
        $subject = $this->workSubject($username, 'Deadline reminder: ' . implode(', ', $summary));
        $html = view('emails/due_reminder', compact('name', 'username', 'items'), ['saveData' => false, 'debug' => false]);
        $plain = ["Hi {$name},", "Sign in to PTMS as {$username} to review these deadlines.", implode(', ', $summary)];
        foreach ($items as $item) {
            $when = $item['overdue'] ? 'Overdue' : 'Due today';
            $lines = ["{$item['kind']}: {$item['title']}", "{$when} ({$item['dueDate']})", $item['status']];
            if ($item['project'] !== null) {
                $lines[] = "Project: {$item['project']}";
                $lines[] = "Priority: {$item['priority']}";
            }
            $lines[] = $item['url'];
            $plain[] = implode("\n", $lines);
        }
        $plain[] = 'This is an automated email from PTMS. Please do not reply.';

        return $this->sendHtml($recipient['email'], $subject, $html, implode("\n\n", $plain));
    }

    public function sendTaskAssignment(
        array $assignee,
        string $assignedBy,
        string $projectTitle,
        array $task,
    ): bool {
        $assigneeName = $assignee['name'];
        $username = $assignee['username'];
        $title = $task['title'];
        $priority = TaskModel::PRIORITIES[$task['priority']];
        $status = TaskModel::STATUSES[$task['status']];
        $dueDate = $task['due_date'] === null
            ? 'No due date'
            : (new DateTimeImmutable($task['due_date']))->format('M j, Y');
        $url = site_url('tasks/' . $task['id']);

        $html = view('emails/task_assignment', [
            'assigneeName' => $assigneeName,
            'username' => $username,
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

        Sign in to PTMS as {$username} to view the task.
        {$url}

        This is an automated email from PTMS. Please do not reply.
        TEXT;

        return $this->sendHtml($assignee['email'], $this->workSubject($username, 'New task assignment'), $html, $plain);
    }

    public function sendTaskCompletion(array $owner, array $task, ?string $completedBy = null): bool
    {
        $name = $owner['name'];
        $username = $owner['username'];
        $taskId = $task['id'];
        $title = $task['title'];
        $projectTitle = $task['project_title'] ?? null;
        $url = site_url('tasks/' . $taskId);
        $subject = $this->workSubject($username, 'Task completed');

        $html = view('emails/task_completion', compact(
            'name',
            'username',
            'taskId',
            'title',
            'projectTitle',
            'completedBy',
            'url'
        ), ['saveData' => false, 'debug' => false]);

        $project = $projectTitle === null ? '' : " in {$projectTitle}";
        $summary = $completedBy === null
            ? "Task #{$taskId} is complete."
            : "{$completedBy} marked task #{$taskId} as done.";
        $plain = <<<TEXT
        Hi {$name},

        {$summary}
        "{$title}"{$project}

        Sign in to PTMS as {$username} to review the task.
        {$url}

        This is an automated email from PTMS. Please do not reply.
        TEXT;

        return $this->sendHtml($owner['email'], $subject, $html, $plain);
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
