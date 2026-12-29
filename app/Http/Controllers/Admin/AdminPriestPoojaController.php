<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pooja;
use App\Models\PoojaCategory;
use App\Models\PujariService;
use App\Services\Admin\PoojaRequests;
use App\Services\Priests\PriestPoojas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Poojas that priests typed themselves before the central list existed: the team gives each one its
 * right name, and it is linked to the pooja with that name. Old poojas nobody performs are archived.
 */
class AdminPriestPoojaController extends Controller
{
    public function index(): View
    {
        return view('admin.poojas.priest-poojas', [
            'names' => $this->unlinked(),
            'listed' => Pooja::query()->where('status', 'active')->where('is_active', true)->orderBy('name')->pluck('name'),
            'categories' => PoojaCategory::query()->orderBy('name')->get(['id', 'name']),
            'unused' => $this->unused()->with('category:id,name')->orderBy('name')->get()
                ->each(fn (Pooja $pooja) => $pooja->setAttribute('booked', DB::table('bookings')->where('pooja_id', $pooja->id)->count())),
        ]);
    }

    public function link(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rows' => ['required', 'array', 'max:300'],
            'rows.*.typed' => ['required', 'string', 'max:150'],
            'rows.*.use' => ['nullable', 'boolean'],
            'rows.*.name' => ['exclude_unless:rows.*.use,1', 'required', 'string', 'min:3', 'max:150', 'not_regex:/[<>]/'],
            'rows.*.category' => ['nullable', 'integer', Rule::exists('pooja_categories', 'id')->whereNull('deleted_at')],
        ], [
            'rows.*.name.required' => 'Please write the correct name for every ticked pooja.',
        ], ['rows.*.name' => 'correct name', 'rows.*.category' => 'category']);

        $rows = array_filter($data['rows'], fn ($row) => ! empty($row['use']));
        if (! $rows) {
            return back()->withInput()->with('error', 'Tick at least one pooja.');
        }

        $skipped = [];
        $linked = $added = 0;
        DB::transaction(function () use ($rows, &$skipped, &$linked, &$added) {
            $unlinked = $this->unlinked();
            foreach ($rows as $row) {
                $services = $unlinked->get(PriestPoojas::key($row['typed']))['services'] ?? collect();
                if ($services->isEmpty()) {
                    continue; // linked meanwhile
                }

                $name = trim(preg_replace('/\s+/u', ' ', $row['name']));
                $pooja = PoojaRequests::sameName($name);
                if (! $pooja) {
                    $pooja = $this->newPooja($name, $row['category'] ?? null, (int) $services->max('duration_minutes'));
                    $added++;
                }

                foreach ($services as $service) {
                    if (PujariService::query()->where('pooja_id', $pooja->id)->where('pujari_profile_id', $service->pujari_profile_id)->exists()) {
                        $skipped[] = "{$service->pujariProfile?->display_name} ({$service->service_name})";

                        continue;
                    }
                    // Only the name and the link change. The priest's price, time and bookings stay.
                    $service->update(['pooja_id' => $pooja->id, 'service_name' => $pooja->name]);
                    $linked++;
                }
            }
        });

        $back = redirect()->route('admin.priest-poojas.index');
        if ($skipped) {
            $back->with('error', 'These priests already have that pooja, so this second one was left as it is: ' . implode(', ', $skipped) . '. Open the priest\'s page to remove it.');
        }

        return $back->with('success', "{$added} " . Str::plural('pooja', $added) . " added to the list and {$linked} priest " . Str::plural('price', $linked) . ' linked. Add a photo to each new pooja under Manage Poojas.');
    }

    public function archive(Request $request): RedirectResponse
    {
        $data = $request->validate(['poojas' => ['required', 'array'], 'poojas.*' => ['integer']], ['poojas.required' => 'Tick at least one pooja.']);
        // Poojas that got a priest meanwhile are never touched.
        $poojas = $this->unused()->whereKey($data['poojas'])->get();
        DB::transaction(fn () => $poojas->each->delete());

        return redirect()->route('admin.priest-poojas.index')
            ->with('success', $poojas->count() . ' ' . Str::plural('pooja', $poojas->count()) . ' archived and removed from the website. Bookings are kept, and you can restore a pooja from the Archived list.');
    }

    /** Priest poojas not linked yet, one entry per name: key => [typed, suggested, category, shown, services]. */
    private function unlinked(): Collection
    {
        $listed = Pooja::query()->where('status', 'active')->where('is_active', true)->get(['id', 'name', 'pooja_category_id']);

        return PujariService::query()->with('pujariProfile:id,display_name,is_active,verification_status')->whereNull('pooja_id')->orderBy('service_name')->orderBy('id')->get()
            ->groupBy(fn (PujariService $service) => PriestPoojas::key($service->service_name))
            ->map(function (Collection $services, $key) use ($listed) {
                $typed = (string) $services->first()->service_name;
                $close = $listed->map(function (Pooja $pooja) use ($key) {
                    similar_text(PriestPoojas::key($pooja->name), (string) $key, $percent);

                    return ['pooja' => $pooja, 'percent' => $percent];
                })->sortByDesc('percent')->first();
                $match = $close && $close['percent'] >= 88 ? $close['pooja'] : null;

                return [
                    'typed' => $typed,
                    'suggested' => $match?->name ?? Str::title(trim(preg_replace('/\s+/u', ' ', $typed))),
                    'category' => $match?->pooja_category_id,
                    // Poojas of priests who are not on the website (samples, still being checked) can wait.
                    'shown' => $services->contains(fn ($service) => $service->pujariProfile?->is_active && $service->pujariProfile->verification_status === 'approved'),
                    'services' => $services,
                ];
            })->sortByDesc('shown');
    }

    /** Poojas of the list that no priest performs. */
    private function unused()
    {
        return Pooja::query()->whereIn('status', ['active', 'inactive'])->whereDoesntHave('services');
    }

    private function newPooja(string $name, ?int $category, int $minutes): Pooja
    {
        $pooja = PriestPoojas::request($name, $minutes ?: 60);
        $pooja->forceFill(['name' => $name, 'pooja_category_id' => $category ?? $pooja->pooja_category_id])->save();
        PoojaRequests::approve($pooja);

        return $pooja;
    }
}
