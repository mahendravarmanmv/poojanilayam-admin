<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ZodiacSign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The 12 rashis on the Astrology page. They are created by the migration,
 * so admins edit them (names, description, order, visibility) but do not add or delete them.
 */
class AdminZodiacSignController extends Controller
{
    public function index(): View
    {
        $signs = ZodiacSign::query()
            ->withCount('horoscopes')
            ->ordered()
            ->get();

        return view('admin.zodiac-signs.index', compact('signs'));
    }

    public function edit(ZodiacSign $zodiacSign): View
    {
        return view('admin.zodiac-signs.edit', ['sign' => $zodiacSign]);
    }

    public function update(Request $request, ZodiacSign $zodiacSign): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'english_name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', 'string', 'max:16'],
            'date_range' => ['nullable', 'string', 'max:60'],
            'element' => ['nullable', 'string', 'max:30'],
            'ruling_planet' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);

        $zodiacSign->update($validated);

        return redirect()->route('admin.zodiac-signs.index')
            ->with('success', "{$zodiacSign->english_name} updated.");
    }
}
