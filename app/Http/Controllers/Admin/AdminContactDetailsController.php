<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Phone, email, hours and address shown on the website (footer, contact page, policies and emails).
 * The website reads system_settings, group "contact", and remembers them for 10 minutes.
 */
class AdminContactDetailsController extends Controller
{
    private const KEYS = ['phone', 'email', 'hours', 'address'];

    public function edit(): View
    {
        return view('admin.contact-details.edit', [
            'details' => SystemSetting::query()->where('group', 'contact')->whereIn('key', self::KEYS)->pluck('value', 'key'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9][0-9\s\-()]{6,28}$/'],
            'email' => ['nullable', 'email', 'max:191'],
            'hours' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
        ], ['phone.regex' => 'Enter a valid phone number, for example +91 98765 43210.']);

        DB::transaction(function () use ($data) {
            foreach (self::KEYS as $order => $key) {
                SystemSetting::query()->updateOrCreate(
                    ['key' => $key],
                    ['group' => 'contact', 'value' => trim((string) ($data[$key] ?? '')), 'value_type' => 'string', 'is_public' => true, 'is_active' => true, 'sort_order' => $order + 1],
                );
            }
        });

        return back()->with('success', 'Contact details saved. The website shows them within 10 minutes.');
    }
}
