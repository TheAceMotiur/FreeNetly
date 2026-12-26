<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\User;
use App\Support\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function show(): View
    {
        return view('contact');
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
        ], [
            'message.required' => 'Write your message.',
        ]);

        $user = User::where('email', strtolower(trim($data['email'])))->first();

        if ($user) {
            // The sender has an account: save the message as a support ticket.
            $ticket = Ticket::create([
                'user_id' => $user->id,
                'subject' => $data['subject'],
                'priority' => 'normal',
                'status' => 'open',
            ]);

            $ticketMessage = $ticket->messages()->create([
                'user_id' => $user->id,
                'body' => $data['message'],
                'is_staff' => false,
            ]);

            $ticket->load('user');
            Notifier::ticketActivity($ticket, $ticketMessage);

            return back()->with('status', 'Thank you. Your message is saved as ticket #'.$ticket->id.'. Log in to follow it.');
        }

        Notifier::contactMessage($data['name'], $data['email'], $data['subject'], $data['message']);

        return back()->with('status', 'Thank you. Your message is sent. We will reply to your email.');
    }
}
