<?php

namespace App\Mail;

use App\Platform\Invitations;
use App\Platform\PlatformSettings;
use Illuminate\Mail\Mailable;

/** The one-time link with which somebody chooses their own password. */
class PasswordLinkMail extends Mailable
{
    /** @param string $for the store's name, or "the system admin panel" */
    public function __construct(public readonly string $link, private readonly string $for)
    {
    }

    public function build()
    {
        return $this->subject("Choose your password for {$this->for}")
            ->view('emails.password_link')
            ->with(['link' => $this->link, 'for' => $this->for, 'days' => intdiv(Invitations::HOURS, 24), 'support' => PlatformSettings::support()]);
    }
}
