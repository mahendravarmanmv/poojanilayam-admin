<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Texts and banner image of the website's Priests page (/priests), stored in
 * system_settings, group "priests_page". The priests themselves come from
 * Priests > Manage Priests. The website falls back to the same defaults
 * (App\Services\Priests\PriestsPageContent) when a value has never been saved.
 */
class AdminPriestsPageController extends Controller
{
    public const GROUP = 'priests_page';

    /** key => [label, input type, default, max length, help, required] */
    public const FIELDS = [
        'priests_page.hero_eyebrow' => ['Banner label', 'text', 'Verified Priests', 60, 'Small gold text above the title.', true],
        'priests_page.hero_title' => ['Banner title', 'text', 'Find the right priest for', 120, '', true],
        'priests_page.hero_highlight' => ['Banner title, gold part', 'text', 'every sacred ritual', 80, 'Shown in gold after the title. Leave empty for a plain title.', false],
        'priests_page.hero_subtitle' => ['Banner description', 'textarea', 'Experienced pandits for poojas, homams and life ceremonies, in the language your family prays in.', 400, '', true],
        'priests_page.trust_1' => ['Badge 1', 'text', 'Verified profiles', 40, 'Three short badges under the banner text.', true],
        'priests_page.trust_2' => ['Badge 2', 'text', 'Your language', 40, '', true],
        'priests_page.trust_3' => ['Badge 3', 'text', 'Secure booking', 40, '', true],
        'priests_page.list_eyebrow' => ['Priest list label', 'text', 'Our Pandits', 60, '', true],
        'priests_page.list_title' => ['Priest list title', 'text', 'Book a trusted priest', 120, '', true],
        'priests_page.empty_message' => ['Message when no priest matches', 'textarea', "We couldn't find a priest matching your search. Try another language, location or specialization.", 300, '', true],
        'priests_page.steps_eyebrow' => ['Steps label', 'text', 'Simple Process', 60, '', true],
        'priests_page.steps_title' => ['Steps title', 'text', 'Book a priest with confidence', 120, '', true],
        'priests_page.step_1_title' => ['Step 1 title', 'text', 'Find your priest', 60, '', true],
        'priests_page.step_1_text' => ['Step 1 text', 'textarea', 'Search by language, location or specialization to find a suitable priest.', 200, '', true],
        'priests_page.step_2_title' => ['Step 2 title', 'text', 'Check availability', 60, '', true],
        'priests_page.step_2_text' => ['Step 2 text', 'textarea', 'Review the priest profile and choose an available booking option.', 200, '', true],
        'priests_page.step_3_title' => ['Step 3 title', 'text', 'Book your priest', 60, '', true],
        'priests_page.step_3_text' => ['Step 3 text', 'textarea', 'Share the ritual details and confirm your booking with secure payment.', 200, '', true],
        'priests_page.cta_eyebrow' => ['Bottom banner label', 'text', 'Need guidance?', 60, '', true],
        'priests_page.cta_title' => ['Bottom banner title', 'text', 'Not sure which priest suits your ritual?', 120, '', true],
        'priests_page.cta_text' => ['Bottom banner description', 'textarea', 'Tell us the occasion, date and language, and our team will help you choose.', 300, '', true],
        'priests_page.cta_button_text' => ['Bottom banner button text', 'text', 'Talk to us', 40, 'Opens the Contact Us page.', true],
    ];

    /** Groups of fields as they appear on the screen. */
    public const SECTIONS = [
        'Top banner' => ['hero_eyebrow', 'hero_title', 'hero_highlight', 'hero_subtitle', 'trust_1', 'trust_2', 'trust_3'],
        'Priest list' => ['list_eyebrow', 'list_title', 'empty_message'],
        'How it works' => ['steps_eyebrow', 'steps_title', 'step_1_title', 'step_1_text', 'step_2_title', 'step_2_text', 'step_3_title', 'step_3_text'],
        'Bottom banner' => ['cta_eyebrow', 'cta_title', 'cta_text', 'cta_button_text'],
    ];

    public const IMAGE_KEY = 'priests_page.hero_image';

    public const DEFAULT_IMAGE = 'images/home/priests/priest-4.webp';

    private const IMAGE_DIR = 'images/priests-page';

    public function edit(): View
    {
        $stored = SystemSetting::query()->where('group', self::GROUP)->pluck('value', 'key');
        $values = collect(self::FIELDS)->mapWithKeys(fn ($field, $key) => [$key => $stored[$key] ?? $field[2]]);

        return view('admin.priests-page.edit', [
            'fields' => self::FIELDS,
            'sections' => self::SECTIONS,
            'values' => $values,
            'heroImage' => $stored[self::IMAGE_KEY] ?? null,
            'defaultImage' => self::DEFAULT_IMAGE,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        $attributes = [];
        foreach (self::FIELDS as $key => [$label, $type, $default, $max, $help, $required]) {
            $name = $this->inputName($key);
            $rules[$name] = [$required ? 'required' : 'nullable', 'string', 'max:' . $max];
            $attributes[$name] = $label;
        }
        $rules['hero_image'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
        $rules['remove_hero_image'] = ['nullable', 'boolean'];

        $validated = $request->validate($rules, [], $attributes);

        $oldImage = SystemSetting::query()->where('key', self::IMAGE_KEY)->value('value');
        $newImage = $this->saveImage($request->file('hero_image'));
        $removeImage = ! $newImage && $request->boolean('remove_hero_image');

        try {
            DB::transaction(function () use ($validated, $newImage, $removeImage) {
                $order = 0;
                foreach (self::FIELDS as $key => [$label]) {
                    $this->put($key, trim((string) ($validated[$this->inputName($key)] ?? '')), $label, $order++);
                }

                if ($newImage) {
                    $this->put(self::IMAGE_KEY, $newImage, 'Banner image', 100);
                } elseif ($removeImage) {
                    SystemSetting::query()->where('key', self::IMAGE_KEY)->delete();
                }
            });
        } catch (\Throwable $e) {
            $this->removeImage($newImage);
            throw $e;
        }

        if (($newImage || $removeImage) && $oldImage) {
            $this->removeImage($oldImage);
        }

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

    private function saveImage(?UploadedFile $image): ?string
    {
        if (! $image) {
            return null;
        }

        $directory = $this->frontendPublicPath() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::IMAGE_DIR);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Unable to create the priests page image directory.');
        }

        $filename = 'hero-' . Str::uuid()->toString() . '.' . strtolower($image->extension());
        $image->move($directory, $filename);

        return self::IMAGE_DIR . '/' . $filename;
    }

    /** Deletes only files this screen uploaded (never the default banner image). */
    private function removeImage(?string $path): void
    {
        if (! $path || dirname($path) !== self::IMAGE_DIR) {
            return;
        }

        $basename = basename($path);
        if (! str_starts_with($basename, 'hero-')) {
            return;
        }

        $fullPath = $this->frontendPublicPath() . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, self::IMAGE_DIR) . DIRECTORY_SEPARATOR . $basename;

        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function frontendPublicPath(): string
    {
        $configured = config('store.frontend_public_path');

        if (! $configured) {
            return public_path();
        }

        $isWindowsAbsolutePath = strlen($configured) >= 3
            && ctype_alpha($configured[0])
            && $configured[1] === ':'
            && ($configured[2] === '\\' || $configured[2] === '/');

        $resolved = str_starts_with($configured, DIRECTORY_SEPARATOR) || $isWindowsAbsolutePath
            ? $configured
            : base_path($configured);

        return rtrim($resolved, DIRECTORY_SEPARATOR);
    }
}
