<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Gives a priest a unique web address (slug) such as "sri-narasimha-shastry".
 *
 * The slug is made from the display name the first time the priest is saved and
 * then stays the same, so shared and indexed links keep working if the name is
 * edited later. The same trait lives in the website and admin repos (they share
 * the pujari_profiles table); keep both copies in step.
 */
trait HasPriestSlug
{
    /** Words already used by other /priests/... routes. */
    private static array $reservedPriestSlugs = ['wishlist', 'booking'];

    /** Whether the slug column exists yet (code can reach a server before its migration). */
    private static ?bool $priestSlugColumn = null;

    public static function hasPriestSlugColumn(): bool
    {
        return static::$priestSlugColumn ??= Schema::hasColumn((new static)->getTable(), 'slug');
    }

    /**
     * The address to link to: the slug, or the priest number while a priest has
     * no slug yet. Old-style addresses still open the page, so links never break.
     */
    public function getPublicSlugAttribute(): string
    {
        return (string) ($this->slug ?: $this->pujari_number ?: $this->getKey());
    }

    protected static function bootHasPriestSlug(): void
    {
        static::saving(function ($priest) {
            if (blank($priest->slug) && static::hasPriestSlugColumn()) {
                $priest->slug = static::uniquePriestSlug(
                    (string) $priest->display_name,
                    (string) $priest->pujari_number,
                    $priest->getKey()
                );
            }
        });
    }

    public static function uniquePriestSlug(string $name, string $fallback = '', $ignoreId = null): string
    {
        $base = trim(Str::limit(Str::slug($name), 150, ''), '-')
            ?: trim(Str::slug($fallback), '-')
            ?: 'priest';

        $slug = $base;

        for ($i = 2; static::priestSlugTaken($slug, $ignoreId); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    private static function priestSlugTaken(string $slug, $ignoreId): bool
    {
        if (in_array($slug, self::$reservedPriestSlugs, true)) {
            return true;
        }

        // Soft-deleted priests keep their slug, so it is never handed to someone else.
        return static::query()->withoutGlobalScopes()->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();
    }

    /**
     * Finds a priest by slug within $query. Old addresses (display name with
     * spaces, priest number, or the hyphenated name) are still accepted, so
     * callers can redirect them to the slug address.
     */
    public static function findBySlugOrLegacy(Builder $query, string $value): ?static
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $bySlug = static::hasPriestSlugColumn() ? (clone $query)->where('slug', $value)->first() : null;

        return $bySlug
            ?? (clone $query)->where(function ($q) use ($value) {
                $q->where('display_name', $value)
                    ->orWhere('pujari_number', $value)
                    ->orWhereRaw("LOWER(REPLACE(display_name, ' ', '-')) = ?", [mb_strtolower($value)]);
            })->orderBy('id')->first();
    }
}
