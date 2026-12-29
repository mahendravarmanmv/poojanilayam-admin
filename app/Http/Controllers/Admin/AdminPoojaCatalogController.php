<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pooja;
use App\Models\PoojaCategory;
use App\Models\God;
use App\Models\PoojaDetail;
use App\Models\PoojaPricing;
use App\Models\PoojaMedia;
use App\Models\PoojaRequirement;
use App\Models\PujariProfile;
use App\Models\PujariService;
use App\Services\Admin\PoojaRequests;
use App\Services\Priests\PriestPoojas;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminPoojaCatalogController extends Controller
{
    protected string $uploadPath;

    /** Image files written during this save, removed again if the save fails. */
    private array $savedFiles = [];

    /** Image files of removed gallery photos, deleted only after a successful save. */
    private array $filesToDelete = [];

    public function __construct()
    {
        $this->uploadPath = public_path('images/poojas');
    }

    public function index(Request $request)
    {
        $query = Pooja::with(['category', 'gods', 'primaryMedia', 'pricings']);
        if (Pooja::priestTicksAvailable()) {
            $query->withCount(['priests' => fn ($priests) => $priests->where('pujari_profiles.is_active', true)->where('verification_status', 'approved')]);
        }
        // What the website shows once priests offer the pooja: their lowest price.
        $query->withCount(['services as offers_count' => fn ($services) => $services->where('is_active', true)])
            ->withMin(['services as offers_from' => fn ($services) => $services->where('is_active', true)], 'price')
            ->with('requestedBy:id,display_name');
        $archived = $request->input('status') === 'archived';

        if ($archived) {
            $query->onlyTrashed();
        }

        if ($request->filled('category_id')) {
            $query->where('pooja_category_id', $request->category_id);
        }

        if ($request->filled('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        if (in_array($request->input('status'), ['active', 'inactive', 'pending', 'rejected'], true)) {
            $query->where('status', $request->input('status'));
        }

        if ($request->input('filter_type') === 'popular') {
            $query->where('is_featured', true);
        }

        if ($request->input('filter_type') === 'no_photo') {
            $query->whereDoesntHave('media');
        }

        // Poojas waiting for approval come first.
        $poojas = $query->orderByRaw("status = 'pending' DESC")->latest()->latest('id')->paginate(15)->withQueryString();
        $categories = PoojaCategory::all();

        return view('admin.poojas.index', compact('poojas', 'categories', 'archived') + [
            'archivedCount' => Pooja::onlyTrashed()->count(),
            'requestCount' => Pooja::query()->where('status', PriestPoojas::PENDING)->count(),
            'unlinkedCount' => PujariService::query()->whereNull('pooja_id')->count(),
        ]);
    }

    public function create()
    {
        $categories = PoojaCategory::all();
        $gods = God::all();
        $priests = $this->priestChoices();

        return view('admin.poojas.create', compact('categories', 'gods', 'priests'));
    }

    public function store(Request $request)
    {
        $this->validatePooja($request);

        $this->saveWithFiles(function () use ($request) {
            // Suffix only when this exact slug is taken, so "ganapati-pooja" is not blocked by "ganapati-pooja-special".
            $slug = $this->uniqueSlug(Pooja::class, $request->input('name'), 'pooja', 200);

            // Generate unique pooja_code
            $slugClean = strtoupper(substr(str_replace('-', '', $slug), 0, 12));
            $poojaCode = 'PJ-' . ($slugClean ?: 'POOJA') . '-' . rand(1000, 9999);

            while (Pooja::withTrashed()->where('pooja_code', $poojaCode)->exists()) {
                $poojaCode = 'PJ-' . ($slugClean ?: 'POOJA') . '-' . rand(1000, 9999);
            }

            $isActive = $request->input('status') === 'active';

            // 1. Insert into poojas table matching exact schema
            $pooja = Pooja::create([
                'pooja_code'        => $poojaCode,
                'pooja_category_id' => $request->input('pooja_category_id'),
                'name'              => $request->input('name'),
                'slug'              => $slug,
                'short_description' => $request->input('short_description'),
                'description'       => $request->input('description') ?? $request->input('short_description'),
                'duration_minutes'  => $request->input('duration_minutes') ?: 60,
                'status'            => $request->input('status', 'active'),
                'is_featured'       => $request->boolean('is_popular'),
                'is_active'         => $isActive,
                'sort_order'        => 0,
            ]);
			
			// Sync Associated Deities
			$pooja->gods()->sync($request->input('god_ids', []));
            $this->syncPriests($request, $pooja);

            // 2. Insert into pooja_details with schema column detection
            PoojaDetail::create(['pooja_id' => $pooja->id] + $this->detailData($request));
            $this->syncSamagri($pooja, $request->input('samagri_list', []));

            // 3. Pricing Tiers
            if ($request->filled('pricings')) {
                // Ensure a valid currency exists
                $currency = null;
                if (class_exists(\App\Models\Currency::class)) {
                    $currency = \App\Models\Currency::where('code', 'INR')->first() 
                        ?? \App\Models\Currency::first();

                    // If the currencies table is completely empty, create the INR record
                    if (!$currency) {
                        $currencyColumns = Schema::getColumnListing('currencies');
                        $currencyPayload = [
                            'code'      => 'INR',
                            'name'      => 'Indian Rupee',
                            'symbol'    => '₹',
                            'is_active' => 1,
                            'status'    => 'active',
                        ];
                        $currencyData = array_intersect_key($currencyPayload, array_flip($currencyColumns));
                        $currency = \App\Models\Currency::create($currencyData);
                    }
                }

                $currencyId = $currency ? $currency->id : 1;

                foreach (array_values($request->input('pricings')) as $index => $pricingData) {
                    PoojaPricing::create($this->tierAttributes($pooja, $currencyId, $index, $pricingData));
                }
            }

            // 4. Media Uploads
            $this->ensureUploadDirectoryExists();

            if ($request->hasFile('primary_image')) {
                $primaryFile = $request->file('primary_image');
                $filename = $this->storeImage($primaryFile, 'pooja_' . $pooja->id . '_primary_' . time());

                PoojaMedia::create([
                    'pooja_id'    => $pooja->id,
                    'media_type'  => 'image',
                    'file_path'   => 'images/poojas/' . $filename,
                    'is_featured' => 1,
                    'sort_order'  => 0,
                    'is_active'   => 1,
                ]);
            }

            if ($request->hasFile('gallery_images')) {
                foreach ($request->file('gallery_images') as $i => $galleryFile) {
                    $filename = $this->storeImage($galleryFile, 'pooja_' . $pooja->id . '_gal_' . time() . '_' . $i);

                    PoojaMedia::create([
                        'pooja_id'    => $pooja->id,
                        'media_type'  => 'image',
                        'file_path'   => 'images/poojas/' . $filename,
                        'is_featured' => 0,
                        'sort_order'  => $i + 1,
                        'is_active'   => 1,
                    ]);
                }
            }
        });

        return redirect()->route('admin.poojas.index')
            ->with('success', 'Pooja catalog item created successfully.');
    }

    public function edit(Pooja $pooja)
    {
        // The default package comes first: saving makes the first package the default.
        $pooja->load(['details', 'media', 'gods', 'requirements', 'pricings' => fn ($query) => $query->orderByDesc('is_default')->orderBy('id')]);
        $categories = PoojaCategory::all();
        $gods = God::all();

        $services = $pooja->services()->with(['packages', 'pujariProfile:id,display_name'])->orderBy('id')->get();
        // Only a request can be joined with a pooja that is already in the list.
        $listed = PoojaRequests::isRequest($pooja)
            ? Pooja::query()->where('status', 'active')->where('is_active', true)->orderBy('name')->pluck('name', 'id')
            : collect();

        $tickedPriestIds = Pooja::priestTicksAvailable() ? $pooja->priests()->pluck('pujari_profiles.id')->all() : [];
        $priests = $this->priestChoices($tickedPriestIds);

        return view('admin.poojas.edit', compact('pooja', 'categories', 'gods', 'priests', 'tickedPriestIds', 'services', 'listed'));
    }

    public function update(Request $request, Pooja $pooja)
    {
        $isRequest = PoojaRequests::isRequest($pooja);
        $this->validatePooja($request, $isRequest);
        $approve = $isRequest && $request->input('status') === 'active';

        if ($approve && ($same = PoojaRequests::sameName($request->input('name'), $pooja->id))) {
            throw ValidationException::withMessages(['name' => '"' . $same->name . '" is in the list already. Choose "It is already in the list" to move the priest\'s packages to it.']);
        }

        $this->saveWithFiles(function () use ($request, $pooja, $isRequest, $approve) {
            $isActive = $request->input('status') === 'active';
			
            // The page address (slug) never changes on edit, so shared and Google links keep working.

            // 1. Update Core Pooja
			$pooja->update([
				'pooja_category_id' => $request->input('pooja_category_id'),
				'name'              => $request->input('name'),
                'short_description' => $request->input('short_description'),
                'description'       => $request->input('description') ?? $request->input('short_description'),
                'duration_minutes'  => $request->input('duration_minutes') ?: 60,
                // A request saved for later keeps waiting (or stays rejected) until it is approved.
                'status'            => $isRequest && ! $approve ? $pooja->status : $request->input('status', 'active'),
                'is_featured'       => $request->boolean('is_popular'),
                'is_active'         => $isActive,
            ]);
            $approve ? PoojaRequests::approve($pooja) : PoojaRequests::syncName($pooja);

            // 2. Update Details
            $pooja->details()->updateOrCreate(['pooja_id' => $pooja->id], $this->detailData($request));
            $this->syncSamagri($pooja, $request->input('samagri_list', []));

            // 3. Sync Associated Deities
            $pooja->gods()->sync($request->input('god_ids', []));
            $this->syncPriests($request, $pooja);

            // 4. Update or Recreate Pricing Tiers
            if ($request->has('pricings') || $request->boolean('pricings_shown')) {
                $currencyId = 1;
                if (class_exists(\App\Models\Currency::class)) {
                    $currencyId = \App\Models\Currency::where('code', 'INR')->value('id')
                        ?? \App\Models\Currency::value('id')
                        ?? 1;
                }

                // Update tiers in place (matched by their ID, else by package name) so their IDs stay
                // stable for devotees who are part-way through booking; add new ones and remove the rest.
                $existing = $pooja->pricings()->orderBy('id')->get()->keyBy('id');
                $tiers = array_values($request->input('pricings') ?? []);
                $sentIds = array_map('intval', array_filter(array_column($tiers, 'id')));
                $keptIds = [];

                foreach ($tiers as $index => $pricingData) {
                    $attributes = $this->tierAttributes($pooja, $currencyId, $index, $pricingData);

                    $tier = $existing->get((int) ($pricingData['id'] ?? 0))
                        ?? $existing->first(fn ($t) => $t->pricing_type === $attributes['pricing_type'] && ! in_array($t->id, $sentIds, true));

                    if ($tier && ! in_array($tier->id, $keptIds, true)) {
                        $tier->update($attributes);
                    } else {
                        $tier = PoojaPricing::create($attributes);
                    }

                    $keptIds[] = $tier->id;
                }

                $pooja->pricings()->whereNotIn('id', $keptIds)->delete();
            }

            // 5. Handle Media Deletions
            if ($request->filled('delete_media_ids')) {
                $mediaToDelete = PoojaMedia::where('pooja_id', $pooja->id)
                    ->whereIn('id', $request->input('delete_media_ids'))
                    ->get();

                foreach ($mediaToDelete as $media) {
                    $this->filesToDelete[] = public_path($media->file_path);
                    $media->delete();
                }
            }

            // 6. Handle Primary Cover Upload
            $this->ensureUploadDirectoryExists();

            if ($request->hasFile('primary_image')) {
                // Demote existing featured image
                PoojaMedia::where('pooja_id', $pooja->id)->update(['is_featured' => 0]);

                $primaryFile = $request->file('primary_image');
                $filename = $this->storeImage($primaryFile, 'pooja_' . $pooja->id . '_primary_' . time());

                PoojaMedia::create([
                    'pooja_id'    => $pooja->id,
                    'media_type'  => 'image',
                    'file_path'   => 'images/poojas/' . $filename,
                    'is_featured' => 1,
                    'sort_order'  => 0,
                    'is_active'   => 1,
                ]);
            }

            // 7. Handle Additional Gallery Uploads
            if ($request->hasFile('gallery_images')) {
                $maxSort = PoojaMedia::where('pooja_id', $pooja->id)->max('sort_order') ?? 0;
                foreach ($request->file('gallery_images') as $i => $galleryFile) {
                    $filename = $this->storeImage($galleryFile, 'pooja_' . $pooja->id . '_gal_' . time() . '_' . $i);

                    PoojaMedia::create([
                        'pooja_id'    => $pooja->id,
                        'media_type'  => 'image',
                        'file_path'   => 'images/poojas/' . $filename,
                        'is_featured' => 0,
                        'sort_order'  => $maxSort + $i + 1,
                        'is_active'   => 1,
                    ]);
                }
            }
        });

        return redirect()->route('admin.poojas.index')->with('success', match (true) {
            $approve => '"' . $pooja->name . '" is approved. It is on the website now, with the priest\'s packages, and every priest can choose it.',
            $isRequest => 'Saved. "' . $pooja->name . '" still waits for your approval.',
            default => 'Pooja catalog item updated successfully.',
        });
    }

    public function quickStoreCategory(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('pooja_categories', 'name')->whereNull('deleted_at')],
        ]);

        $slug = $this->uniqueSlug(PoojaCategory::class, $request->name, 'category', 160);
        $codeBase = 'CAT-' . strtoupper(str_replace('-', '_', $slug));
        $categoryCode = substr($codeBase, 0, 30);

        while (PoojaCategory::withTrashed()->where('category_code', $categoryCode)->exists()) {
            $categoryCode = substr($codeBase, 0, 24) . '_' . rand(1000, 9999);
        }

        $category = PoojaCategory::create([
            'category_code' => $categoryCode,
            'name'          => $request->name,
            'slug'          => $slug,
        ]);

        return response()->json([
            'success'  => true,
            'category' => $category,
        ]);
    }
	
	public function quickStoreGod(Request $request)
	{
    $request->validate([
        'name'              => ['required', 'string', 'max:150', Rule::unique('gods', 'name')->whereNull('deleted_at')],
        'short_description' => ['nullable', 'string', 'max:500'],
        'sort_order'        => ['nullable', 'integer', 'min:0', 'max:100000'],
    ]);

    $slug = $this->uniqueSlug(God::class, $request->name, 'deity', 160);

    // Generate unique God Code
    $godCode = 'GOD-' . strtoupper(substr(str_replace('-', '', $slug), 0, 10));

    while (God::withTrashed()->where('god_code', $godCode)->exists()) {
        $godCode = 'GOD-' . strtoupper(substr(str_replace('-', '', $slug), 0, 7)) . '-' . rand(100, 999);
    }

    $god = God::create([
        'god_code'          => $godCode,
        'name'              => $request->name,
        'slug'              => $slug,
        'short_description' => $request->short_description,
        'sort_order'        => $request->sort_order ?? 0,
        'is_featured'       => 0,
        'is_active'         => 1,
    ]);

    return response()->json([
        'success' => true,
        'god'     => $god,
    ]);
	}

    public function destroy(Pooja $pooja)
    {
        if (PoojaRequests::isRequest($pooja)) {
            return redirect()->route('admin.poojas.edit', $pooja)->with('error', 'A pooja a priest asked for is approved or rejected, not archived.');
        }

        $pooja->delete();
        return redirect()->route('admin.poojas.index')->with('success', 'Pooja archived and removed from the website. Its bookings and reviews are kept. You can bring it back from the Archived list.');
    }

    /** Brings an archived pooja back, hidden until it is switched on. */
    public function restore(int $pooja)
    {
        $archived = Pooja::onlyTrashed()->findOrFail($pooja);
        $archived->forceFill(['is_active' => false, 'status' => 'inactive'])->restore();

        return redirect()->route('admin.poojas.edit', $archived)
            ->with('success', '"' . $archived->name . '" is back. Check the details, set the status to Active and save to show it on the website.');
    }

    public function toggleStatus(Pooja $pooja)
    {
        abort_if(PoojaRequests::isRequest($pooja), 422, 'Open this pooja to approve it.');

        $newActive = !$pooja->is_active;
        $pooja->is_active = $newActive;
        $pooja->status = $newActive ? 'active' : 'inactive';
        $pooja->save();

        return response()->json([
            'success'   => true,
            'status'    => $pooja->status,
            'is_active' => $pooja->is_active,
            'message'   => 'Status updated successfully.',
        ]);
    }

    /** Priests to tick in the form: everyone approved and active, and whoever is ticked already. Null before the table exists. */
    private function priestChoices(array $tickedIds = []): ?Collection
    {
        if (! Pooja::priestTicksAvailable()) {
            return null;
        }

        return PujariProfile::query()
            ->with(['services' => fn ($query) => $query->where('is_active', true)->orderBy('id')])
            ->where(fn ($query) => $query
                ->where(fn ($listed) => $listed->where('verification_status', 'approved')->where('is_active', true))
                ->orWhereIn('id', $tickedIds))
            ->orderBy('display_name')
            ->get();
    }

    /** Only when the form really showed the ticks: otherwise an older open page would clear them. */
    private function syncPriests(Request $request, Pooja $pooja): void
    {
        if ($request->boolean('priests_shown') && Pooja::priestTicksAvailable()) {
            $pooja->priests()->sync($request->input('priest_ids', []));
        }
    }

    /** One set of rules for adding and editing; the limits match the database columns. */
    private function validatePooja(Request $request, bool $isRequest = false): void
    {
        $image = ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'];

        $request->validate([
            'name'              => ['required', 'string', 'max:200'],
            'pooja_category_id' => ['required', Rule::exists('pooja_categories', 'id')->whereNull('deleted_at')],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description'       => ['nullable', 'string', 'max:15000'],
            'duration_minutes'  => ['nullable', 'integer', 'min:1', 'max:1440'],
            'status'            => ['required', $isRequest ? 'in:active,pending' : 'in:active,inactive'],
            'is_popular'        => ['nullable', 'boolean'],
            'significance'      => ['nullable', 'string', 'max:15000'],
            'procedure'         => ['nullable', 'string', 'max:15000'],
            'instructions'      => ['nullable', 'string', 'max:15000'],
            'samagri_list'      => ['nullable', 'array'],
            'samagri_list.*'    => ['nullable', 'string', 'max:200'],
            'god_ids'           => ['nullable', 'array'],
            'god_ids.*'         => ['integer', 'exists:gods,id'],
            'priest_ids'        => ['nullable', 'array'],
            'priest_ids.*'      => ['integer', 'exists:pujari_profiles,id'],
            'delete_media_ids'  => ['nullable', 'array'],
            'delete_media_ids.*' => ['integer'],
            'primary_image'     => $image,
            'gallery_images'    => ['nullable', 'array', 'max:20'],
            'gallery_images.*'  => $image,
            'pricings'          => ['nullable', 'array'],
            'pricings.*.id'     => ['nullable', 'integer'],
            'pricings.*.title'  => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'pricings.*.price'  => ['required', 'numeric', 'min:1', 'max:9999999'],
            'pricings.*.special_price' => ['nullable', 'numeric', 'min:1', 'lt:pricings.*.price'],
            'pricings.*.description'   => ['nullable', 'string', 'max:500'],
            'pricings.*.includes_samagri' => ['nullable', 'boolean'],
        ], [
            'pricings.*.special_price.lt' => 'The discount price must be lower than the price of the same package.',
            'pricings.*.title.distinct'   => 'Each package needs its own title.',
        ], [
            'pooja_category_id'        => 'category',
            'pricings.*.title'         => 'package title',
            'pricings.*.price'         => 'package price',
            'pricings.*.special_price' => 'discount price',
            'pricings.*.description'   => 'package description',
            'samagri_list.*'           => 'samagri item',
            'gallery_images.*'         => 'gallery image',
        ]);
    }

    /** The pooja_pricing columns of one package typed in the form; the first package is the default. */
    private function tierAttributes(Pooja $pooja, int $currencyId, int $index, array $data): array
    {
        $price = (float) $data['price'];
        $special = (float) ($data['special_price'] ?? 0);
        $type = substr(Str::slug($data['title']), 0, 40);

        return [
            'pooja_id'         => $pooja->id,
            'currency_id'      => $currencyId,
            'pricing_type'     => $type ?: ($index === 0 ? 'base' : 'package-' . ($index + 1)),
            'amount'           => $price,
            'discount_amount'  => $special > 0 && $special < $price ? round($price - $special, 2) : 0,
            'description'      => $data['description'] ?? null,
            'includes_samagri' => ! empty($data['includes_samagri']),
            'is_default'       => $index === 0,
            'is_active'        => 1,
        ];
    }

    /** A page address no other record (also removed ones) uses. */
    private function uniqueSlug(string $model, string $name, string $fallback, int $max): string
    {
        $base = rtrim(substr(Str::slug($name), 0, $max), '-') ?: $fallback;
        $slug = $base;
        $suffix = 1;

        while ($model::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $suffix++;
        }

        return $slug;
    }

    /** Saves in one transaction and keeps the photo files in step with what was really saved. */
    private function saveWithFiles(callable $save): void
    {
        try {
            DB::transaction($save);
        } catch (\Throwable $exception) {
            File::delete($this->savedFiles);

            throw $exception;
        }

        File::delete($this->filesToDelete);
    }

    /** The extension comes from the file's real content, never from the name it was uploaded with. */
    private function storeImage(UploadedFile $file, string $name): string
    {
        $filename = $name . '.' . ($file->extension() ?: 'jpg');
        $file->move($this->uploadPath, $filename);
        $this->savedFiles[] = $this->uploadPath . DIRECTORY_SEPARATOR . $filename;

        return $filename;
    }

    /**
     * Texts for the website's pooja page. pooja_details has the columns
     * benefits, procedure and special_instructions while the form fields are
     * named significance and instructions; both names are offered and only the
     * columns that exist are written, so nothing typed here is lost.
     */
    protected function detailData(Request $request): array
    {
        $benefits = $request->input('significance');
        $instructions = $request->input('instructions');

        $payload = [
            'benefits'             => $benefits,
            'significance'         => $benefits,
            'procedure'            => $request->input('procedure'),
            'special_instructions' => $instructions,
            'instructions'         => $instructions,
        ];

        return array_intersect_key($payload, array_flip(Schema::getColumnListing('pooja_details')));
    }

    /**
     * Samagri checklist -> pooja_requirements rows (type "material"), in the
     * order typed. The website lists them under "Samagri to keep ready".
     */
    protected function syncSamagri(Pooja $pooja, mixed $items): void
    {
        $names = collect(is_array($items) ? $items : [])
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->unique()
            ->values();

        PoojaRequirement::where('pooja_id', $pooja->id)->where('requirement_type', 'material')->delete();

        foreach ($names as $index => $name) {
            PoojaRequirement::create([
                'pooja_id'         => $pooja->id,
                'name'             => mb_substr($name, 0, 200),
                'requirement_type' => 'material',
                'sort_order'       => $index + 1,
                'is_optional'      => false,
                'is_active'        => true,
            ]);
        }
    }

    protected function ensureUploadDirectoryExists(): void
    {
        if (!File::isDirectory($this->uploadPath)) {
            File::makeDirectory($this->uploadPath, 0755, true, true);
        }
    }
}