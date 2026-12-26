<?php

namespace App\Services\Admin;

use App\Models\Language;
use App\Models\PriestUpdate;
use App\Models\PujariProfile;
use Carbon\Carbon;

/** What a priest sent through their private link: shown old beside new, and saved when the team accepts it. */
class PriestChanges
{
    private const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];

    /**
     * One entry per changed detail.
     *
     * @return array<string, array{label: string, old: array<int, string>, new: array<int, string>}>
     */
    public static function compare(PujariProfile $priest, array $details): array
    {
        $rows = [];

        foreach (array_intersect_key(PriestUpdate::DETAILS, $details) as $key => $label) {
            $new = $details[$key];
            [$old, $new] = match ($key) {
                'photo' => [[(string) $priest->user?->profile?->profile_photo], [$new]],
                'experience_years' => [[$priest->experience_years === null ? '' : $priest->experience_years . ' years'], [$new . ' years']],
                'specialization' => [[(string) $priest->experiences()->orderBy('id')->value('title')], [$new]],
                'languages' => [self::languages($priest->languages()->pluck('language_id')->all()), self::languages($new)],
                'services' => self::services($priest, $new),
                'times' => [self::savedTimes($priest), self::times($new)],
                default => [[(string) $priest->{$key}], [(string) $new]],
            };
            $rows[$key] = ['label' => $label, 'old' => array_filter($old, 'filled') ?: ['Not given'], 'new' => array_filter($new, 'filled') ?: ['Emptied by the priest']];
        }

        return $rows;
    }

    /** Saves the given details on the priest's profile. Call inside a transaction. */
    public static function apply(PujariProfile $priest, array $details): void
    {
        $priest->update(array_map(
            fn ($value) => $value === '' ? null : $value,
            array_intersect_key($details, array_flip(['location', 'experience_years', 'bio'])),
        ));

        $experience = array_filter([
            'title' => $details['specialization'] ?? null,
            'experience_years' => $details['experience_years'] ?? null,
        ], fn ($value) => $value !== null);
        if ($experience) {
            $first = $priest->experiences()->orderBy('id')->first();
            if ($first) {
                $first->update($experience);
            } elseif (isset($experience['title'])) {
                $priest->experiences()->create($experience + ['experience_years' => $priest->experience_years, 'is_current' => true]);
            }
        }

        if (isset($details['photo']) && $priest->user) {
            $priest->user->profile()->updateOrCreate([], ['profile_photo' => $details['photo']]
                + ($priest->user->profile ? [] : ['display_name' => $priest->display_name]));
        }

        if (isset($details['languages'])) {
            $ids = Language::query()->whereKey($details['languages'])->pluck('id');
            $priest->languages()->whereNotIn('language_id', $ids)->delete();
            $kept = $priest->languages()->pluck('language_id');
            $ids->diff($kept)->each(fn ($id) => $priest->languages()->create(['language_id' => $id]));
        }

        if (isset($details['services'])) {
            self::applyServices($priest, $details['services']);
        }

        if (isset($details['times'])) {
            // Weekly free times are replaced. Single dates and blocked times set by the team stay.
            $priest->availabilities()->where('availability_type', 'recurring')->where('status', 'available')->delete();
            foreach ($details['times']['days'] as $day) {
                foreach ($details['times']['windows'] as [$from, $to]) {
                    $priest->availabilities()->create([
                        'availability_type' => 'recurring', 'day_of_week' => $day, 'start_time' => $from . ':00',
                        'end_time' => $to . ':00', 'status' => 'available', 'timezone' => 'Asia/Kolkata',
                    ]);
                }
            }
        }
    }

    private static function applyServices(PujariProfile $priest, array $services): void
    {
        $order = (int) $priest->services()->max('sort_order');

        foreach ($services['rows'] as $row) {
            $values = ['service_name' => $row['name'], 'price' => $row['price'], 'duration_minutes' => $row['duration'], 'is_active' => true];
            // A "new" pooja the priest had before (now hidden) is switched on again instead of saved twice.
            $service = $row['id'] ? $priest->services()->find($row['id']) : $priest->services()->where('service_name', $row['name'])->first();
            $service ? $service->update($values) : $priest->services()->create($values + ['sort_order' => ++$order]);
        }

        // Hidden, not deleted: earlier bookings keep their pooja and the team can switch it on again.
        $priest->services()->whereKey($services['removed'])->update(['is_active' => false]);
    }

    /** @return array{0: array<int, string>, 1: array<int, string>} */
    private static function services(PujariProfile $priest, array $services): array
    {
        $line = fn ($name, $price, $minutes) => $name . ', ₹' . number_format((float) $price, (float) $price == floor((float) $price) ? 0 : 2) . ', ' . $minutes . ' min';
        $saved = $priest->services()->get()->keyBy('id');
        $old = $new = [];

        // The same position on both sides is the same pooja, so a changed price is easy to see.
        foreach ($services['rows'] as $row) {
            $before = $row['id'] ? $saved->get($row['id']) : null;
            $old[] = $before ? $line($before->service_name, $before->price, $before->duration_minutes) : 'New pooja';
            $new[] = $line($row['name'], $row['price'], $row['duration']);
        }
        foreach ($services['removed'] as $id) {
            if ($before = $saved->get($id)) {
                $old[] = $line($before->service_name, $before->price, $before->duration_minutes);
                $new[] = 'Removed';
            }
        }

        return [$old, $new];
    }

    /** @return array<int, string> */
    private static function languages(array $ids): array
    {
        return [Language::query()->whereKey($ids)->orderBy('name')->pluck('name')->implode(', ')];
    }

    /** @return array<int, string> */
    private static function savedTimes(PujariProfile $priest): array
    {
        $byDay = $priest->availabilities()->where('availability_type', 'recurring')->where('status', 'available')
            ->orderBy('start_time')->get()->groupBy('day_of_week')
            ->map(fn ($rows) => $rows->map(fn ($row) => [$row->start_time, $row->end_time])->all());

        // Days with the same hours share a line.
        return $byDay->groupBy(fn ($windows) => json_encode($windows), true)
            ->map(fn ($days) => self::times(['days' => $days->keys()->all(), 'windows' => $days->first()])[0])->values()->all();
    }

    /** @return array<int, string> */
    private static function times(array $times): array
    {
        $days = count($times['days']) === 7 ? 'Every day' : implode(', ', array_intersect_key(self::DAYS, array_flip($times['days'])));
        $clock = fn ($time) => Carbon::parse($time)->format('g:i A');

        return [$days . ': ' . implode(' and ', array_map(fn ($window) => $clock($window[0]) . ' to ' . $clock($window[1]), $times['windows']))];
    }

    /** Removes a photo the priest uploaded, or one it replaced. Only files in the website's priest folder. */
    public static function deletePhoto(?string $path): void
    {
        if (preg_match('#^images/priests/[\w.-]+$#', (string) $path)) {
            $configured = (string) config('store.frontend_public_path');
            $isAbsolute = preg_match('#^([/\\\\]|[A-Za-z]:[/\\\\])#', $configured) === 1;
            $public = $configured === '' ? public_path() : ($isAbsolute ? $configured : base_path($configured));
            $file = rtrim($public, '/\\') . DIRECTORY_SEPARATOR . $path;
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /** Clears what the priest sent, after the team decided. The link itself keeps working. */
    public static function clear(PriestUpdate $update, ?int $by): void
    {
        $update->update(['details' => null, 'submitted_at' => null, 'reviewed_at' => now(), 'reviewed_by' => $by]);
    }

    /** The row to decide on, locked, or null when the priest sent something else meanwhile. */
    public static function lock(PujariProfile $priest, string $version): ?PriestUpdate
    {
        $update = PriestUpdate::query()->where('pujari_profile_id', $priest->id)->lockForUpdate()->first();

        return $update?->details && hash_equals($update->version(), $version) ? $update : null;
    }
}
