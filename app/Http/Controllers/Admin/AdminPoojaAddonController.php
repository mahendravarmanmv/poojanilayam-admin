<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Pooja;
use App\Models\PoojaExtra;
use App\Models\PoojaExtraOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pooja add-ons (extra sevas such as Annadanam or prasadam delivery).
 * One add-on group per row in pooja_extras, its priced items in pooja_extra_options.
 * The website booking page lists every active item of every active group of the pooja.
 */
class AdminPoojaAddonController extends Controller
{
    public function index(Request $request)
    {
        $addons = PoojaExtra::query()
            ->with(['pooja:id,name,slug', 'options' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->withCount(['options as active_options_count' => fn ($q) => $q->where('is_active', true)])
            ->when($request->filled('pooja_id'), fn ($q) => $q->where('pooja_id', (int) $request->input('pooja_id')))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . trim((string) $request->input('q')) . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)
                    ->orWhereHas('options', fn ($o) => $o->where('name', 'like', $term))
                    ->orWhereHas('pooja', fn ($p) => $p->where('name', 'like', $term)));
            })
            ->orderBy(Pooja::select('name')->whereColumn('poojas.id', 'pooja_extras.pooja_id'))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $poojas = $this->poojaOptions();

        return view('admin.pooja-addons.index', compact('addons', 'poojas'));
    }

    public function create(Request $request)
    {
        $addon = new PoojaExtra([
            'pooja_id' => $request->integer('pooja_id') ?: null,
            'name' => 'Offerings',
            'is_active' => true,
        ]);
        $poojas = $this->poojaOptions();

        return view('admin.pooja-addons.create', compact('addon', 'poojas'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $addon = DB::transaction(function () use ($data) {
            $addon = PoojaExtra::create([
                'pooja_id' => $data['pooja_id'],
                'name' => $data['name'],
                'code' => $this->groupCode((int) $data['pooja_id'], $data['name']),
                'description' => $data['description'] ?? null,
                'selection_type' => 'multiple',
                'is_required' => false,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);

            $this->syncOptions($addon, $data['options']);

            return $addon;
        });

        return redirect()->route('admin.pooja-addons.index', ['pooja_id' => $addon->pooja_id])
            ->with('success', "Add-ons \"{$addon->name}\" saved.");
    }

    public function edit(PoojaExtra $addon)
    {
        $addon->load(['options' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')]);
        $usedOptionIds = DB::table('booking_extras')
            ->whereIn('pooja_extra_option_id', $addon->options->pluck('id'))
            ->distinct()
            ->pluck('pooja_extra_option_id')
            ->all();
        $poojas = $this->poojaOptions();

        return view('admin.pooja-addons.edit', compact('addon', 'poojas', 'usedOptionIds'));
    }

    public function update(Request $request, PoojaExtra $addon)
    {
        $data = $this->validated($request, $addon);

        DB::transaction(function () use ($addon, $data) {
            $movedToPooja = (int) $data['pooja_id'] !== (int) $addon->pooja_id;

            $addon->update([
                'pooja_id' => $data['pooja_id'],
                'name' => $data['name'],
                'code' => $movedToPooja ? $this->groupCode((int) $data['pooja_id'], $data['name']) : $addon->code,
                'description' => $data['description'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);

            $this->syncOptions($addon, $data['options']);
        });

        return redirect()->route('admin.pooja-addons.index', ['pooja_id' => $addon->pooja_id])
            ->with('success', "Add-ons \"{$addon->name}\" updated.");
    }

    public function toggleStatus(PoojaExtra $addon)
    {
        $addon->update(['is_active' => ! $addon->is_active]);

        return back()->with('success', $addon->is_active
            ? "\"{$addon->name}\" is now shown on the booking page."
            : "\"{$addon->name}\" is now hidden from the booking page.");
    }

    public function destroy(PoojaExtra $addon)
    {
        $name = $addon->name;

        DB::transaction(function () use ($addon) {
            $used = DB::table('booking_extras')->where('pooja_extra_id', $addon->id)->exists();

            if ($used) {
                // Past bookings keep pointing at these rows: hide them instead of removing them.
                $addon->options()->update(['is_active' => false]);
                $addon->update(['is_active' => false]);
                $addon->delete();

                return;
            }

            $addon->options()->delete();
            $addon->forceDelete();
        });

        return redirect()->route('admin.pooja-addons.index')->with('success', "Add-ons \"{$name}\" deleted.");
    }

    private function validated(Request $request, ?PoojaExtra $addon = null): array
    {
        // Drop empty rows the admin added but did not fill in.
        $options = collect($request->input('options', []))
            ->filter(fn ($row) => is_array($row) && (trim((string) ($row['name'] ?? '')) !== '' || ($row['price'] ?? '') !== '' || ! empty($row['id'])))
            ->values()
            ->all();
        $request->merge(['options' => $options]);

        return $request->validate([
            'pooja_id' => ['required', 'integer', 'exists:poojas,id'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'options' => ['required', 'array', 'min:1', 'max:30'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['required', 'string', 'max:150'],
            'options.*.description' => ['nullable', 'string', 'max:500'],
            'options.*.price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'options.*.is_active' => ['nullable', 'boolean'],
        ], [
            'options.required' => 'Add at least one item with a name and price.',
            'options.*.name.required' => 'Each item needs a name.',
            'options.*.price.required' => 'Each item needs a price.',
        ], [
            'pooja_id' => 'pooja',
            'name' => 'group name',
        ]);
    }

    /**
     * Update items in place (their IDs are stored on bookings), add new ones, and remove the rest.
     * Items already used in a booking are hidden rather than deleted.
     */
    private function syncOptions(PoojaExtra $addon, array $rows): void
    {
        $currencyId = Currency::query()->where('code', 'INR')->value('id');
        $existing = $addon->options()->get()->keyBy('id');
        $keptIds = [];

        foreach (array_values($rows) as $index => $row) {
            $attributes = [
                'name' => trim($row['name']),
                'description' => filled($row['description'] ?? null) ? trim($row['description']) : null,
                'price' => round((float) $row['price'], 2),
                'currency_id' => $currencyId,
                'sort_order' => $index,
                'is_active' => (bool) ($row['is_active'] ?? false),
            ];

            $option = ! empty($row['id']) ? $existing->get((int) $row['id']) : null;

            if ($option) {
                $option->update($attributes);
            } else {
                $option = $addon->options()->create($attributes + [
                    'code' => $this->optionCode($addon, $attributes['name']),
                    'is_default' => false,
                ]);
            }

            $keptIds[] = $option->id;
        }

        $removed = $existing->keys()->diff($keptIds);

        if ($removed->isEmpty()) {
            return;
        }

        $used = DB::table('booking_extras')->whereIn('pooja_extra_option_id', $removed)->pluck('pooja_extra_option_id')->unique();

        PoojaExtraOption::query()->whereIn('id', $used)->update(['is_active' => false]);
        PoojaExtraOption::query()->whereIn('id', $removed->diff($used))->delete();
    }

    private function groupCode(int $poojaId, string $name): string
    {
        $base = Str::upper(Str::limit(Str::slug($name, '_'), 40, '')) ?: 'ADDON';
        $code = $base;
        $n = 2;

        while (PoojaExtra::withTrashed()->where('pooja_id', $poojaId)->where('code', $code)->exists()) {
            $code = $base . '_' . $n++;
        }

        return $code;
    }

    private function optionCode(PoojaExtra $addon, string $name): string
    {
        $base = Str::upper(Str::limit(Str::slug($name, '_'), 40, '')) ?: 'ITEM';
        $code = $base;
        $n = 2;

        while (PoojaExtraOption::query()->where('pooja_extra_id', $addon->id)->where('code', $code)->exists()) {
            $code = $base . '_' . $n++;
        }

        return $code;
    }

    private function poojaOptions()
    {
        return Pooja::query()->orderBy('name')->get(['id', 'name', 'is_active']);
    }
}
