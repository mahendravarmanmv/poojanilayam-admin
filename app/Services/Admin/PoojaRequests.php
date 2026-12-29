<?php

namespace App\Services\Admin;

use App\Models\Pooja;
use App\Models\PujariService;
use App\Services\Priests\PriestPoojas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Poojas asked for by priests: approved into the central list, joined with a pooja already there, or rejected. */
class PoojaRequests
{
    public static function isRequest(Pooja $pooja): bool
    {
        return in_array($pooja->status, [PriestPoojas::PENDING, PriestPoojas::REJECTED], true);
    }

    /** Another pooja of the list with the same name. A capital letter or "puja" makes no difference. */
    public static function sameName(string $name, ?int $exceptId = null): ?Pooja
    {
        $key = PriestPoojas::key($name);

        return Pooja::query()->where('status', 'active')->where('is_active', true)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))->get(['id', 'name'])
            ->first(fn (Pooja $pooja) => PriestPoojas::key($pooja->name) === $key);
    }

    /** Priests' own copies of the name follow the central list. Their prices are never touched. */
    public static function syncName(Pooja $pooja): void
    {
        PujariService::query()->where('pooja_id', $pooja->id)->update(['service_name' => Str::limit($pooja->name, 150, '')]);
    }

    /** Call after the corrected details are saved: the pooja joins the list and its priests' packages go live. */
    public static function approve(Pooja $pooja): void
    {
        $pooja->forceFill([
            'status' => 'active', 'is_active' => true, 'review_note' => null,
            'slug' => PriestPoojas::slug($pooja->name, $pooja->id),
        ])->save();
        self::syncName($pooja);
        PujariService::query()->where('pooja_id', $pooja->id)->update(['is_active' => true]);
    }

    /** Nothing is deleted: the priests' packages stay hidden with the pooja and it can still be approved later. */
    public static function reject(Pooja $pooja, ?string $note): void
    {
        $pooja->forceFill(['status' => PriestPoojas::REJECTED, 'is_active' => false, 'review_note' => $note])->save();
        PujariService::query()->where('pooja_id', $pooja->id)->update(['is_active' => false]);
    }

    /**
     * The asked-for pooja is one we have already: its priests, with their packages, move to that one.
     *
     * @return array<int, string> priests who offer the existing pooja already; when there are any, nothing is changed
     */
    public static function useExisting(Pooja $request, Pooja $existing): array
    {
        return DB::transaction(function () use ($request, $existing) {
            $services = PujariService::query()->with('pujariProfile:id,display_name')->where('pooja_id', $request->id)->lockForUpdate()->get();
            $both = PujariService::query()->where('pooja_id', $existing->id)->whereIn('pujari_profile_id', $services->pluck('pujari_profile_id'))->pluck('pujari_profile_id');

            if ($both->isNotEmpty()) {
                return $services->whereIn('pujari_profile_id', $both->all())->map(fn ($service) => (string) $service->pujariProfile?->display_name)->unique()->values()->all();
            }

            PujariService::query()->where('pooja_id', $request->id)->update(['pooja_id' => $existing->id, 'is_active' => true]);
            self::syncName($existing);
            $request->delete();

            return [];
        });
    }
}
