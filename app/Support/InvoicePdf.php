<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Support\Str;

/**
 * Small PDF writer for invoices. It makes a one or multi page A4 file with
 * Helvetica text, so no extra library is needed.
 */
class InvoicePdf
{
    private string $content = '';

    private float $y = 800.0;

    /** @var list<string> */
    private array $pages = [];

    public static function render(Invoice $invoice): string
    {
        return (new self())->build($invoice);
    }

    private function build(Invoice $invoice): string
    {
        $invoice->loadMissing(['user', 'orders']);
        $business = Tax::business();
        $extraItems = is_array($invoice->meta['items'] ?? null) ? $invoice->meta['items'] : [];
        $subtotal = $invoice->orders->isNotEmpty()
            ? (float) $invoice->orders->sum(fn ($order) => (float) $order->amount)
            : (float) collect($extraItems)->sum(fn ($item) => (float) ($item['amount'] ?? 0));

        $this->newPage();

        // Header: business details on the left, invoice label on the right.
        $this->put($business['name'], 18, true, 50);
        $this->putRight('INVOICE', 18, true);
        $this->y -= 18;
        $this->put('Web hosting and domain names', 9, false, 50);
        $this->putRight('No. '.$invoice->number, 11, true);
        $this->y -= 14;

        foreach (explode("\n", $business['address']) as $line) {
            $line = trim($line);

            if ($line !== '') {
                $this->ensure(14);
                $this->put($line, 9, false, 50);
                $this->y -= 12;
            }
        }

        if ($business['email'] !== '') {
            $this->ensure(14);
            $this->put('Email: '.$business['email'], 9, false, 50);
            $this->y -= 12;
        }

        if ($business['tax_number'] !== '') {
            $this->ensure(14);
            $this->put('Tax number: '.$business['tax_number'], 9, false, 50);
            $this->y -= 12;
        }

        $this->y -= 14;
        $this->ensure(80);

        $this->put('BILLED TO', 8, true, 50);
        $this->put('INVOICE DETAILS', 8, true, 330);
        $this->y -= 15;
        $this->put($invoice->user->name ?? 'Deleted user', 11, true, 50);
        $this->put('Status: '.$invoice->statusLabel(), 9, false, 330);
        $this->y -= 13;
        $this->put($invoice->user->email ?? '', 9, false, 50);
        $this->put('Issued: '.($invoice->created_at?->format('M j, Y') ?? '—'), 9, false, 330);
        $this->y -= 13;

        $details = [
            'Due date: '.($invoice->due_date?->format('M j, Y') ?? '—'),
            'Paid on: '.($invoice->paid_at?->format('M j, Y') ?? '—'),
        ];

        if ($invoice->paymentMethodLabel()) {
            $details[] = 'Payment method: '.$invoice->paymentMethodLabel();
        }

        if ($invoice->payment_reference) {
            $details[] = 'Reference: '.$invoice->payment_reference;
        }

        if ($invoice->coupon_code) {
            $details[] = 'Promo code: '.$invoice->coupon_code;
        }

        foreach ($details as $line) {
            $this->ensure(14);
            $this->put($line, 9, false, 330);
            $this->y -= 13;
        }

        $this->y -= 10;
        $this->ensure(60);

        // Items table.
        $this->put('ITEM', 8, true, 50);
        $this->put('DETAILS', 8, true, 260);
        $this->putRight('AMOUNT', 8, true);
        $this->y -= 8;
        $this->ensure(20);
        $this->hr();
        $this->y -= 6;

        if ($invoice->orders->isEmpty()) {
            if ($extraItems === []) {
                $this->ensure(20);
                $this->put('No items on this invoice.', 9, false, 50);
                $this->y -= 16;
            }

            foreach ($extraItems as $item) {
                $this->ensure(20);
                $this->put(Str::limit((string) ($item['description'] ?? 'Item'), 40), 9, true, 50);
                $this->put('Service', 8, false, 260);
                $this->putRight('$'.number_format((float) ($item['amount'] ?? 0), 2), 9);
                $this->y -= 16;
            }
        }

        foreach ($invoice->orders as $order) {
            $this->ensure(20);

            $details = ucfirst($order->type).' · '.$order->statusLabel();

            if ($order->type === 'hosting') {
                $details .= ' · monthly';
            } elseif ($order->type === 'addon') {
                $details .= ' · one-time';
            } else {
                $details .= ' · '.(int) ($order->meta['years'] ?? 1).' year';
            }

            $this->put(Str::limit($order->item_name, 40), 9, true, 50);
            $this->put(Str::limit($details, 46), 8, false, 260);
            $this->putRight('$'.number_format((float) $order->amount, 2), 9);
            $this->y -= 16;
        }

        $this->ensure(24);
        $this->hr();
        $this->y -= 12;

        // Totals block.
        $this->ensure(90);
        $this->totalRow('Subtotal', $subtotal);

        if ((float) $invoice->discount > 0) {
            $this->totalRow('Discount'.($invoice->coupon_code ? ' ('.$invoice->coupon_code.')' : ''), -(float) $invoice->discount);
        }

        if ((float) $invoice->tax_amount > 0) {
            $rate = (float) $invoice->tax_rate > 0
                ? ' ('.rtrim(rtrim(number_format((float) $invoice->tax_rate, 2, '.', ''), '0'), '.').'%)'
                : '';
            $this->totalRow(($invoice->tax_label ?: 'Tax').$rate, (float) $invoice->tax_amount);
        }

        if ((float) $invoice->credit_used > 0) {
            $this->totalRow('Account credit', -(float) $invoice->credit_used);
        }

        $this->ensure(24);
        $this->y -= 4;
        $this->hr();
        $this->y -= 4;
        $this->put('TOTAL DUE', 11, true, 360);
        $this->putRight('$'.number_format((float) $invoice->amount, 2), 12, true);
        $this->y -= 20;

        if ($invoice->credit_note_number) {
            $this->ensure(30);
            $this->wrapped(
                'Credit note '.$invoice->credit_note_number
                .($invoice->credited_at ? ' issued on '.$invoice->credited_at->format('M j, Y') : '')
                .' for $'.number_format((float) $invoice->amount, 2).'. This invoice is cancelled and credited in full.',
                9,
                100
            );
            $this->y -= 6;
        }

        if ($invoice->payment_note) {
            $this->ensure(30);
            $this->wrapped('Payment note: '.trim($invoice->payment_note), 9, 100);
            $this->y -= 6;
        }

        if ($invoice->notes) {
            $this->ensure(30);
            $this->wrapped('Note: '.trim($invoice->notes), 9, 100);
            $this->y -= 6;
        }

        $this->ensure(30);
        $this->y -= 6;
        $this->put('Thank you for your business.', 9, true, 50);
        $this->putRight('Generated '.now()->format('M j, Y'), 8);

        $this->pages[] = $this->content;

        return $this->assemble();
    }

