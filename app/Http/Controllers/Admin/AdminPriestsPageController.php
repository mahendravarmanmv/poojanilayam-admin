<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Texts of the website's Priests page (/priests), stored in system_settings,
 * group "priests_page". The priests themselves come from Priests > Manage Priests,
 * and their star ratings from published reviews. The website falls back to the
 * same defaults (App\Services\Priests\PriestsPageContent) when a value has never been saved.
 */
class AdminPriestsPageController extends Controller
{
    public const GROUP = 'priests_page';

    /** key => [label, input type, default, max length, help] */
    public const FIELDS = [
        'priests_page.list_eyebrow' => ['Page heading label', 'text', 'Our Pandits', 60, 'Small gold text above the page heading.'],
        'priests_page.list_title' => ['Page heading', 'text', 'Book a trusted priest', 120, 'Main title at the top of the page, above the search bar.'],
        'priests_page.empty_message' => ['Message when no priest matches', 'textarea', "We couldn't find a priest matching your search. Try another language, location or specialization.", 300, ''],
        'priests_page.steps_eyebrow' => ['Steps label', 'text', 'Simple Process', 60, ''],
        'priests_page.steps_title' => ['Steps title', 'text', 'Book a priest with confidence', 120, ''],
        'priests_page.step_1_title' => ['Step 1 title', 'text', 'Find your priest', 60, ''],
        'priests_page.step_1_text' => ['Step 1 text', 'textarea', 'Search by language, location or specialization to find a suitable priest.', 200, ''],
        'priests_page.step_2_title' => ['Step 2 title', 'text', 'Check availability', 60, ''],
        'priests_page.step_2_text' => ['Step 2 text', 'textarea', 'Review the priest profile and choose an available booking option.', 200, ''],
        'priests_page.step_3_title' => ['Step 3 title', 'text', 'Book your priest', 60, ''],
        'priests_page.step_3_text' => ['Step 3 text', 'textarea', 'Share the ritual details and confirm your booking with secure payment.', 200, ''],
        'priests_page.cta_eyebrow' => ['Bottom banner label', 'text', 'Need guidance?', 60, ''],
        'priests_page.cta_title' => ['Bottom banner title', 'text', 'Not sure which priest suits your ritual?', 120, ''],
        'priests_page.cta_text' => ['Bottom banner description', 'textarea', 'Tell us the occasion, date and language, and our team will help you choose.', 300, ''],
        'priests_page.cta_button_text' => ['Bottom banner button text', 'text', 'Talk to us', 40, 'Opens the Contact Us page.'],
    ];

    /** Groups of fields as they appear on the screen. */
    public const SECTIONS = [
        'Page heading and priest list' => ['list_eyebrow', 'list_title', 'empty_message'],
        'Bottom banner' => ['cta_eyebrow', 'cta_title', 'cta_text', 'cta_button_text'],
        'How it works' => ['steps_eyebrow', 'steps_title', 'step_1_title', 'step_1_text', 'step_2_title', 'step_2_text', 'step_3_title', 'step_3_text'],
    ];

    public function edit(): View
    {
        $stored = SystemSetting::query()->where('group', self::GROUP)->pluck('value', 'key');
        $values = collect(self::FIELDS)->mapWithKeys(fn ($field, $key) => [$key => $stored[$key] ?? $field[2]]);

        return view('admin.priests-page.edit', [
            'fields' => self::FIELDS,
            'sections' => self::SECTIONS,
            'values' => $values,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        $attributes = [];
        foreach (self::FIELDS as $key => [$label, $type, $default, $max]) {
            $name = $this->inputName($key);
            $rules[$name] = ['required', 'string', 'max:' . $max];
            $attributes[$name] = $label;
        }

        $validated = $request->validate($rules, [], $attributes);

        DB::transaction(function () use ($validated) {
            $order = 0;
            foreach (self::FIELDS as $key => [$label]) {
                $this->put($key, trim((string) $validated[$this->inputName($key)]), $label, $order++);
            }
        });

        return redirect()->route('admin.priests-page.edit')
            ->with('success', 'Priests page saved. Changes show on the website immediately.');
    }

    private function put(string $key, string $value, string $label, int $order): void
    {
        SystemSetting::query()->updateOrCreate(['key' => $key], [
            'group' => self::GROUP,
            'value' => $value,
            'value_type' => 'string',
            'is_public' => true,
            'is_active' => true,
            'description' => $label,
            'sort_order' => $order,
        ]);
    }

    private function inputName(string $key): string
    {
        return str_replace('priests_page.', '', $key);
    }
}
