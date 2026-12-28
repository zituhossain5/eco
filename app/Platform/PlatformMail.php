<?php

namespace App\Platform;

use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/** Mail from the platform itself, always through its own account (PLATFORM_MAIL_* in .env). */
class PlatformMail
{
    /** @param string|list<string> $to */
    public static function send(string|array $to, Mailable $mail): void
    {
        // Without its own account, or with a log mailer on the live site, nobody would get the mail.
        $mailer = config('mail.mailers.platform');
        if (($mailer['transport'] === 'smtp' && blank($mailer['host'])) || (app()->isProduction() && in_array($mailer['transport'], ['log', 'array'], true))) {
            throw new RuntimeException('no mail account is set for the platform (PLATFORM_MAIL_* in .env)');
        }

        Mail::mailer('platform')->to($to)->send($mail);
    }
}
