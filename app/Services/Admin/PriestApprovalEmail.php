<?php

namespace App\Services\Admin;

use App\Mail\PriestApprovedMail;
use App\Models\PujariProfile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Tells a priest by email that their profile is live. A mail problem never undoes the approval. */
class PriestApprovalEmail
{
    /**
     * Sends it, and says what happened in words for the team.
     *
     * @return array{sent: bool, message: string}
     */
    public static function send(PujariProfile $priest): array
    {
        $email = trim((string) $priest->user?->email);
        $byHand = ' Please use "Send to priest" under Personal Page to tell them on WhatsApp.';

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'message' => 'No email was sent, because this priest has no valid email address.' . $byHand];
        }

        // The "log" mailer only writes to a file: nothing would reach the priest.
        if (config('mail.default') === 'log') {
            return ['sent' => false, 'message' => 'No email was sent, because the admin\'s mail settings are not filled in yet.' . $byHand];
        }

        try {
            Mail::to($email)->send(new PriestApprovedMail($priest));
        } catch (\Throwable $e) {
            Log::warning('Priest approval email could not be sent.', [
                'priest' => $priest->pujari_number,
                'error' => class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 300),
            ]);

            return ['sent' => false, 'message' => 'The email to the priest could not be sent.' . $byHand];
        }

        return ['sent' => true, 'message' => 'An email with their page link was sent to ' . $email . '.'];
    }
}
