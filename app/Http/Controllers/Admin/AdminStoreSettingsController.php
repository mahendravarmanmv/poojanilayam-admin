<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreServiceablePincode;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Store-wide settings (system_settings, group "store") and delivery pincodes.
 * The frontend reads the same rows through App\Services\Store\StoreSettings.
 */
class AdminStoreSettingsController extends Controller
{
    /** key => [label, type, default, help] */
    public const FIELDS = [
        'store.shipping_flat_fee' => ['Delivery charge (₹)', 'decimal', 0, 'Charged on every order below the free-delivery amount. 0 means delivery is always free.'],
        'store.free_shipping_threshold' => ['Free delivery above (₹)', 'decimal', 0, 'Orders at or above this subtotal ship free. 0 turns this off.'],
        'store.cod_enabled' => ['Allow Cash on Delivery', 'boolean', true, 'Customers can pay when the order arrives.'],
        'store.online_payment_enabled' => ['Allow online payment (PayU)', 'boolean', true, 'Needs the PayU key and salt in the website .env.'],
        'store.razorpay_enabled' => ['Allow online payment (Razorpay)', 'boolean', true, 'Needs the Razorpay key ID and secret in the website .env.'],
        'store.restrict_to_serviceable_pincodes' => ['Deliver only to listed pincodes', 'boolean', false, 'When off, every valid Indian pincode is accepted and the list only adds overrides.'],
        'store.default_delivery_days_min' => ['Delivery time from (days)', 'integer', 3, 'Shown to customers as an estimate.'],
        'store.default_delivery_days_max' => ['Delivery time to (days)', 'integer', 7, ''],
        'store.low_stock_threshold' => ['Low stock alert at', 'integer', 5, 'Products at or below this quantity are flagged in admin and show "Only N left" on the Store.'],
        'store.max_quantity_per_item' => ['Maximum quantity per product per order', 'integer', 10, ''],
        'store.payment_window_minutes' => ['Hold stock for unpaid online orders (minutes)', 'integer', 30, 'After this, unpaid online orders are cancelled and stock is released.'],
    ];

    public function edit(Request $request)
    {
        $stored = SystemSetting::query()->where('group', 'store')->pluck('value', 'key');
        $values = collect(self::FIELDS)->mapWithKeys(fn ($field, $key) => [$key => $stored[$key] ?? $field[2]]);

        $pincodes = StoreServiceablePincode::query()
            ->when($request->filled('pincode'), fn ($q) => $q->where('pincode', 'like', preg_replace('/\D/', '', (string) $request->input('pincode')) . '%'))
            ->orderBy('pincode')
            ->paginate(25)
            ->withQueryString();

        return view('admin.store-settings.edit', [
            'fields' => self::FIELDS,
            'values' => $values,
            'pincodes' => $pincodes,
        ]);
    }

    public function update(Request $request)
    {
        $rules = [];
        foreach (self::FIELDS as $key => [$label, $type]) {
            $name = str_replace('.', '_', $key);
            $rules[$name] = match ($type) {
                'decimal' => ['required', 'numeric', 'min:0', 'max:100000'],
                'integer' => ['required', 'integer', 'min:0', 'max:1440'],
                default => ['nullable', 'boolean'],
            };
        }
        $rules['store_payment_window_minutes'] = ['required', 'integer', 'min:10', 'max:1440'];
        $rules['store_max_quantity_per_item'] = ['required', 'integer', 'min:1', 'max:999'];
        $rules['store_default_delivery_days_max'] = ['required', 'integer', 'min:0', 'max:90', 'gte:store_default_delivery_days_min'];

        $validated = $request->validate($rules, [], collect(self::FIELDS)->mapWithKeys(fn ($f, $k) => [str_replace('.', '_', $k) => $f[0]])->all());

        if (! $request->boolean('store_cod_enabled') && ! $request->boolean('store_online_payment_enabled') && ! $request->boolean('store_razorpay_enabled')) {
            return back()->withErrors(['store_cod_enabled' => 'Keep at least one payment method switched on, or customers cannot check out.'])->withInput();
        }

        DB::transaction(function () use ($validated, $request) {
            $order = 0;
            foreach (self::FIELDS as $key => [$label, $type, $default, $help]) {
                $name = str_replace('.', '_', $key);
                $value = $type === 'boolean' ? ($request->boolean($name) ? '1' : '0') : (string) $validated[$name];

                SystemSetting::query()->updateOrCreate(['key' => $key], [
                    'group' => 'store',
                    'value' => $value,
                    'value_type' => $type,
                    'is_public' => false,
                    'is_active' => true,
                    'description' => $label,
                    'sort_order' => $order++,
                ]);
            }
        });

        return redirect()->route('admin.store-settings.edit')->with('success', 'Store settings saved. They apply on the website immediately.');
    }

    /** Add one pincode or many (one per line or comma separated). */
    public function storePincodes(Request $request)
    {
        $validated = $request->validate([
            'pincodes' => ['required', 'string', 'max:20000'],
            'city' => ['nullable', 'string', 'max:150'],
            'state' => ['nullable', 'string', 'max:150'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'delivery_days_min' => ['nullable', 'integer', 'min:0', 'max:90'],
            'delivery_days_max' => ['nullable', 'integer', 'min:0', 'max:90', 'gte:delivery_days_min'],
            'cod_available' => ['nullable', 'boolean'],
        ]);

        $codes = collect(preg_split('/[\s,;]+/', $validated['pincodes']))->map(fn ($c) => trim($c))->filter()->unique();
        $invalid = $codes->reject(fn ($c) => preg_match('/^[1-9][0-9]{5}$/', $c));

        if ($invalid->isNotEmpty()) {
            return back()->withErrors(['pincodes' => 'These are not valid 6-digit pincodes: ' . $invalid->take(10)->implode(', ')])->withInput();
        }

        DB::transaction(function () use ($codes, $validated, $request) {
            foreach ($codes as $code) {
                StoreServiceablePincode::query()->updateOrCreate(['pincode' => $code], [
                    'city' => $validated['city'] ?? null,
                    'state' => $validated['state'] ?? null,
                    'shipping_fee' => $validated['shipping_fee'] ?? null,
                    'delivery_days_min' => $validated['delivery_days_min'] ?? null,
                    'delivery_days_max' => $validated['delivery_days_max'] ?? null,
                    'cod_available' => $request->boolean('cod_available', true),
                    'is_active' => true,
                ]);
            }
        });

        return redirect()->route('admin.store-settings.edit')->with('success', $codes->count() . ' pincode(s) saved.');
    }

    public function updatePincode(Request $request, StoreServiceablePincode $pincode)
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'cod_available' => ['required', 'boolean'],
        ]);
        $pincode->update($validated);

        return back()->with('success', "Pincode {$pincode->pincode} updated.");
    }

    public function destroyPincode(StoreServiceablePincode $pincode)
    {
        $pincode->delete();

        return back()->with('success', "Pincode {$pincode->pincode} removed from the list.");
    }
}
