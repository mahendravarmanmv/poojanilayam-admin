<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Services\Admin\DashboardStats;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Emails collected by the newsletter box of the website footer. */
class AdminNewsletterController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim(mb_substr((string) $request->query('search', ''), 0, 100));

        return view('admin.newsletter.index', [
            'subscribers' => NewsletterSubscriber::query()
                ->when($search !== '', fn ($q) => $q->where('email', 'like', '%' . addcslashes($search, '\\%_') . '%'))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function export(): StreamedResponse
    {
        return Csv::download('newsletter-' . now(DashboardStats::ZONE)->format('Y-m-d') . '.csv', ['Email', 'Joined (IST)'],
            NewsletterSubscriber::query()->latest('id')->cursor()
                ->map(fn ($row) => [$row->email, $row->created_at?->timezone(DashboardStats::ZONE)->format('Y-m-d H:i')]));
    }

    public function destroy(NewsletterSubscriber $subscriber): RedirectResponse
    {
        $subscriber->delete();

        return back()->with('success', $subscriber->email . ' was removed from the newsletter list.');
    }
}
