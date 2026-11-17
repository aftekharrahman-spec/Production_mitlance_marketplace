<?php

namespace App\Services\Billing;

use App\Models\Invoice;

/**
 * Generates a self-contained, standards-compliant PDF 1.4 tax invoice document in pure PHP.
 */
class PurePdfInvoiceRenderer
{
    public function render(Invoice $invoice): string
    {
        $lines = $this->buildStreamLines($invoice);
        $contentStream = implode("\n", $lines);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
            6 => '<< /Length '.strlen($contentStream)." >>\nstream\n{$contentStream}\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";

        foreach ($objects as $id => $_body) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    /**
     * @return array<int, string>
     */
    private function buildStreamLines(Invoice $invoice): array
    {
        $details = $invoice->billing_details;
        $buyerName = (string) ($details['name'] ?? 'Marketplace Member');
        $company = (string) ($details['company_name'] ?? '');
        $vatId = (string) ($details['vat_id'] ?? '');
        $country = (string) ($details['country_code'] ?? '');
        $address = (string) ($details['address'] ?? '');

        $cmd = [];

        // Header brand bar
        $cmd[] = '0.09 0.14 0.35 rg';
        $cmd[] = '0 760 595 82 re f';
        $cmd[] = '1 1 1 rg';
        $cmd[] = $this->text(44, 804, 'F2', 20, 'MITLANCE MARKETPLACE');
        $cmd[] = $this->text(44, 782, 'F1', 10, 'TAX INVOICE & ESCROW PAYMENT RECEIPT');
        $cmd[] = $this->text(410, 804, 'F2', 14, $invoice->invoice_number);
        $cmd[] = $this->text(410, 782, 'F1', 10, 'Status: '.strtoupper($invoice->status->value));

        // Reset text color to dark charcoal
        $cmd[] = '0.10 0.12 0.16 rg';
        $cmd[] = $this->text(44, 725, 'F2', 11, 'BILLED TO');
        $cmd[] = $this->text(44, 708, 'F1', 10, $buyerName);

        $y = 693;
        if ($company !== '') {
            $cmd[] = $this->text(44, $y, 'F1', 10, $company);
            $y -= 14;
        }
        if ($vatId !== '') {
            $cmd[] = $this->text(44, $y, 'F1', 10, "VAT / Tax ID: {$vatId}");
            $y -= 14;
        }
        if ($address !== '' || $country !== '') {
            $cmd[] = $this->text(44, $y, 'F1', 10, trim("{$address} {$country}"));
        }

        // Right metadata block
        $cmd[] = $this->text(360, 725, 'F2', 11, 'INVOICE METADATA');
        $cmd[] = $this->text(360, 708, 'F1', 10, 'Issued: '.$invoice->issued_at->format('Y-m-d H:i').' UTC');
        $cmd[] = $this->text(360, 694, 'F1', 10, 'Purpose: '.ucfirst($invoice->purpose));
        $cmd[] = $this->text(360, 680, 'F1', 10, 'Settlement Currency: '.$invoice->currency);

        // Divider rule
        $cmd[] = '0.82 0.85 0.90 RG';
        $cmd[] = '44 635 m 551 635 l S';

        // Line items header
        $cmd[] = $this->text(44, 616, 'F2', 10, 'DESCRIPTION');
        $cmd[] = $this->text(390, 616, 'F2', 10, 'QTY');
        $cmd[] = $this->text(470, 616, 'F2', 10, 'AMOUNT (USD)');
        $cmd[] = '44 608 m 551 608 l S';

        $itemY = 590;
        foreach ($invoice->line_items as $item) {
            $desc = substr((string) $item['description'], 0, 58);
            $qty = (string) $item['qty'];
            $amt = $this->usd((int) $item['total_cents']);

            $cmd[] = $this->text(44, $itemY, 'F1', 10, $desc);
            $cmd[] = $this->text(394, $itemY, 'F1', 10, $qty);
            $cmd[] = $this->text(470, $itemY, 'F1', 10, $amt);
            $itemY -= 20;
        }

        // Totals block
        $totY = min($itemY - 12, 480);
        $cmd[] = '44 '.($totY + 18).' m 551 '.($totY + 18).' l S';
        $cmd[] = $this->text(350, $totY, 'F1', 10, 'Subtotal:');
        $cmd[] = $this->text(470, $totY, 'F1', 10, $this->usd($invoice->subtotal_cents));

        $cmd[] = $this->text(350, $totY - 18, 'F1', 10, 'Buyer Service Fee:');
        $cmd[] = $this->text(470, $totY - 18, 'F1', 10, $this->usd($invoice->fee_cents));

        $cmd[] = $this->text(350, $totY - 36, 'F1', 10, 'Tax:');
        $cmd[] = $this->text(470, $totY - 36, 'F1', 10, $this->usd($invoice->tax_cents));

        $cmd[] = $this->text(350, $totY - 58, 'F2', 12, 'TOTAL PAID:');
        $cmd[] = $this->text(470, $totY - 58, 'F2', 12, $this->usd($invoice->total_cents));

        // Footer
        $cmd[] = '0.45 0.50 0.58 rg';
        $cmd[] = $this->text(44, 60, 'F1', 8, 'Generated by Hirely International Freelance Marketplace. All settlement totals recorded in USD cents.');

        return $cmd;
    }

    private function text(int $x, int $y, string $font, int $size, string $value): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '', $value) ?? '';
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);

        return "BT /{$font} {$size} Tf {$x} {$y} Td ({$escaped}) Tj ET";
    }

    private function usd(int $cents): string
    {
        return '$'.number_format($cents / 100, 2, '.', ',');
    }
}
