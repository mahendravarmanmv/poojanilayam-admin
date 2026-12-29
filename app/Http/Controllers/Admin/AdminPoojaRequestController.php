<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pooja;
use App\Services\Admin\PoojaRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Decisions on a pooja a priest asked for. Approving happens on the pooja form itself, with the corrected details. */
class AdminPoojaRequestController extends Controller
{
    public function reject(Request $request, Pooja $pooja): RedirectResponse
    {
        if (! PoojaRequests::isRequest($pooja)) {
            return $this->decided($pooja);
        }
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:500']]);
        PoojaRequests::reject($pooja, $data['review_note'] ?? null);

        return redirect()->route('admin.poojas.index')
            ->with('success', '"' . $pooja->name . '" is rejected. It and its packages stay hidden from the website.');
    }

    public function useExisting(Request $request, Pooja $pooja): RedirectResponse
    {
        if (! PoojaRequests::isRequest($pooja)) {
            return $this->decided($pooja);
        }
        $data = $request->validate([
            'existing_id' => ['required', 'integer', Rule::exists('poojas', 'id')->where('status', 'active')->where('is_active', true)->whereNull('deleted_at')],
        ], [], ['existing_id' => 'pooja from the list']);

        $existing = Pooja::query()->findOrFail($data['existing_id']);
        if ($both = PoojaRequests::useExisting($pooja, $existing)) {
            return back()->with('error', implode(', ', $both) . ' already offers "' . $existing->name . '". Open the priest\'s page and keep only one of the two poojas, then try again.');
        }

        return redirect()->route('admin.poojas.index')
            ->with('success', 'Done. The priest\'s packages are now live under "' . $existing->name . '".');
    }

    private function decided(Pooja $pooja): RedirectResponse
    {
        return redirect()->route('admin.poojas.edit', $pooja)->with('error', 'This pooja was already decided.');
    }
}
