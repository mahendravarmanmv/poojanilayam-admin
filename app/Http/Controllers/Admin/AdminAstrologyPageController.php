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
 * Texts and hero image of the website's Astrology page (system_settings, group "astrology").
 * The website falls back to the same defaults when a value has never been saved.
 */
class AdminAstrologyPageController extends Controller
{
    public const GROUP = 'astrology';

    /** key => [label, input type, default, max length, help] */
    public const FIELDS = [
        'astrology.hero_eyebrow' => ['Hero label', 'text', 'Indian Horoscope', 60, 'Small gold text above the title.'],
        'astrology.hero_title' => ['Hero title', 'text', 'Daily Horoscope', 120, ''],
        'astrology.hero_subtitle' => ['Hero description', 'textarea', 'Get your daily predictions based on Vedic astrology. Explore insights for love, career, finance, health, family and more.', 500, ''],
        'astrology.hero_button_text' => ['Hero button text', 'text', "View Today's Horoscope", 60, 'Scrolls down to the horoscope cards.'],
        'astrology.section_title' => ['Horoscope section title', 'text', "Today's Horoscope", 120, 'Shown above the 12 sign cards. For other dates the page says "Horoscope for <date>".'],
        'astrology.empty_message' => ['Message when a date has no horoscope', 'textarea', 'The horoscope for this date will be published soon. Please check back later or choose another date.', 300, ''],
        'astrology.cta_eyebrow' => ['Bottom banner label', 'text', 'Get Deeper Guidance', 60, ''],
        'astrology.cta_title' => ['Bottom banner title', 'text', 'Connect with Expert Astrologers', 120, ''],
        'astrology.cta_text' => ['Bottom banner description', 'textarea', "Get personalized solutions for your life's questions through video, audio or chat consultations.", 500, ''],
        'astrology.cta_button_text' => ['Bottom banner button text', 'text', 'Find an Astrologer', 60, 'Opens the astrologer booking page.'],
    ];

    public const IMAGE_KEY = 'astrology.hero_image';

    private const IMAGE_DIR = 'images/astrology';

    public function edit(): View
    {
        $stored = SystemSetting::query()->where('group', self::GROUP)->pluck('value', 'key');
        $values = collect(self::FIELDS)->mapWithKeys(fn ($field, $key) => [$key => $stored[$key] ?? $field[2]]);

        return view('admin.astrology-page.edit', [
            'fields' => self::FIELDS,
            'values' => $values,
            'heroImage' => $stored[self::IMAGE_KEY] ?? null,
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
                    $this->put($key, trim((string) $validated[$this->inputName($key)]), $label, $order++);
                }

                if ($newImage) {
                    $this->put(self::IMAGE_KEY, $newImage, 'Hero image', 100);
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

        return redirect()->route('admin.astrology-page.edit')
            ->with('success', 'Astrology page saved. Changes show on the website immediately.');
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
        return str_replace('astrology.', '', $key);
    }

    private function saveImage(?UploadedFile $image): ?string
    {
        if (! $image) {
            return null;
        }

        $directory = $this->frontendPublicPath() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::IMAGE_DIR);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Unable to create the astrology image directory.');
        }

        $filename = 'hero-' . Str::uuid()->toString() . '.' . strtolower($image->extension());
        $image->move($directory, $filename);

        return self::IMAGE_DIR . '/' . $filename;
    }

    /** Deletes only files this screen uploaded (never the default hero image). */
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
