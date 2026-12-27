<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketFeedback;
use App\Models\TicketMessage;
use App\Support\Notifier;
use App\Support\TicketSla;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    /**
     * Validation rules for an optional ticket attachment.
     *
     * @return array<int, mixed>
     */
    public static function attachmentRules(): array
    {
        return ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,zip,doc,docx'];
    }

    public static function attachmentMessages(): array
    {
        return [
            'attachment.max' => 'The attachment must be 5 MB or smaller.',
            'attachment.mimes' => 'Attach a picture, PDF, text file, ZIP or Word document.',
        ];
    }

    /**
     * Save the uploaded attachment for a ticket message, when there is one.
     */
    public static function saveAttachment(Request $request, TicketMessage $message): void
    {
        $file = $request->file('attachment');

        if (! $file || ! $file->isValid()) {
            return;
        }

        $path = $file->store('tickets/'.$message->ticket_id, 'local');

        if ($path === false) {
            return;
        }

        $message->update([
            'attachment_path' => $path,
            'attachment_name' => $file->getClientOriginalName(),
            'attachment_size' => $file->getSize(),
        ]);
    }
    public function index(Request $request): View
    {
        return view('tickets.index', [
            'tickets' => $request->user()->tickets()->withCount('messages')->latest()->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('tickets.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'priority' => ['required', Rule::in(Ticket::PRIORITIES)],
            'body' => ['required', 'string', 'max:5000'],
            'attachment' => self::attachmentRules(),
        ], self::attachmentMessages());

        $ticket = Ticket::create([
            'user_id' => $request->user()->id,
            'subject' => $data['subject'],
            'priority' => $data['priority'],
            'status' => 'open',
            'sla_due_at' => TicketSla::dueAt($data['priority']),
        ]);

        $message = $ticket->messages()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_staff' => false,
        ]);
        self::saveAttachment($request, $message);

        $ticket->load('user');
        Notifier::ticketActivity($ticket, $message);

        return redirect()->route('tickets.show', $ticket)
            ->with('status', 'Ticket #'.$ticket->id.' is open. Our team will answer you soon.');
    }

    public function show(Request $request, Ticket $ticket): View
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        // Internal staff notes stay hidden from the customer.
        return view('tickets.show', [
            'ticket' => $ticket->load(['messages' => fn ($query) => $query->where('is_internal', false)->with('user'), 'feedback']),
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'attachment' => self::attachmentRules(),
        ], self::attachmentMessages());

        if ($ticket->status === 'closed') {
            return back()->with('error', 'This ticket is closed. Open a new ticket for a new question.');
        }

        $message = $ticket->messages()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_staff' => false,
        ]);
        self::saveAttachment($request, $message);

        $ticket->update(['status' => 'open', 'closed_at' => null]);
        $ticket->load('user');
        Notifier::ticketActivity($ticket, $message);

        return back()->with('status', 'Your reply is added to ticket #'.$ticket->id.'.');
    }

    public function close(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        if ($ticket->status === 'closed') {
            return back()->with('status', 'Ticket #'.$ticket->id.' is already closed.');
        }

        $ticket->update(['status' => 'closed', 'closed_at' => now()]);

        return back()->with('status', 'Ticket #'.$ticket->id.' is closed. Open a new ticket if you need more help.');
    }

    /**
     * Rate a closed ticket. One rating per ticket.
     */
    public function feedback(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        if ($ticket->status !== 'closed') {
            return back()->with('error', 'Close the ticket first, then rate the support you got.');
        }

        if ($ticket->feedback()->exists()) {
            return back()->with('error', 'You already rated this ticket.');
        }

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'rating.required' => 'Pick a rating from 1 to 5.',
            'rating.between' => 'Pick a rating from 1 to 5.',
        ]);

        TicketFeedback::create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'rating' => (int) $data['rating'],
            'comment' => isset($data['comment']) && trim($data['comment']) !== '' ? trim($data['comment']) : null,
        ]);

        return back()->with('status', 'Thank you. Your rating helps us improve support.');
    }

    /**
     * Download an attachment on a ticket message. The ticket owner and admins can download it.
     */
    public function attachment(Request $request, Ticket $ticket, TicketMessage $message): StreamedResponse
    {
        abort_unless($message->ticket_id === $ticket->id, 404);
        abort_unless($ticket->user_id === $request->user()->id || $request->user()->is_admin, 403);
        abort_if($message->is_internal && ! $request->user()->is_admin, 404);
        abort_unless($message->attachment_path && Storage::disk('local')->exists($message->attachment_path), 404);

        return Storage::disk('local')->download($message->attachment_path, $message->attachment_name ?: 'attachment');
    }
}
