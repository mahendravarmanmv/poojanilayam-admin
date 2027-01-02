<?php

namespace App\Services\Priests;

use App\Models\Pooja;
use App\Models\PujariProfile;
use App\Models\PujariService;
use App\Models\PujariServicePackage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The poojas a priest performs, chosen from the central list, each with the priest's own price packages.
 * Used by the registration form, the private update link and the priest pages of the admin panel.
 *
 * A pooja that is missing from the list is saved as a request (poojas.status "pending") together with the
 * priest's packages. Nobody sees either until the team approves the pooja in the admin panel.
 *
 * The same class lives in the website and admin repos; keep both copies in step.
 */
class PriestPoojas
{
    public const PENDING = 'pending';

    public const REJECTED = 'rejected';

    public const MAX_PACKAGES = 6;

    /** Minutes a pooja can take, as offered in the forms. */
    public const DURATIONS = [
        30 => '30 minutes', 45 => '45 minutes', 60 => '1 hour', 90 => '1½ hours', 120 => '2 hours', 150 => '2½ hours',
        180 => '3 hours', 240 => '4 hours', 300 => '5 hours', 360 => '6 hours', 480 => '8 hours',
    ];

    public const NOTICE = 'Your newly submitted pooja and pricing packages will be reviewed by the admin. They will become available only after admin approval.';

    /** Poojas a priest can choose, by category: ['Homam' => [12 => 'Ganapathi Homam'], ...]. */
    public static function choices(): array
    {
        return Pooja::query()->with('category:id,name')->where('is_active', true)->where('status', 'active')->orderBy('name')
            ->get(['id', 'name', 'pooja_category_id'])
            ->groupBy(fn (Pooja $pooja) => $pooja->category?->name ?? 'Other poojas')
            ->sortKeysUsing(fn ($a, $b) => [$a === 'Other poojas', $a] <=> [$b === 'Other poojas', $b])
            ->map(fn ($poojas) => $poojas->pluck('name', 'id')->all())
            ->all();
    }

