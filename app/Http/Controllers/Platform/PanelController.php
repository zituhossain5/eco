<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Mail\PasswordLinkMail;
use App\Models\Platform\PlatformUser;
use App\Platform\PlatformMail;
use App\Platform\PlatformProblem;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Throwable;

/** What the pages of the system admin panel share. */
abstract class PanelController extends Controller
{
    protected function me(): PlatformUser
    {
        return Auth::guard('platform')->user();
    }

    /** Shows a refused change next to the form instead of an error page. */
    protected function guarded(Closure $change): mixed
    {
        try {
            return $change();
        } catch (PlatformProblem $problem) {
            throw ValidationException::withMessages([$problem->field ?? 'problem' => $problem->getMessage()]);
        }
    }

    /**
     * Emails a one-time password link. A system admin may also copy it, for example to send it
     * by WhatsApp; system staff only hear whether the email went out, so that they cannot use
     * the link of somebody with more access.
     */
    protected function withLink(RedirectResponse $response, string $done, string $link, string $email, string $for): RedirectResponse
    {
        if ($this->me()->isAdmin()) {
            $response->with('link', $link);
        }
        try {
            PlatformMail::send($email, new PasswordLinkMail($link, $for));

            return $response->with('success', "{$done} We emailed {$email} a link to choose a password.");
        } catch (Throwable $e) {
            report($e);

            return $response->with('warning', "{$done} The email to {$email} could not be sent. ".($this->me()->isAdmin() ? 'Copy the link below and send it yourself.' : 'Ask a system admin to send the link.'));
        }
    }
}
