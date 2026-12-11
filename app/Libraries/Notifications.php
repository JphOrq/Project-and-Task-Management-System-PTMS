<?php

namespace App\Libraries;

use Config\Services;
use Throwable;

class Notifications
{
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
