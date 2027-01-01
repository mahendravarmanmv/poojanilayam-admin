<?php

namespace App\Services\Meetings;

use RuntimeException;

/** Google Meet said no, or did not answer. Holds only a short code, never a token, secret or link. */
class GoogleMeetException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Google Meet: ' . $reason);
    }

    /** Google itself cannot be reached or is failing, so trying the next booking now is pointless. */
    public function isOutage(): bool
    {
        return in_array($this->reason, ['no_answer', 'google_down', 'too_many_requests', 'invalid_grant', 'invalid_client', 'secret_changed'], true);
    }
}