    /** "Ganapathi  Homam" and "ganapathi-homam" are the same name; "pooja" and "puja" too. */
    public static function key(string $name): string
    {
        return str_replace('puja', 'pooja', preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($name))) ?: Str::lower(trim($name)));
    }

    /** A saved service as one form row. */
    public static function row(PujariService $service): array
    {
        return [
            'id' => $service->id,
            'pooja_id' => $service->pooja_id,
            'name' => (string) $service->service_name,
            'duration' => (int) $service->duration_minutes,
            'packages' => $service->offers()->map(fn (PujariServicePackage $package) => [
                'type' => $package->type,
                'title' => $package->title,
                'price' => $package->price + 0,
                'discount' => $package->discount_price === null ? null : $package->discount_price + 0,
                'description' => (string) $package->description,
                'samagri' => (bool) $package->includes_samagri,
            ])->values()->all(),
        ];
    }

    /** A row sent through the update link before packages existed gets one "Standard" package. */
    public static function upgrade(array $row): array
    {
        return isset($row['packages']) ? $row : [
            'id' => $row['id'] ?? null,
            'pooja_id' => null,
            'name' => (string) ($row['name'] ?? ''),
            'duration' => (int) ($row['duration'] ?? 60),
            'packages' => [['type' => 'standard', 'title' => 'Standard', 'price' => ($row['price'] ?? 0) + 0, 'discount' => null, 'description' => '', 'samagri' => false]],
        ] + (empty($row['id']) ? ['new' => true] : []);
    }

    /**
     * The form values for a row: "pooja" is an id from the list, "new" for a missing pooja,
     * or "keep" for a name saved before the central list existed.
     */
    public static function formRow(array $row): array
    {
        $isNew = ! empty($row['new']);

        return [
            'id' => $row['id'] ?? null,
            'pooja' => $isNew ? 'new' : (string) ($row['pooja_id'] ?: 'keep'),
            'new_name' => $isNew ? $row['name'] : '',
            'name' => $isNew ? '' : $row['name'],
            'duration' => (string) $row['duration'],
            'packages' => array_map(fn ($package) => [
                'type' => $package['type'],
                'title' => $package['type'] === 'custom' ? $package['title'] : '',
                'price' => (string) $package['price'],
                'discount' => (string) $package['discount'],
                'description' => $package['description'],
                'samagri' => $package['samagri'] ? '1' : '',
            ], $row['packages']),
        ];
    }

    /** What was typed, cleaned: spaces, rows and packages left empty. Merge it back so errors match the rows shown again. */
    public static function tidy(mixed $rows): mixed
    {
        if (! is_array($rows)) {
            return $rows;
        }

        $text = fn ($value) => is_scalar($value) ? trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '') : '';

        return collect($rows)->filter(fn ($row) => is_array($row))
            ->map(function (array $row) use ($text) {
                $packages = collect(is_array($row['packages'] ?? null) ? $row['packages'] : [])->filter(fn ($package) => is_array($package))
                    ->map(fn (array $package) => [
                        'type' => $text($package['type'] ?? ''),
                        'title' => $text($package['title'] ?? ''),
                        'price' => $text($package['price'] ?? ''),
                        'discount' => $text($package['discount'] ?? ''),
                        'description' => $text($package['description'] ?? ''),
                        'samagri' => $text($package['samagri'] ?? ''),
                    ])->values();
                $filled = $packages->filter(fn ($package) => $package['price'] . $package['discount'] . $package['title'] . $package['description'] !== '')->values();

                return [
                    'id' => $text($row['id'] ?? ''),
                    'pooja' => $text($row['pooja'] ?? ''),
                    'new_name' => $text($row['new_name'] ?? ''),
                    'name' => $text($row['name'] ?? ''),
                    'duration' => $text($row['duration'] ?? ''),
                    'packages' => ($filled->isEmpty() ? $packages->take(1) : $filled)->all(),
                    'filled' => $filled->isNotEmpty(),
                ] + array_map($text, array_intersect_key($row, ['active' => 1, 'description' => 1]));
            })
            // A new row left empty is dropped; an emptied saved pooja is a mistake to point out.
            ->filter(fn ($row) => $row['id'] !== '' || $row['pooja'] !== '' || $row['new_name'] !== '' || $row['filled'])
            ->map(fn ($row) => array_diff_key($row, ['filled' => 1]))
            ->values()->all();
    }

    /**
     * What is wrong with tidied rows, as ['services.0.pooja' => ['message'], ...] (a message bag counts only lists).
     *
     * @param  array<int, int>  $durations  allowed minutes
     */
    public static function errors(array $rows, array $durations, ?PujariProfile $priest = null): array
    {
        $errors = [];
        $names = Pooja::query()->where('is_active', true)->where('status', 'active')->pluck('name', 'id')->all();
        $saved = $priest ? $priest->services()->with('pooja:id,name')->get()->keyBy('id') : collect();
        $money = fn (string $value) => preg_match('/^\d{1,6}(\.\d{1,2})?$/', $value) === 1 && (float) $value >= 1;
        $clean = fn (string $value) => preg_match('/https?:|www\.|[<>]/i', $value) !== 1;
        $used = [];

        foreach ($rows as $i => $row) {
            $at = "services.{$i}";
            $service = $saved->get((int) $row['id']);
            $name = null;

            if ($row['pooja'] === 'new') {
                if (mb_strlen($row['new_name']) < 3 || mb_strlen($row['new_name']) > 150 || ! $clean($row['new_name']) || ! preg_match('/\p{L}/u', $row['new_name'])) {
                    $errors["{$at}.new_name"] = 'Please enter the pooja name.';
                } else {
                    $name = $row['new_name'];
                }
            } elseif ($row['pooja'] === 'keep' && $service && ! $service->pooja_id) {
                $name = $service->service_name;
            } elseif (isset($names[$row['pooja']])) {
                $name = $names[$row['pooja']];
            } elseif ($service?->pooja_id && (string) $service->pooja_id === $row['pooja']) {
                $name = $service->pooja?->name ?? $service->service_name; // waiting for approval, or hidden by the team
            } else {
                $errors["{$at}.pooja"] = 'Please choose a pooja from the list.';
            }

            if ($name !== null) {
                if (isset($used[self::key($name)])) {
                    $errors[$at . ($row['pooja'] === 'new' ? '.new_name' : '.pooja')] = 'This pooja is already in your list. Add another package to it instead.';
                }
                $used[self::key($name)] = true;
            }

            if (! in_array($row['duration'], array_map('strval', $durations), true)) {
                $errors["{$at}.duration"] = 'Please choose how long it takes.';
            }

            if (! $row['packages']) {
                $errors["{$at}.packages"] = 'Please add at least one price package.';
            } elseif (count($row['packages']) > self::MAX_PACKAGES) {
                $errors["{$at}.packages"] = 'You can add up to ' . self::MAX_PACKAGES . ' packages for one pooja.';
            }

            $titles = [];
            foreach ($row['packages'] as $j => $package) {
                $in = "{$at}.packages.{$j}";
                if (! isset(PujariServicePackage::TYPES[$package['type']])) {
                    $errors["{$in}.type"] = 'Please choose the package type.';
                } elseif ($package['type'] === 'custom' && (mb_strlen($package['title']) < 2 || mb_strlen($package['title']) > 60 || ! $clean($package['title']))) {
                    $errors["{$in}.title"] = 'Please enter a name for this package.';
                } else {
                    $title = Str::lower(self::package($package)['title']);
                    if (isset($titles[$title])) {
                        $errors[$in . ($package['type'] === 'custom' ? '.title' : '.type')] = 'You already have a package with this name.';
                    }
                    $titles[$title] = true;
                }
                if (! $money($package['price'])) {
                    $errors["{$in}.price"] = 'Please enter the price in rupees.';
                }
                if ($package['discount'] !== '' && (! $money($package['discount']) || (float) $package['discount'] >= (float) $package['price'])) {
                    $errors["{$in}.discount"] = 'The discount price must be lower than the price.';
                }
                if (mb_strlen($package['description']) > 500 || ! $clean($package['description'])) {
                    $errors["{$in}.description"] = 'Please use up to 500 letters, without links.';
                }
            }
        }

        return array_map(fn ($message) => [$message], $errors);
    }

    /** Checked form rows as plain values, in the same shape as row(). "new" marks a pooja missing from the list. */
    public static function values(array $rows, ?PujariProfile $priest = null): array
    {
        $names = Pooja::query()->whereIn('id', array_filter(array_column($rows, 'pooja'), 'is_numeric'))->pluck('name', 'id');
        $listed = in_array('new', array_column($rows, 'pooja'), true)
            ? Pooja::query()->where('is_active', true)->where('status', 'active')->pluck('name', 'id')
            : collect();
        $saved = $priest ? $priest->services()->pluck('service_name', 'id') : collect();

        return array_map(function (array $row) use ($names, $listed, $saved) {
            // A "new" name that is in the list after all is simply that pooja.
            if ($row['pooja'] === 'new' && ($found = $listed->search(fn ($name) => self::key($name) === self::key($row['new_name'])))) {
                $row['pooja'] = (string) $found;
                $names[$found] = $listed[$found];
            }
            $chosen = is_numeric($row['pooja']);

            return [
                'id' => $saved->has((int) $row['id']) ? (int) $row['id'] : null,
                'pooja_id' => $chosen ? (int) $row['pooja'] : null,
                'name' => $chosen ? (string) ($names[(int) $row['pooja']] ?? '') : ($row['pooja'] === 'new' ? $row['new_name'] : (string) $saved->get((int) $row['id'])),
                'duration' => (int) $row['duration'],
                'packages' => array_map([self::class, 'package'], $row['packages']),
            ] + ($row['pooja'] === 'new' ? ['new' => true] : []) + array_intersect_key($row, ['active' => 1, 'description' => 1]);
        }, array_values($rows));
    }

    private static function package(array $package): array
    {
        // A custom name that is one of the usual names becomes that type, so names stay the same everywhere.
        $custom = $package['type'] === 'custom';
        $usual = $custom ? Str::lower(trim(preg_replace('/\s*package$/i', '', $package['title']) ?? '')) : $package['type'];
        $type = in_array($usual, ['basic', 'standard', 'premium'], true) ? $usual : 'custom';

        return [
            'type' => $type,
            'title' => $type === 'custom' ? $package['title'] : PujariServicePackage::TYPES[$type],
            'price' => (float) $package['price'] + 0,
            'discount' => $package['discount'] === '' ? null : (float) $package['discount'] + 0,
            'description' => $package['description'],
            'samagri' => $package['samagri'] === '1',
        ];
    }

    /**
     * Saves rows of values() for a priest. Rows not mentioned stay as they are.
     *
     * @param  array<int, int>  $removed  service ids to take away
     * @return array<int, string> names of poojas that now wait for approval
     */
    public static function save(PujariProfile $priest, array $rows, array $removed = []): array
    {
        return DB::transaction(function () use ($priest, $rows, $removed) {
            $waiting = [];
            $removed && self::remove($priest, $removed);
            $next = (int) $priest->services()->max('sort_order') + 1;

            foreach (array_values($rows) as $row) {
                $row = self::upgrade($row);
                $service = $row['id'] ? $priest->services()->find($row['id']) : null;
                $pooja = match (true) {
                    ! empty($row['new']) => self::request($row['name'], $priest),
                    (bool) $row['pooja_id'] => Pooja::query()->find($row['pooja_id']),
                    default => $service?->pooja,
                };
                // The same pooja offered earlier and taken away since is brought back, with its bookings.
                $service ??= $pooja ? $priest->services()->where('pooja_id', $pooja->id)->first() : null;
                $isPending = in_array($pooja?->status, [self::PENDING, self::REJECTED], true);

                $values = [
                    'pooja_id' => $pooja?->id ?? $service?->pooja_id,
                    'service_name' => Str::limit($pooja?->name ?? ($row['name'] ?: $service?->service_name), 150, ''),
                    'duration_minutes' => $row['duration'],
                    'price' => min(array_map(fn ($package) => $package['discount'] ?? $package['price'], $row['packages'])),
                    'is_active' => ! $isPending && ($row['active'] ?? '1') === '1',
                ] + (isset($row['description']) ? ['description' => $row['description'] ?: null] : []);

                if ($service) {
                    $service->update($values);
                } else {
                    $service = $priest->services()->create($values + ['sort_order' => $next++]);
                }
                self::savePackages($service, $row['packages']);

                if ($isPending) {
                    $waiting[] = $pooja->name;
                }
            }

            return $waiting;
        });
    }

    /** Kept packages keep their ids, so a devotee who is part-way through booking one is not disturbed. */
    private static function savePackages(PujariService $service, array $packages): void
    {
        $service->packages()->whereNotIn('title', array_column($packages, 'title'))->delete();
        foreach (array_values($packages) as $order => $package) {
            PujariServicePackage::query()->updateOrCreate(['pujari_service_id' => $service->id, 'title' => $package['title']], [
                'type' => $package['type'],
                'price' => $package['price'],
                'discount_price' => $package['discount'],
                'description' => $package['description'] ?: null,
                'includes_samagri' => $package['samagri'],
                'sort_order' => $order,
            ]);
        }
        $service->unsetRelation('packages');
    }

    /**
     * Minutes this priest takes for a pooja, from the priest's own list. Null when it is not there.
     * Of several typed names that fit, the longest time counts, so the priest's diary is never too short.
     */
    public static function minutes(Pooja $pooja, PujariProfile $priest): ?int
    {
        $own = $priest->services->where('is_active', true);
        $service = $own->firstWhere('pooja_id', $pooja->id)
            ?? $own->whereNull('pooja_id')->filter(fn (PujariService $service) => self::samePooja($pooja->name, $service->service_name))->sortByDesc('duration_minutes')->first();

        return $service?->duration_minutes ?: null;
    }

    /**
     * Priests type their services freely ("Grah Pravesh", "Griha Pravesham"), so names are compared
     * by their consonants, without the word pooja. Every word of the pooja must be found.
     */
    public static function samePooja(string $pooja, string $service): bool
    {
        $words = function (string $name): array {
            $name = strtr(Str::lower(Str::ascii($name)) . ' ', ['havan' => 'homam', 'homa ' => 'homam ', 'x' => 'ks', 'w' => 'v']);
            $list = array_diff(preg_split('/[^a-z]+/', $name, -1, PREG_SPLIT_NO_EMPTY), ['pooja', 'puja', 'poojan', 'pujan', 'sri', 'shri', 'the']);

            return array_values(array_unique(array_filter(array_map(
                fn ($word) => $word[0] . preg_replace('/[aeiouh]+/', '', substr($word, 1)), $list))));
        };
        $offered = $words($service);
        $wanted = $words($pooja);

        return $wanted !== [] && collect($wanted)->every(fn ($word) => collect($offered)->contains(fn ($other) => $word === $other
            || (min(strlen($word), strlen($other)) >= 3 && (str_starts_with($word, $other) || str_starts_with($other, $word)))));
    }

    /** Takes poojas away from a priest. One with bookings is only switched off, so the bookings keep their details. */
    public static function remove(PujariProfile $priest, array $ids): void
    {
        foreach ($priest->services()->with('pooja')->whereIn('id', $ids)->get() as $service) {
            $pooja = $service->pooja;
            $booked = DB::table('priest_bookings')->where('pujari_service_id', $service->id)->exists();
            $booked ? $service->update(['is_active' => false]) : $service->delete();

            // A request nobody else is waiting for goes with it.
            if ($pooja?->status === self::PENDING && ! PujariService::query()->where('pooja_id', $pooja->id)->exists()) {
                $pooja->forceDelete();
            }
        }
    }

    /** The pooja with this name: from the list, one already waiting, or a new request for the team. */
    public static function request(string $name, ?PujariProfile $priest = null): Pooja
    {
        $key = self::key($name);
        $same = Pooja::query()->where(fn ($query) => $query
            ->where(fn ($listed) => $listed->where('status', 'active')->where('is_active', true))
            ->orWhere('status', self::PENDING))->get()
            ->filter(fn (Pooja $pooja) => self::key($pooja->name) === $key)
            ->sortByDesc('is_active')->first();

        if ($same) {
            return $same;
        }

        do {
            $code = 'PJ-' . Str::upper(Str::random(8));
        } while (Pooja::withTrashed()->where('pooja_code', $code)->exists());

        $pooja = new Pooja([
            'pooja_code' => $code,
            'name' => Str::limit($name, 150, ''),
            'slug' => self::slug($name),
            'status' => self::PENDING,
            'is_active' => false,
            'is_featured' => false,
        ]);
        $pooja->requested_by_pujari_id = $priest?->id;
        $pooja->save();

        return $pooja;
    }

    /** A free page address for a pooja name. */
    public static function slug(string $name, ?int $exceptId = null): string
    {
        $base = Str::limit(Str::slug($name) ?: 'pooja', 200, '');
        $slug = $base;
        for ($i = 1; Pooja::withTrashed()->where('slug', $slug)->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
