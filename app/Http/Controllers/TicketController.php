<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TicketController extends Controller
{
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
        ]);

        $ticket = Ticket::create([
            'user_id' => $request->user()->id,
            'subject' => $data['subject'],
            'priority' => $data['priority'],
            'status' => 'open',
        ]);

        $message = $ticket->messages()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_staff' => false,
        ]);

        $ticket->load('user');
        Notifier::ticketActivity($ticket, $message);

        return redirect()->route('tickets.show', $ticket)
            ->with('status', 'Ticket #'.$ticket->id.' is open. Our team will answer you soon.');
    }

    public function show(Request $request, Ticket $ticket): View
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        return view('tickets.show', [
            'ticket' => $ticket->load(['messages.user']),
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        if ($ticket->status === 'closed') {
            return back()->with('error', 'This ticket is closed. Open a new ticket for a new question.');
        }

        $message = $ticket->messages()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_staff' => false,
        ]);

        $ticket->update(['status' => 'open']);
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

        $ticket->update(['status' => 'closed']);

        return back()->with('status', 'Ticket #'.$ticket->id.' is closed. Open a new ticket if you need more help.');
    }
}
