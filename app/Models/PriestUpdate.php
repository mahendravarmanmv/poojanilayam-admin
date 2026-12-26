<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The private link a registered priest gets to add or correct their details
 * (poojago.com/priest-update/...), and what they sent, until the team accepts it.
 *
 * "details" holds only what differs from the saved profile, keyed as in DETAILS:
 *   services => [rows => [[id (null = new), name, price, duration], ...], removed => [ids]]
 *   times => [days => [0-6], windows => [[from, to], ...]]
 *
 * Only a fingerprint of the link is saved, so nobody can read a working link from the
 * database. The same class lives in the website and admin repos (they share the table);
 * keep both copies in step.
 */
class PriestUpdate extends Model
{
    public const LINK_DAYS = 7;

    /** Wrong mobile numbers allowed before the link stops working. */
    public const MAX_ATTEMPTS = 5;

    /** Every detail the priest can edit. Name, mobile number and email are the team's to change. */
    public const DETAILS = [
        'photo' => 'Photo',
        'location' => 'City or area',
        'experience_years' => 'Years of experience',
        'specialization' => 'Main specialization',
        'languages' => 'Languages',
        'bio' => 'A few lines about you',
        'services' => 'Poojas and prices',
        'times' => 'Available days and times',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'attempts' => 'integer',
            'opened_at' => 'datetime',
            'details' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function priest(): BelongsTo
    {
        return $this->belongsTo(PujariProfile::class, 'pujari_profile_id');
    }

    /** False when the code reached a server before its table did. */
    public static function available(): bool
    {
        static $ok = null;

        try {
            return $ok ??= Schema::hasTable('priest_updates');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Details nobody has filled in yet.
     *
     * @return array<int, string> keys of DETAILS
     */
    public static function missing(PujariProfile $priest): array
    {
        return array_keys(array_filter([
            'photo' => blank($priest->user?->profile?->profile_photo),
            'location' => blank($priest->location),
            'experience_years' => $priest->experience_years === null,
            'specialization' => blank($priest->experiences()->pluck('title')->filter()->first()),
            'languages' => !$priest->languages()->exists(),
            'bio' => blank($priest->bio),
            'services' => !$priest->services()->exists(),
            'times' => !$priest->availabilities()->exists(),
        ]));
    }

    /** Makes a new link and gives its secret part, once. An earlier link of this priest stops working. */
    public static function issue(PujariProfile $priest, ?int $by = null): string
    {
        $token = Str::random(40);

        self::query()->updateOrCreate(['pujari_profile_id' => $priest->getKey()], [
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::LINK_DAYS),
            'attempts' => 0,
            'opened_at' => null,
            'created_by' => $by,
        ]);

        return $token;
    }

    /** The row of a link that still works, or null. */
    public static function findByToken(string $token): ?self
    {
        if (!self::available()) {
            return null;
        }

        $update = self::query()->where('token_hash', hash('sha256', $token))->first();

        return $update?->linkWorks() && $update->priest ? $update : null;
    }

    public function linkWorks(): bool
    {
        return $this->token_hash !== null && $this->expires_at?->isFuture() && $this->attempts < self::MAX_ATTEMPTS;
    }

    /** Changes whenever the priest sends something else, so the team never accepts what they have not seen. */
    public function version(): string
    {
        return sha1($this->submitted_at?->timestamp . '|' . $this->getRawOriginal('details'));
    }
}
