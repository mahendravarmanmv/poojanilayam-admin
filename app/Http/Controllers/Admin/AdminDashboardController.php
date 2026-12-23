<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\Attention;
use App\Services\Admin\DashboardStats;
use App\Services\PoojaSlotGenerator;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(Request $request, PoojaSlotGenerator $slots, DashboardStats $stats, Attention $attention): View
    {
        // Weekly poojas always have dates to book for the next 90 days.
        try {
            $slots->topUp();
        } catch (\Throwable $exception) {
            report($exception);
        }

        $range = (string) $request->query('range', '30');
        $range = array_key_exists($range, DashboardStats::RANGES) ? $range : '30';
        $stats->range($range);

        return view('admin.dashboard.index', [
            'range' => $range,
            'ranges' => DashboardStats::RANGES,
            'income' => $stats->income(),
            'bars' => $stats->bars(),
            'health' => $stats->paymentHealth(),
            'customers' => $stats->customers(),
            'week' => $stats->week(),
            'favourites' => $stats->favourites(),
            'latest' => $stats->latest(),
            'website' => $stats->website(),
            'jobs' => $attention->jobs(),
        ]);
    }
}