    private function totalRow(string $label, float $amount, string $prefix = ''): void
    {
        $this->ensure(16);
        $this->put($label, 9, false, 360);
        $this->putRight($prefix.($amount < 0 ? '-$' : '$').number_format(abs($amount), 2), 10);
        $this->y -= 15;
    }

    private function wrapped(string $text, float $size, int $maxChars): void
    {
        foreach (explode("\n", wordwrap($text, $maxChars, "\n", true)) as $line) {
            $this->ensure(14);
            $this->put($line, $size, false, 50);
            $this->y -= 12;
        }
    }

    private function ensure(float $needed): void
    {
        if ($this->y - $needed < 60) {
            $this->newPage();
        }
    }

    private function newPage(): void
    {
        if (trim($this->content) !== '') {
            $this->pages[] = $this->content;
        }

        $this->content = '';
        $this->y = 800.0;
    }

    private function put(string $text, float $size = 10, bool $bold = false, float $x = 50): void
    {
        $font = $bold ? '/F2' : '/F1';

        $this->content .= sprintf(
            "BT %s %.1f Tf %.1f %.1f Td (%s) Tj ET\n",
            $font,
            $size,
            $x,
            $this->y,
            $this->escape($text)
        );
    }

    private function putRight(string $text, float $size = 10, bool $bold = false, float $right = 545): void
    {
        $width = strlen($this->escape($text)) * $size * ($bold ? 0.56 : 0.5);
        $this->put($text, $size, $bold, max(50, $right - $width));
    }

    private function hr(): void
    {
        $this->content .= sprintf("0.6 w 50 %.1f m 545 %.1f l S\n", $this->y, $this->y);
    }

    private function escape(string $text): string
    {
        $text = str_replace(["\r", "\n", "\t"], ' ', $text);
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);

        if ($converted !== false) {
            $text = $converted;
        }

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private function assemble(): string
    {
        /** @var list<string> $objects */
        $objects = [];
        $add = function (string $body) use (&$objects): int {
            $objects[] = $body;

            return count($objects);
        };

        $catalogId = $add('');
        $pagesId = $add('');
        $regularId = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $boldId = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

        $pageIds = [];

        foreach ($this->pages as $content) {
            $streamId = $add('<< /Length '.strlen($content)." >>\nstream\n".$content."endstream");
            $pageIds[] = $add(
                '<< /Type /Page /Parent '.$pagesId.' 0 R /MediaBox [0 0 595 842]'
                .' /Resources << /Font << /F1 '.$regularId.' 0 R /F2 '.$boldId.' 0 R >> >>'
                .' /Contents '.$streamId.' 0 R >>'
            );
        }

        $objects[$catalogId - 1] = '<< /Type /Catalog /Pages '.$pagesId.' 0 R >>';
        $objects[$pagesId - 1] = '<< /Type /Pages /Kids ['
            .implode(' ', array_map(fn ($id) => $id.' 0 R', $pageIds))
            .'] /Count '.count($pageIds).' >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$body."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n"."0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= 'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root '.$catalogId." 0 R >>\n";
        $pdf .= 'startxref'."\n".$xref."\n".'%%EOF';

        return $pdf;
    }
}
