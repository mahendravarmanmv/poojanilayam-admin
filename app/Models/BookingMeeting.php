<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The Google Meet link of one pooja or priest booking. Same file in the website and the admin.
 * Changed only through App\Services\Meetings\BookingMeetings.
 */
class BookingMeeting extends Model
{
    public const PENDING = 'pending';

    public const READY = 'ready';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $hidden = ['meeting_uri', 'space_name', 'claim_token'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer', 'pujari_profile_id' => 'integer', 'next_attempt_at' => 'datetime',
            'customer_emailed_at' => 'datetime', 'priest_emailed_at' => 'datetime', 'alerted_at' => 'datetime',
        ];
    }
}
