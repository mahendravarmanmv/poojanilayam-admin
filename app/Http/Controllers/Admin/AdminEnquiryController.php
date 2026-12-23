<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactEnquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Messages sent from the website contact page. */
class AdminEnquiryController extends Controller
{
    public const STATUSES = ['new' => 'New', 'in_progress' => 'In progress', 'responded' => 'Answered', 'closed' => 'Closed'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
        ]);

        $enquiries = ContactEnquiry::query()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when(trim((string) ($filters['search'] ?? '')), function ($q, $term) {
                $like = '%' . addcslashes($term, '\\%_') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like)
                    ->orWhere('subject', 'like', $like)->orWhere('message', 'like', $like));
            })
            ->latest('id')->paginate(20)->withQueryString();

        return view('admin.enquiries.index', [
            'enquiries' => $enquiries,
            'statuses' => self::STATUSES,
            'counts' => ContactEnquiry::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(ContactEnquiry $enquiry): View
    {
        return view('admin.enquiries.show', ['enquiry' => $enquiry->load('responder:id,name'), 'statuses' => self::STATUSES]);
    }

    public function update(Request $request, ContactEnquiry $enquiry): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'admin_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        // Remember who answered first, and when.
        if ($data['status'] === 'responded' && ! $enquiry->responded_at) {
            $data += ['responded_at' => now(), 'responded_by' => $request->user()->id];
        } elseif (in_array($data['status'], ['new', 'in_progress'], true)) {
            $data += ['responded_at' => null, 'responded_by' => null];
        }

        $enquiry->update($data);

        return redirect()->route('admin.enquiries.show', $enquiry)->with('success', 'Enquiry saved.');
    }

    public function destroy(ContactEnquiry $enquiry): RedirectResponse
    {
        $enquiry->delete();

        return redirect()->route('admin.enquiries.index')->with('success', 'Enquiry deleted.');
    }
}
