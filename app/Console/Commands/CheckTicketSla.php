<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Support\Notifier;
use Illuminate\Console\Command;

class CheckTicketSla extends Command
{
    protected $signature = 'tickets:sla-check';

    protected $description = 'Alert staff about tickets that passed their reply time target';

    public function handle(): int
    {
        $tickets = Ticket::with('user')
            ->where('status', '!=', 'closed')
            ->whereNull('first_responded_at')
            ->whereNull('sla_alerted_at')
            ->whereNotNull('sla_due_at')
            ->where('sla_due_at', '<=', now())
            ->get();

        foreach ($tickets as $ticket) {
            $ticket->forceFill(['sla_alerted_at' => now()])->save();

            $priority = ucfirst($ticket->priority);
            Notifier::adminAlert(
                'ticket-sla-'.$ticket->id,
                'Ticket #'.$ticket->id.' is past its reply time ('.$priority.' priority).'
                .' Subject: '.$ticket->subject
                .'. Customer: '.($ticket->user->name ?? 'unknown').' ('.($ticket->user->email ?? 'no email').').'
                .' Open: '.route('admin.tickets.show', $ticket)
            );
        }

        $this->info($tickets->count().' overdue ticket(s) reported.');

        return self::SUCCESS;
    }
}
