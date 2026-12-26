<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use RuntimeException;

class SecurityAlertTransport
{
    /** No fallback to log, consumer mail or a different transport. */
    public function ready(): bool
    {
        $from = (string) config('security-alerts.from_address');

        return filter_var($from, FILTER_VALIDATE_EMAIL) !== false
            && filled(config('security-alerts.smtp_host'))
            && filled(config('security-alerts.smtp_username'))
            && filled(config('security-alerts.smtp_password'))
            && in_array(strtolower(substr(strrchr($from, '@'), 1)), config('google.workspace_domains', []), true);
    }

    /** After this boundary a transport error may mean delivery already occurred. */
    public function deliver(string $recipient, string $subject, string $text, string $messageId): void
    {
        $sent = Mail::mailer('security-alerts')->raw($text, function ($message) use ($recipient, $subject, $messageId) {
            $message->from((string) config('security-alerts.from_address'), 'Sistem ABM')->to($recipient)->subject($subject);
            $message->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', $messageId);
        });
        if ($sent === null) {
            throw new RuntimeException('Mail transport did not acknowledge sending.');
        }
    }
}
