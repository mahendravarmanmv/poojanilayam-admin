<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PriestBooking;
use App\Models\PriestUpdate;
use App\Models\PujariProfile;
use App\Models\Review;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\PujariExperience;
use App\Models\Language;
use App\Models\PujariLanguage;
use App\Models\PujariAvailability;
use App\Services\Admin\PriestApprovalEmail;
use App\Services\Admin\PriestChanges;
use App\Services\Priests\PriestPoojas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminPujariVerificationController extends Controller
{
    private function imageUploadPath(): string
    {
        $path = $this->frontendPublicPath() . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'priests';
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
        return realpath($path) ?: $path;
    }

    /**
     * The website's public folder, where priest photos are served from (config store.frontend_public_path).
     */
    private function frontendPublicPath(): string
    {
        $configured = (string) config('store.frontend_public_path');

        if ($configured === '') {
            return public_path();
        }

        $isAbsolute = str_starts_with($configured, '/')
            || str_starts_with($configured, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $configured) === 1;

        return rtrim($isAbsolute ? $configured : base_path($configured), '/\\');
    }

    private function syncDefaultAvailability(int $pujariProfileId, bool $isActive): void
    {
        if ($isActive) {
            $existing = PujariAvailability::where('pujari_profile_id', $pujariProfileId)->get();

            if ($existing->isEmpty()) {
                for ($day = 0; $day <= 6; $day++) {
                    PujariAvailability::create([
                        'pujari_profile_id' => $pujariProfileId,
                        'day_of_week'       => $day,
                        'availability_type' => 'recurring',
                        'start_time'        => '06:00:00',
                        'end_time'          => '20:00:00',
                        'status'            => 'available',
                    ]);
                }
            } else {
                PujariAvailability::where('pujari_profile_id', $pujariProfileId)
                    ->update(['status' => 'available']);
            }
        } else {
            PujariAvailability::where('pujari_profile_id', $pujariProfileId)
                ->update(['status' => 'unavailable']);
        }
    }

    /** Whether the website shows this priest (same rule as the website's PriestController). */
    private function isLive(PujariProfile $pujari): bool
    {
        return $pujari->is_active && $pujari->verification_status === 'approved' && $pujari->profile_status !== 'incomplete';
    }

    /** A priest who goes live without any timings gets the usual 6 AM to 8 PM week, so devotees can book. */
    private function openCalendarOnGoLive(PujariProfile $pujari, bool $wasLive): void
    {
        if (! $wasLive && $this->isLive($pujari) && ! $pujari->availabilities()->exists()) {
            $this->syncDefaultAvailability($pujari->id, true);
        }
    }

    /**
     * True the first time a priest goes live after an approval, so they get one email and not one
     * each time the team hides and shows them. A priest added by the team as already approved has
     * no registration record, so switching them off and on never emails them.
     */
    private function isFirstApproval(PujariProfile $pujari, bool $wasLive, ?string $oldStatus): bool
    {
        return ! $wasLive && $this->isLive($pujari) && $pujari->approved_at === null
            && ($oldStatus !== 'approved' || $pujari->verifications()->exists());
    }

    /** One save at a time per priest, on fresh values: a double click never sends two approval emails. */
    private function lockPriest(PujariProfile $pujari): void
    {
        $pujari->setRawAttributes(PujariProfile::query()->lockForUpdate()->findOrFail($pujari->id)->getAttributes(), true);
    }

    /** Emails a priest who was just approved (after everything is saved), and tells the team how it went. */
    private function withEmailResult(RedirectResponse $back, string $done, ?PujariProfile $approved): RedirectResponse
    {
        if ($approved === null) {
            return $back->with('success', $done);
        }

        $email = PriestApprovalEmail::send($approved);

        return $email['sent']
            ? $back->with('success', $done . ' ' . $email['message'])
            : $back->with('success', $done)->with('error', $email['message']);
    }

    /** Rules of the create and edit forms; the lengths match the database columns. */
    private function rules(?User $user = null): array
    {
        return [
            'name' => 'required|string|max:150',
            'display_name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['bail', 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ()\-]{7,18}$/', function ($attribute, $value, $fail) use ($user) {
                if ($this->phoneTaken($value, $user)) {
                    $fail('This phone number is already used by another account.');
                }
            }],
            'location' => 'nullable|string|max:255',
            'experience_years' => 'required|integer|min:0|max:70',
            'bio' => 'nullable|string|max:2000',
            'specialization' => 'nullable|string|max:150',
            'profile_photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'languages' => 'nullable|array',
            'languages.*' => ['integer', 'distinct', Rule::exists('languages', 'id')],
            'is_active' => 'nullable',
            'verification_status' => 'required|in:pending,approved,rejected',
        ];
    }

    private function messages(): array
    {
        return [
            'email.unique' => 'This email is already used by another account.',
            'phone.regex' => 'Please enter a valid phone number, for example +91 9876543210.',
        ];
    }

    /** The same number may be saved with or without +91, so look for each spelling (removed accounts included). */
    private function phoneTaken(string $phone, ?User $user): bool
    {
        $digits = substr(preg_replace('/\D/', '', $phone), -10);

        return User::withTrashed()
            ->whereIn('mobile', [$phone, $digits, '+91' . $digits, '+91 ' . $digits, '+91-' . $digits, '91' . $digits, '0' . $digits])
            ->when($user, fn ($query) => $query->whereKeyNot($user->id))
            ->exists();
    }

    /**
     * The checked pooja rows of the form, or null when the form did not show them.
     *
     * @return array{rows: array<int, array>, removed: array<int, int>}|null
     */
    private function poojaRows(Request $request, ?PujariProfile $priest = null): ?array
    {
        if (! $request->boolean('poojas_shown')) {
            return null;
        }

        $rows = $request->input('services') ?? [];
        $request->validate([
            'services' => ['array', 'max:50'],
            'services.*.description' => ['nullable', 'string', 'max:1000'],
            'shown_services' => ['array'],
            'shown_services.*' => ['integer'],
        ], [], ['services.*.description' => 'note of the pooja']);
        if ($errors = PriestPoojas::errors($rows, array_keys($this->durations($priest)), $priest)) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'rows' => PriestPoojas::values($rows, $priest),
            // Only what this page showed: a pooja the priest added meanwhile is never lost.
            'removed' => array_values(array_diff(array_map('intval', $request->input('shown_services', [])), array_map('intval', array_column($rows, 'id')))),
        ];
    }

    /** The times of the priest forms, and any other time this priest already has. */
    private function durations(?PujariProfile $priest): array
    {
        $saved = $priest ? $priest->services()->pluck('duration_minutes')->filter()->unique() : collect();
        $durations = PriestPoojas::DURATIONS + $saved->mapWithKeys(fn ($minutes) => [(int) $minutes => $minutes . ' minutes'])->all();
        ksort($durations);

        return $durations;
    }

    /** Extra line for the team when a pooja was typed that is not in the list yet. */
    private function waitingNote(array $waiting): string
    {
        return $waiting ? ' New pooja to approve under Manage Poojas: ' . implode(', ', $waiting) . '.' : '';
    }

    private function deletePhoto(?string $path): void
    {
        if (str_starts_with((string) $path, 'images/priests/')) {
            $file = $this->frontendPublicPath() . DIRECTORY_SEPARATOR . $path;
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    public function index(Request $request): View
    {
        $query = PujariProfile::with(['user.profile', 'experiences', 'languages.language']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('display_name', 'like', "%{$search}%")
                  ->orWhere('pujari_number', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%")
                         ->orWhere('mobile', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('verification_status', $status);
        }

        // Priests who sent new details through their private link
        $hasUpdates = PriestUpdate::available();
        if ($hasUpdates) {
            $query->with('priestUpdate')
                ->when($request->boolean('changes'), fn ($q) => $q->whereHas('priestUpdate', fn ($u) => $u->whereNotNull('submitted_at')));
        }

        $pujaris = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('admin.verifications.pujaris.index', compact('pujaris', 'hasUpdates'));
    }

    public function create(): View
    {
        $languages = Language::orderBy('name')->get();
        return view('admin.verifications.pujaris.create', compact('languages') + [
            'poojaRows' => [], 'poojaChoices' => PriestPoojas::choices(), 'poojaDurations' => $this->durations(null),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['services' => PriestPoojas::tidy($request->input('services') ?? [])]);
        $validated = $request->validate($this->rules(), $this->messages());
        $poojas = $this->poojaRows($request);
        $waiting = [];

        DB::transaction(function () use ($request, $validated, $poojas, &$waiting) {
            // 1. Create User
			$user = User::create([
			'name' => $validated['name'],
			'email' => $validated['email'],
			'mobile' => $validated['phone'] ?? null,
			'password' => Hash::make(Str::random(16)),
			'user_type' => 'pujari',
			]);

            // 2. Upload photo
            $photoPath = null;
            if ($request->hasFile('profile_photo')) {
                $file = $request->file('profile_photo');
                $filename = 'priest_' . time() . '_' . Str::random(8) . '.' . ($file->guessExtension() ?: 'jpg');
                $file->move($this->imageUploadPath(), $filename);
                $photoPath = 'images/priests/' . $filename;
            }

            // 3. UserProfile
            $nameParts = explode(' ', trim($validated['name']), 2);
            UserProfile::create([
                'user_id' => $user->id,
                'first_name' => $nameParts[0],
                'last_name' => $nameParts[1] ?? '',
                'display_name' => $validated['display_name'],
                'profile_photo' => $photoPath,
            ]);

            // 4. PujariProfile
            $pujariNumber = 'PUJ-' . strtoupper(Str::random(6));
            $isActive = $request->boolean('is_active');

            $pujariData = [
                'user_id' => $user->id,
                'pujari_number' => $pujariNumber,
                'display_name' => $validated['display_name'],
				'location' => $validated['location'] ?? null,
                'experience_years' => $validated['experience_years'],
                'bio' => $validated['bio'] ?? null,
                'is_active' => $isActive,
                'profile_status' => 'active',
                'verification_status' => $validated['verification_status'],
            ];

            $priest = PujariProfile::create($pujariData);

            // 5. Specialization
            if (!empty($validated['specialization'])) {
                PujariExperience::create([
                    'pujari_profile_id' => $priest->id,
                    'title' => $validated['specialization'],
                    'experience_years' => $validated['experience_years'],
                    'is_current' => true,
                ]);
            }

            // 6. Languages sync
            if (!empty($validated['languages'])) {
                foreach ($validated['languages'] as $langId) {
                    PujariLanguage::create([
                        'pujari_profile_id' => $priest->id,
                        'language_id'       => (int) $langId,
                    ]);
                }
            }

            // 7. Seed recurring availability
            $this->syncDefaultAvailability($priest->id, $isActive);

            // 8. Poojas with the priest's own packages
            $waiting = PriestPoojas::save($priest, $poojas['rows'] ?? []);
        });

        return redirect()->route('admin.verifications.pujaris.index')
            ->with('success', 'Priest created and synchronized with the frontend directory.' . $this->waitingNote($waiting));
    }

    public function show($id): View
    {
        $pujari = PujariProfile::with([
            'user.profile',
            'experiences',
            'languages.language',
            'services.packages',
            'services.pooja',
            'verifications.reviewer',
            'templeAssignments.temple',
            'availabilities'
        ])->findOrFail($id);

        $priestUpdate = PriestUpdate::available() ? $pujari->priestUpdate : null;

        return view('admin.verifications.pujaris.show', compact('pujari', 'priestUpdate'));
    }

    public function edit($id): View
    {
        $pujari = PujariProfile::with(['user.profile', 'experiences', 'languages', 'services' => fn ($query) => $query->with(['packages', 'pooja'])->orderBy('sort_order')->orderBy('id')])->findOrFail($id);
        $languages = Language::orderBy('name')->get();
        $selectedLanguages = $pujari->languages->pluck('language_id')->map(fn($v) => (int)$v)->toArray();
        $specialization = $pujari->experiences->pluck('title')->first() ?? '';

        $phone = $pujari->user?->mobile ?? '';
		$location = $pujari->location ?? '';

        return view('admin.verifications.pujaris.edit', compact(
            'pujari',
            'languages',
            'selectedLanguages',
            'specialization',
            'phone',
			'location'
        ) + [
            'poojaRows' => $pujari->services->map(fn ($service) => PriestPoojas::formRow(PriestPoojas::row($service)) + [
                'active' => $service->is_active ? '1' : '0', 'description' => (string) $service->description,
            ])->all(),
            'poojaChoices' => PriestPoojas::choices(),
            'poojaDurations' => $this->durations($pujari),
        ]);
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $pujari = PujariProfile::findOrFail($id);
        $user = $pujari->user;
        $profile = $user?->profile;

        $request->merge(['services' => PriestPoojas::tidy($request->input('services') ?? [])]);
        $validated = $request->validate($this->rules($user), $this->messages());
        $poojas = $this->poojaRows($request, $pujari);

        $waiting = [];
        $oldPhoto = null;
        $firstApproval = false;

        DB::transaction(function () use ($request, $validated, $pujari, $user, $profile, $poojas, &$waiting, &$oldPhoto, &$firstApproval) {
            $this->lockPriest($pujari);
            if ($poojas) {
                $waiting = PriestPoojas::save($pujari, $poojas['rows'], $poojas['removed']);
            }

            // Update User
			if ($user) {
			$user->update([
				'name' => $validated['name'],
				'email' => $validated['email'],
				'mobile' => $validated['phone'] ?? null,
			]);
			}

            // Photo Replacement
            if ($request->hasFile('profile_photo')) {
                $oldPhoto = $profile?->profile_photo;


                $file = $request->file('profile_photo');
                $filename = 'priest_' . time() . '_' . Str::random(8) . '.' . ($file->guessExtension() ?: 'jpg');
                $file->move($this->imageUploadPath(), $filename);

                if ($profile) {
                    $profile->update([
                        'profile_photo' => 'images/priests/' . $filename,
                        'display_name' => $validated['display_name'],
                    ]);
                } else if ($user) {
                    UserProfile::create([
                        'user_id' => $user->id,
                        'display_name' => $validated['display_name'],
                        'profile_photo' => 'images/priests/' . $filename,
                    ]);
                }
            } else if ($profile) {
                $profile->update(['display_name' => $validated['display_name']]);
            }

            $isActive = $request->boolean('is_active');

            // Update Pujari Profile
            $pujariData = [
                'display_name' => $validated['display_name'],
				'location' => $validated['location'] ?? null,
                'experience_years' => $validated['experience_years'],
                'bio' => $validated['bio'] ?? null,
                'is_active' => $isActive,
                // Correcting a website registration before deciding keeps its "From website" mark.
                'profile_status' => $pujari->profile_status === 'submitted' && $validated['verification_status'] === 'pending' ? 'submitted' : 'active',
                'verification_status' => $validated['verification_status'],
            ];

            $wasLive = $this->isLive($pujari);
            $oldStatus = $pujari->verification_status;
            $pujari->update($pujariData);
            $this->openCalendarOnGoLive($pujari, $wasLive);

            if ($firstApproval = $this->isFirstApproval($pujari, $wasLive, $oldStatus)) {
                $pujari->update(['approved_at' => now(), 'approved_by' => auth()->id()]);
            }

            // Specialization
            if (!empty($validated['specialization'])) {
                $firstExp = $pujari->experiences()->first();
                if ($firstExp) {
                    $firstExp->update([
                        'title' => $validated['specialization'],
                        'experience_years' => $validated['experience_years'],
                    ]);
                } else {
                    PujariExperience::create([
                        'pujari_profile_id' => $pujari->id,
                        'title' => $validated['specialization'],
                        'experience_years' => $validated['experience_years'],
                        'is_current' => true,
                    ]);
                }
            } else {
                // Field emptied: take the specialization off the website too.
                $pujari->experiences()->first()?->delete();
            }

            // Sync Languages: wipe and re-attach
            $pujari->languages()->delete();
            if (!empty($validated['languages'])) {
                foreach ($validated['languages'] as $langId) {
                    PujariLanguage::create([
                        'pujari_profile_id' => $pujari->id,
                        'language_id'       => (int) $langId,
                    ]);
                }
            }          
            
        });

        // Only after everything is saved, so a failed save never loses the photo.
        $this->deletePhoto($oldPhoto);

        return $this->withEmailResult(redirect()->route('admin.verifications.pujaris.index'), 'Priest updated successfully.' . $this->waitingNote($waiting), $firstApproval ? $pujari : null);
    }

    public function updateVerification(Request $request, $id): RedirectResponse
    {
        $data = $request->validate([
            'verification_status' => 'required|in:pending,approved,rejected',
            'remarks' => 'nullable|required_if:verification_status,rejected|string|max:2000',
        ], [
            'remarks.required_if' => 'Please write why this priest is rejected.',
        ]);

        $pujari = PujariProfile::findOrFail($id);
        $status = $data['verification_status'];

        $firstApproval = false;

        DB::transaction(function () use ($pujari, $status, $data, &$firstApproval) {
            $this->lockPriest($pujari);
            $wasLive = $this->isLive($pujari);
            $oldStatus = $pujari->verification_status;

            $changes = ['verification_status' => $status, 'profile_status' => 'active'];
            if ($status === 'approved') {
                // Approving puts the priest on the website; the edit page can still switch them off.
                $changes += ['is_active' => true];
            }
            $pujari->update($changes);

            if ($status === 'approved') {
                $firstApproval = $this->isFirstApproval($pujari, $wasLive, $oldStatus);
                $pujari->update(['approved_at' => now(), 'approved_by' => auth()->id()]);
            }

            $this->openCalendarOnGoLive($pujari, $wasLive);

            // Keep who decided, when and why. A website registration already has an open record.
            $record = $pujari->verifications()->whereNull('reviewed_at')->latest('id')->first() ?? $pujari->verifications()->make();
            $record->fill([
                'status' => $status,
                'reviewed_at' => now(),
                'reviewed_by' => auth()->id(),
                'remarks' => $data['remarks'] ?? null,
            ])->save();
        });

        return $this->withEmailResult(back(), match ($status) {
            'approved' => 'Priest approved. The profile is now live on the website.',
            'rejected' => 'Priest rejected. The profile stays hidden from the website.',
            default => 'Priest moved back to pending. The profile is hidden from the website.',
        }, $firstApproval ? $pujari : null);
    }

    public function destroy($id): RedirectResponse
    {
        $pujari = PujariProfile::findOrFail($id);

        // Bookings must keep their priest, so a priest with bookings is only taken off the website.
        if (PriestBooking::where('pujari_profile_id', $pujari->id)->exists()
            || DB::table('booking_assignments')->where('pujari_profile_id', $pujari->id)->exists()) {
            $pujari->update(['is_active' => false]);

            return redirect()->route('admin.verifications.pujaris.index')
                ->with('error', $pujari->display_name . ' has bookings, so the profile was switched off instead of deleted. It no longer appears on the website, and the bookings are kept.');
        }

        $user = $pujari->user;
        $profile = $user?->profile;
        $photo = $profile?->profile_photo;
        $sentPhoto = PriestUpdate::available() ? ($pujari->priestUpdate?->details['photo'] ?? null) : null;

        DB::transaction(function () use ($pujari, $user, $profile) {
            Review::query()->where('reviewable_type', PujariProfile::class)->where('reviewable_id', $pujari->id)->delete();

            // Services, timings, languages and the other details go with the priest (database cascade).
            $pujari->delete();
            $profile?->delete();

            if ($user) {
                // Free the email and mobile, so the same person can be added or register again.
                $user->forceFill(['email' => null, 'mobile' => null])->save();
                $user->delete();
            }
        });

        $this->deletePhoto($photo);
        PriestChanges::deletePhoto($sentPhoto);

        return redirect()->route('admin.verifications.pujaris.index')
            ->with('success', 'Priest deleted successfully.');
    }
}
