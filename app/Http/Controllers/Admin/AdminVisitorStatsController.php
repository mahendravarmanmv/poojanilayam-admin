<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Analytics\VisitorStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Website visitors block of the dashboard, loaded after the page so Google never slows it down. */
class AdminVisitorStatsController extends Controller
{
    public function show(VisitorStats $stats): Response
    {
        return response()
            ->view('admin.dashboard._visitors', [
                'configured' => $stats->isConfigured(),
                'report' => $stats->report(),
                'online' => $stats->online(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function online(VisitorStats $stats): JsonResponse
    {
        return response()->json($stats->online() ?? ['now' => null, 'half_hour' => null])
            ->header('Cache-Control', 'no-store, private');
    }
}
