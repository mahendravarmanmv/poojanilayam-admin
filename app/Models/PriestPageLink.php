<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The short address of a priest's personal page: poojago.com/karthiksharma.
 *
 * Every approved priest gets one the first time it is needed. When the admin
 * changes it, the old address stays in the table and redirects to the new one,
 * so links already shared or printed on a visiting card keep working. The same
 * class lives in the website and admin repos (they share the table); keep both
 * copies in step.
 */
class PriestPageLink extends Model
{
    public const MIN_LENGTH = 3;

    public const MAX_LENGTH = 40;

    /**
     * Names a priest can never have, written without hyphens: pages and folders
     * the website already uses, and words visitors would take for an official page.
     */
    public const RESERVED = [
        // Website addresses
        'poojas', 'digitalpooja', 'festivals', 'temples', 'priests', 'astrology', 'store', 'orders',
        'donations', 'blog', 'support', 'search', 'newsletter', 'pages', 'system', 'sitemap', 'dashboard',
        'booking', 'bookings', 'poojabooking', 'admin', 'auth', 'login', 'payments', 'joinaspriest', 'priestupdate', 'up', 'storage',
        // Folders and files in public/
        'build', 'css', 'js', 'images', 'fonts', 'favicon', 'robots', 'index', 'hot', 'vendor', 'assets', 'uploads',
        // Likely future pages and official-sounding names
        'home', 'about', 'aboutus', 'contact', 'contactus', 'help', 'faq', 'terms', 'privacy', 'refund', 'shipping',
        'disclaimer', 'careers', 'testimonials', 'register', 'signup', 'signin', 'logout', 'password', 'account',
        'profile', 'settings', 'cart', 'checkout', 'wishlist', 'products', 'product', 'shop', 'offers', 'coupons',
        'pooja', 'puja', 'pujas', 'priest', 'pandit', 'pandits', 'pujari', 'pujaris', 'astrologer', 'astrologers',
        'horoscope', 'panchang', 'panchangam', 'muhurtham', 'calendar', 'temple', 'festival', 'donate', 'donation',
        'blogs', 'news', 'events', 'gallery', 'videos', 'live', 'app', 'api', 'download', 'pricing', 'plans', 'premium',
        'partner', 'partners', 'team', 'press', 'media', 'mail', 'email', 'webmail', 'www', 'test', 'staging', 'dev',
        'wpadmin', 'wplogin', 'wpcontent', 'xmlrpc', 'phpmyadmin', 'cpanel', 'poojago', 'official', 'customer', 'customers',
        'user', 'users', 'review', 'reviews', 'feedback', 'tickets', 'invoice', 'payment', 'payu', 'webhook', 'webhooks',
    ];

    protected $fillable = ['pujari_profile_id', 'handle', 'is_current'];

    protected function casts(): array
    {
        return ['is_current' => 'boolean'];
    }

    public function priest(): BelongsTo
    {
        return $this->belongsTo(PujariProfile::class, 'pujari_profile_id');
    }

    /** "Karthik-Sharma" and "karthik sharma" are the same address: karthiksharma. */
    public static function normalize(string $value): string
    {
        return Str::slug($value, '');
    }

    /** Why $handle cannot be used, or null when its form is fine. It may still be taken. */
    public static function problemWith(string $handle): ?string
    {
        return match (true) {
            strlen($handle) < self::MIN_LENGTH => 'Use at least ' . self::MIN_LENGTH . ' English letters or numbers.',
            strlen($handle) > self::MAX_LENGTH => 'Use at most ' . self::MAX_LENGTH . ' letters.',
            !preg_match('/^[a-z][a-z0-9]*$/', $handle) => 'Start with a letter, then use only English letters and numbers.',
            in_array($handle, self::RESERVED, true) => 'This name is kept for a PoojaGo page. Please choose another.',
            default => null,
        };
    }

