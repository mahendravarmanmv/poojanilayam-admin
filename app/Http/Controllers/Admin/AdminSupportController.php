<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\SupportAttachment;
use App\Models\SupportCategory;
use App\Models\SupportPriority;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\SupportTicketStatusHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Support tickets that customers raise from their website account. */
class AdminSupportController extends Controller
{
    public const STATUSES = ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
        ]);

        $tickets = SupportTicket::query()->with(['customerProfile.user:id,name,email', 'category', 'priority'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when(trim((string) ($filters['search'] ?? '')), function ($q, $term) {
                $like = '%' . addcslashes($term, '\\%_') . '%';
                $q->where(fn ($w) => $w->where('ticket_id', 'like', $like)->orWhere('reference_id', 'like', $like)->orWhere('subject', 'like', $like)
                    ->orWhereHas('customerProfile.user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like)));
            })
            // Tickets still waiting come first, then the newest message.
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate(15)->withQueryString();

        return view('admin.support.index', [
            'tickets' => $tickets,
            'statuses' => self::STATUSES,
            'counts' => SupportTicket::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            // Without issue types and priorities the website form has nothing to choose from.
            'needsOptions' => ! SupportCategory::query()->where('active', true)->exists() || ! SupportPriority::query()->where('active', true)->exists(),
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['customerProfile.user', 'category', 'priority', 'messages.user:id,name', 'attachments', 'statusHistories.changedBy:id,name']);

        return view('admin.support.show', [
            'ticket' => $ticket,
            'statuses' => self::STATUSES,
            'files' => $ticket->attachments->mapWithKeys(fn ($file) => [$file->id => $this->filePath($file) !== null]),
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'message' => ['nullable', 'required_without:status', 'string', 'max:5000'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'is_internal' => ['nullable', 'boolean'],
        ], ['message.required_without' => 'Write a reply or choose a new status.']);

        $message = trim((string) ($data['message'] ?? ''));
        $internal = $request->boolean('is_internal');

        DB::transaction(function () use ($request, $ticket, $data, $message, $internal) {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            $now = now();
            $from = $ticket->status;
            $to = $data['status'] ?? $from;
            $changes = [];

            if ($message !== '') {
                SupportTicketMessage::create([
                    'support_ticket_id' => $ticket->id,
                    'user_id' => $request->user()->id,
                    'sender_type' => 'admin',
                    'message' => $message,
                    'is_internal' => $internal,
                    'sent_at' => $now,
                ]);

                if (! $internal) {
                    $changes += ['last_message_at' => $now, 'first_response_at' => $ticket->first_response_at ?? $now];
                }
            }

            if ($to !== $from) {
                $changes['status'] = $to;
                $changes['resolved_at'] = in_array($to, ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? $now) : null;
                $changes['closed_at'] = $to === 'closed' ? $now : null;
                $changes['closed_by_user_id'] = $to === 'closed' ? $request->user()->id : null;

                SupportTicketStatusHistory::create([
                    'support_ticket_id' => $ticket->id,
                    'from_status' => $from,
                    'to_status' => $to,
                    'changed_by_user_id' => $request->user()->id,
                    'source' => 'admin',
                    'remarks' => 'Changed by our team.',
                    'changed_at' => $now,
                ]);
            }

            $ticket->update($changes);
            $this->tellCustomer($ticket, $message !== '' && ! $internal, $to !== $from ? $to : null);
        });

        return redirect()->route('admin.support.show', $ticket)
            ->with('success', $internal && $message !== '' ? 'Private note saved. The customer cannot see it.' : 'Saved. The customer sees it in their account.');
    }

    /** A file the customer sent with the ticket. The website keeps these outside its public folder. */
    public function attachment(SupportAttachment $attachment): BinaryFileResponse
    {
        $path = $this->filePath($attachment);
        abort_unless($path, 404);

        return response()->download($path, basename($attachment->file_name));
    }

    /** Adds the usual issue types and priorities, so customers can raise tickets. Existing ones are left alone. */
    public function addOptions(): RedirectResponse
    {
        DB::transaction(function () {
            foreach (['BOOKING' => 'Pooja booking', 'PRIEST' => 'Priest booking', 'ORDER' => 'Store order or delivery', 'PAYMENT' => 'Payment or refund', 'DONATION' => 'Donation', 'ACCOUNT' => 'My account', 'OTHER' => 'Something else'] as $code => $name) {
                SupportCategory::query()->firstOrCreate(['category_code' => $code], ['name' => $name, 'active' => true, 'sort_order' => SupportCategory::query()->count() + 1]);
            }
            foreach (['LOW' => 'Low', 'NORMAL' => 'Normal', 'HIGH' => 'High', 'URGENT' => 'Urgent'] as $code => $name) {
                SupportPriority::query()->firstOrCreate(['priority_code' => $code], ['name' => $name, 'active' => true, 'sort_order' => SupportPriority::query()->count() + 1]);
            }
        });

        return redirect()->route('admin.support.index')->with('success', 'Done. Customers can now raise support tickets on the website.');
    }

    private function tellCustomer(SupportTicket $ticket, bool $answered, ?string $status): void
    {
        $userId = $ticket->customerProfile?->user_id;
        if (! $userId || (! $answered && ! in_array($status, ['resolved', 'closed'], true))) {
            return;
        }

        Notification::query()->create([
            'notification_id' => (string) Str::uuid(),
            'user_id' => $userId,
            'event_type' => $answered ? 'support.reply' : 'support.status',
            'notifiable_type' => SupportTicket::class,
            'notifiable_id' => $ticket->id,
            'title' => $answered ? 'New reply to your support ticket' : 'Your support ticket was ' . strtolower(self::STATUSES[$status]),
            'body' => 'Ticket ' . $ticket->ticket_id . ': ' . Str::limit($ticket->subject, 120),
            'data' => ['url' => '/support/ticket/' . rawurlencode($ticket->ticket_id)],
            'priority' => 'normal',
            'status' => 'sent',
            'is_read' => false,
            'sent_at' => now(),
            'deduplication_key' => 'support.' . $ticket->id . '.' . Str::uuid(),
        ]);
    }

    private function filePath(SupportAttachment $file): ?string
    {
        $public = (string) config('store.frontend_public_path');
        $public = preg_match('#^([A-Za-z]:[\\\\/]|/)#', $public) ? $public : base_path($public);
        $folder = realpath(dirname($public) . '/storage/app/private/support-attachments');
        $path = $folder ? realpath($folder . '/' . basename($file->file_path)) : false;

        return $path && str_starts_with($path, $folder) && is_file($path) ? $path : null;
    }
}
