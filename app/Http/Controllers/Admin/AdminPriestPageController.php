<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PriestPageLink;
use App\Models\PujariProfile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Changes the short address of a priest's personal page (poojago.com/karthiksharma). */
class AdminPriestPageController extends Controller
{
    public function update(Request $request, int $pujari): RedirectResponse
    {
        $priest = PujariProfile::query()->findOrFail($pujari);

        $request->validate(['handle' => 'required|string|max:100'], [], ['handle' => 'page address']);

        $handle = PriestPageLink::normalize($request->input('handle'));
        $problem = match (true) {
            $priest->verification_status !== 'approved' => 'Approve this priest first. The personal page is made for approved priests only.',
            default => PriestPageLink::problemWith($handle)
                ?? (PriestPageLink::takenByOther($priest, $handle) ? 'Another priest already has this address. Try adding the city, for example.' : null),
        };

        if ($problem === null) {
            try {
                PriestPageLink::assign($priest, $handle);
            } catch (UniqueConstraintViolationException) {
                $problem = 'Another priest already has this address. Please choose another.';
            }
        }

        if ($problem !== null) {
            throw ValidationException::withMessages(['handle' => $problem]);
        }

        return redirect()->to(route('admin.verifications.pujaris.show', $priest) . '#personal-page')
            ->with('success', 'Personal page address saved. The earlier address now opens the new one.');
    }
}
