<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PriestUpdate;
use App\Models\PujariProfile;
use App\Services\Admin\PriestChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The private link a priest gets to edit their details, and the team's decision on what they sent. */
class AdminPriestUpdateController extends Controller
{
    public function store(int $pujari): RedirectResponse
    {
        abort_unless(PriestUpdate::available(), 404);
        $priest = PujariProfile::query()->with('user')->findOrFail($pujari);

        if (strlen(preg_replace('/\D/', '', (string) $priest->user?->mobile)) < 10) {
            return $this->back($priest)->with('error', 'Add the priest\'s mobile number first. They need it to open the link.');
        }

        // Shown once: only a fingerprint of the link is saved.
        return $this->back($priest)->with('priest_update_token', PriestUpdate::issue($priest, auth()->id()));
    }

    public function destroy(int $pujari): RedirectResponse
    {
        abort_unless(PriestUpdate::available(), 404);
        $priest = PujariProfile::query()->findOrFail($pujari);
        PriestUpdate::query()->where('pujari_profile_id', $priest->id)->update(['token_hash' => null, 'expires_at' => null]);

        return $this->back($priest)->with('success', 'Link cancelled. It no longer opens.');
    }

    /** Accepts the ticked details, or none of them. */
    public function decide(Request $request, int $pujari): RedirectResponse
    {
        abort_unless(PriestUpdate::available(), 404);
        $data = $request->validate([
            'version' => 'required|string',
            'decision' => 'required|in:accept,refuse',
            'accept' => 'nullable|array',
            'accept.*' => 'string',
        ]);
        $priest = PujariProfile::query()->with('user.profile')->findOrFail($pujari);

        $unused = $waiting = [];
        $accepted = DB::transaction(function () use ($data, $priest, &$unused, &$waiting) {
            $update = PriestChanges::lock($priest, $data['version']);
            if (!$update) {
                return null;
            }

            $details = $update->details;
            $chosen = $data['decision'] === 'accept' ? array_intersect_key($details, array_flip($data['accept'] ?? [])) : [];
            if ($data['decision'] === 'accept' && !$chosen) {
                return [];
            }

            $unused[] = isset($chosen['photo']) ? $priest->user?->profile?->profile_photo : ($details['photo'] ?? null);
            $waiting = PriestChanges::apply($priest, $chosen);
            PriestChanges::clear($update, auth()->id());

            return array_values(array_intersect_key(PriestUpdate::DETAILS, $chosen)) ?: ['none'];
        });

        // Only after everything is saved, so a failed save never loses a photo.
        array_map(PriestChanges::deletePhoto(...), $unused);

        $back = redirect()->route('admin.verifications.pujaris.show', $priest);

        return match (true) {
            $accepted === null => $back->with('error', 'The priest changed something meanwhile, or this was already decided. Please look again.'),
            $accepted === [] => $back->with('error', 'Tick at least one detail to accept, or choose "Do not accept".'),
            $accepted === ['none'] => $back->with('success', 'Not accepted. The priest\'s profile stays as it was.'),
            default => $back->with('success', 'Saved on the profile: ' . implode(', ', $accepted) . '.'
                . ($waiting ? ' Not in the pooja list yet, so please check under Manage Poojas: ' . implode(', ', $waiting) . '.' : '')),
        };
    }

    private function back(PujariProfile $priest): RedirectResponse
    {
        return redirect()->to(route('admin.verifications.pujaris.show', $priest) . '#update-link');
    }
}
