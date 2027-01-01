<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class FaqController extends Controller
{
    public function index(): View
    {
        return view('faq', [
            'faqs' => self::questions(),
        ]);
    }

    /**
     * Common questions and answers about FreeNetly services.
     *
     * @return list<array{q: string, a: string}>
     */
    public static function questions(): array
    {
        return [
            [
                'q' => 'How do I buy web hosting?',
                'a' => 'Pick a plan on the web hosting page and add it to your cart. Choose a domain name or use one you own. Then finish the checkout and pay the invoice. We send your hosting account details by email when the payment is done.',
            ],
            [
                'q' => 'How do I register a domain name?',
                'a' => 'Search for your name on the domains page. Add it to your cart, finish the checkout and pay the invoice. The domain becomes active on your account after the payment.',
            ],
            [
                'q' => 'Can I move a domain from another shop to FreeNetly?',
                'a' => 'Yes. Open the transfer a domain in page and enter the transfer code from your current registrar. We start the transfer when you pay the invoice. A transfer usually takes several days to finish. You can also move a domain out: ask from your dashboard and our team sends you the transfer code.',
            ],
            [
                'q' => 'How can I pay an invoice?',
                'a' => 'Open the invoice page. When card payment is ready for your invoice, press the Polar button to pay by card. For other orders, follow the payment details on the invoice. We mark the invoice as paid when the money arrives.',
            ],
            [
                'q' => 'Can I get a refund?',
                'a' => 'Yes. You can ask for a full refund on a paid invoice within 30 days of payment. Open the invoice and press Request a refund. Our team checks the request and sends the money back to your payment method. When we approve a refund, the services on that invoice stop.',
            ],
            [
                'q' => 'How do renewals and auto-renew work?',
                'a' => 'We send you a reminder before a service expires. You can renew from your dashboard or from the reminder link. When auto-renew is on, we email you before the charge date. If an invoice stays unpaid, we send notices and may suspend the service.',
            ],
            [
                'q' => 'Can I change my hosting plan later?',
                'a' => 'Yes. Open your dashboard and choose to change the plan. We make a new invoice for the difference. A downgrade starts when the current plan renews.',
            ],
            [
                'q' => 'How do I get help?',
                'a' => 'Search the help center first. If you still need help, open a support ticket from your dashboard or use the contact page. High priority tickets get the fastest reply. You can see the expected reply time on your ticket.',
            ],
            [
                'q' => 'How do I keep my account safe?',
                'a' => 'Use a strong password. Turn on two-step login from your profile. You can get a code by email or use an authenticator app with backup codes. We also email you when a new login happens.',
            ],
            [
                'q' => 'Do I get a proper invoice for tax?',
                'a' => 'Yes. Every payment makes an invoice with your business details and tax lines. Open the invoice and press Download PDF to get a copy for your records.',
            ],
            [
                'q' => 'How can I check if your services are up?',
                'a' => 'Open the system status page. It shows the state of each service, active incidents and past updates. You can also subscribe to get an email when we post an incident.',
            ],
        ];
    }
}