    /**
     * The priest's current address, created on first use once the priest is approved.
     * Null for a priest who is not approved yet, or while the table does not exist.
     */
    public static function handleFor(PujariProfile $priest): ?string
    {
        return self::whenTableExists(function () use ($priest) {
            $handle = self::currentHandle($priest);

            if ($handle !== null || $priest->verification_status !== 'approved') {
                return $handle;
            }

            foreach (self::suggestions($priest) as $candidate) {
                if (self::problemWith($candidate) !== null || self::query()->where('handle', $candidate)->exists()) {
                    continue;
                }

                try {
                    self::assign($priest, $candidate);
                } catch (UniqueConstraintViolationException) {
                    // Another request took this name a moment ago: use its result, or try the next name.
                }

                if ($handle = self::currentHandle($priest)) {
                    return $handle;
                }
            }

            return null;
        });
    }

    /** The link row for an address as typed in the browser, or null. */
    public static function findByAddress(string $value): ?self
    {
        $handle = self::normalize($value);

        return $handle === '' ? null : self::whenTableExists(fn () => self::query()->where('handle', $handle)->first());
    }

    /** Gives an address to approved priests who have none yet. True when any was created. */
    public static function createMissing(): bool
    {
        return (bool) self::whenTableExists(fn () => PujariProfile::query()
            ->where('verification_status', 'approved')
            ->where('is_active', true)
            ->whereNotExists(fn ($q) => $q->from('priest_page_links')
                ->whereColumn('priest_page_links.pujari_profile_id', 'pujari_profiles.id')
                ->where('is_current', true))
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->filter(fn (PujariProfile $priest) => self::handleFor($priest) !== null)
            ->isNotEmpty());
    }

    /** Whether another priest has, or used to have, this address. A deleted priest's address is free again. */
    public static function takenByOther(PujariProfile $priest, string $handle): bool
    {
        return self::query()->where('handle', $handle)
            ->whereNotNull('pujari_profile_id')
            ->where('pujari_profile_id', '!=', $priest->getKey())
            ->exists();
    }

    /** Makes $handle the priest's address. The previous one keeps redirecting to it. */
    public static function assign(PujariProfile $priest, string $handle): void
    {
        DB::transaction(function () use ($priest, $handle) {
            // One change at a time per priest, so there is never more than one current address.
            PujariProfile::query()->whereKey($priest->getKey())->lockForUpdate()->first();

            self::query()->where('pujari_profile_id', $priest->getKey())->update(['is_current' => false]);

            $link = self::query()->where('handle', $handle)
                ->where(fn ($q) => $q->whereNull('pujari_profile_id')->orWhere('pujari_profile_id', $priest->getKey()))
                ->first() ?? new self(['handle' => $handle]);

            $link->fill(['pujari_profile_id' => $priest->getKey(), 'is_current' => true])->save();
        });
    }

    private static function currentHandle(PujariProfile $priest): ?string
    {
        return self::query()->where('pujari_profile_id', $priest->getKey())->where('is_current', true)->value('handle');
    }

    /** karthiksharma, then karthiksharmahyderabad, then karthiksharma2, karthiksharma3 ... */
    private static function suggestions(PujariProfile $priest): \Generator
    {
        $name = trim((string) $priest->display_name);
        $plain = trim((string) preg_replace('/^((sri|shri|sree|pandit|pt|acharya)\b\.?\s*)+/i', '', $name));

        $base = self::normalize($plain) ?: self::normalize($name) ?: self::normalize((string) $priest->pujari_number);

        if (strlen($base) < self::MIN_LENGTH || !ctype_alpha($base[0])) {
            $base = 'priest' . $base;
        }

        $base = substr($base, 0, self::MAX_LENGTH - 4);

        yield $base;

        $city = self::normalize(Str::before((string) $priest->location, ','));

        if ($city !== '' && strlen($base . $city) <= self::MAX_LENGTH) {
            yield $base . $city;
        }

        for ($i = 2; $i <= 9999; $i++) {
            yield $base . $i;
        }
    }

    /** Runs $callback, or gives null when the code reached a server before its table did. */
    private static function whenTableExists(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (QueryException $e) {
            if ($e->getCode() === '42S02') {
                return null;
            }

            throw $e;
        }
    }
}
