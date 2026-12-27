<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TicketController as CustomerTicketController;
use App\Models\CannedReply;
use App\Models\Ticket;
use App\Support\Activity;
use App\Support\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = in_array($status, Ticket::STATUSES, true) ? $status : null;
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';
        $overdue = $request->boolean('overdue');

        $tickets = Ticket::with('user')
            ->withCount('messages')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($overdue, fn ($query) => $query
                ->where('status', '!=', 'closed')
                ->whereNull('first_responded_at')
                ->whereNotNull('sla_due_at')
                ->where('sla_due_at', '<', now()))
            ->when($q !== '', function ($query) use ($q, $like) {
                $query->where(function ($inner) use ($q, $like) {
                    $inner->where('subject', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));

                    if (ctype_digit($q)) {
                        $inner->orWhere('id', (int) $q);
                    }
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.tickets.index', [
            'tickets' => $tickets,
            'status' => $status,
            'q' => $q,
            'overdue' => $overdue,
            'overdueCount' => Ticket::where('status', '!=', 'closed')
                ->whereNull('first_responded_at')
                ->whereNotNull('sla_due_at')
                ->where('sla_due_at', '<', now())
                ->count(),
            'counts' => Ticket::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(Ticket $ticket): View
    {
        return view('admin.tickets.show', [
            'ticket' => $ticket->load(['messages.user', 'user', 'feedback']),
            'cannedReplies' => CannedReply::orderBy('title')->get(),
        ]);
    }

    /**
     * Add a private note for the team. The customer cannot see it and gets no email.
     */
    public function note(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ], [
            'body.required' => 'Write the note first.',
        ]);

        $ticket->messages()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_staff' => true,
            'is_internal' => true,
        ]);

        Activity::log('ticket.note', 'Internal note added to ticket #'.$ticket->id, ['ticket_id' => $ticket->id]);

        return back()->with('status', 'Internal note added. Only the team can see it.');
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'attachment' => CustomerTicketController::attachmentRules(),
        ], CustomerTicketController::attachmentMessages());

        $message = $ticket->messages()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_staff' => true,
        ]);
        CustomerTicketController::saveAttachment($request, $message);

        $ticket->update([
            'status' => 'answered',
            'closed_at' => null,
            'first_responded_at' => $ticket->first_responded_at ?? now(),
        ]);
        $ticket->load('user');
        Notifier::ticketActivity($ticket, $message);

        return back()->with('status', 'Your reply is sent to the customer.');
    }

    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Ticket::STATUSES)],
        ]);

        $status = $data['status'];

        $ticket->update([
            'status' => $status,
            'closed_at' => $status === 'closed' ? ($ticket->closed_at ?? now()) : null,
        ]);

        Activity::log('ticket.status', 'Ticket #'.$ticket->id.' is now '.$status.'.', ['ticket_id' => $ticket->id]);

        return back()->with('status', 'Ticket #'.$ticket->id.' is now '.$status.'.');
    }
}
