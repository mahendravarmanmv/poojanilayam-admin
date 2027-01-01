<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The one Google account that makes the Meet links. Same file in the website and the admin. */
class GoogleMeetConnection extends Model
{
    protected $fillable = ['account_email', 'refresh_token', 'connected_by', 'connected_at', 'last_error', 'last_error_at', 'alerted_at'];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return ['connected_at' => 'datetime', 'last_error_at' => 'datetime', 'alerted_at' => 'datetime'];
    }

    /** Google no longer accepts the saved permission: only connecting again in the admin helps. */
    public function needsReconnect(): bool
    {
        return $this->last_error === 'invalid_grant';
    }
}
