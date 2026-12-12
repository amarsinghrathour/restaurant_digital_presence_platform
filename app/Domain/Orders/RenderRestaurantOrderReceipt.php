<?php

namespace App\Domain\Orders;

use App\Models\RestaurantOrder;
use FPDF;
use Illuminate\Support\Str;
use LogicException;

class RenderRestaurantOrderReceipt
{
    public function __invoke(RestaurantOrder $order): string
    {
        $lines = $order->lines;
        if ($lines->isEmpty()) {
            throw new LogicException('An order receipt requires at least one order line.');
        }

        $pdf = new class('P', 'mm', 'A4') extends FPDF
        {
            public function Footer(): void
            {
                $this->SetY(-12);
                $this->SetFont('Arial', '', 8);
                $this->SetTextColor(110, 110, 110);
                $this->Cell(0, 5, 'Order receipt - Page '.$this->PageNo().'/{nb}', 0, 0, 'C');
            }

            public function pageBreakTrigger(): float
            {
                return $this->PageBreakTrigger;
            }
        };
        $orderReference = $order->display_number ?: $order->order_number;
        $pdf->SetTitle($this->pdfText('Order receipt '.$orderReference, 'Order receipt'));
        $pdf->SetAuthor($this->pdfText($order->restaurant_name, 'Restaurant'));
        $pdf->SetCompression(false);
        $pdf->AliasNbPages();
        $pdf->SetMargins(16, 14, 16);
        $pdf->SetAutoPageBreak(true, 16);

        $addTableHeading = function () use ($pdf): void {
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->SetFillColor(241, 244, 248);
            $pdf->SetDrawColor(210, 216, 224);
            $pdf->Cell(92, 8, 'Item', 1, 0, 'L', true);
            $pdf->Cell(16, 8, 'Qty', 1, 0, 'C', true);
            $pdf->Cell(34, 8, 'Unit price', 1, 0, 'R', true);
            $pdf->Cell(36, 8, 'Amount', 1, 1, 'R', true);
            $pdf->SetFont('Arial', '', 9);
        };

        $pdf->AddPage();
        $pdf->SetTextColor(28, 35, 46);
        $pdf->SetFont('Arial', 'B', 18);
        $pdf->MultiCell(0, 8, $this->pdfText($order->restaurant_name, 'Restaurant'));
        $pdf->SetFont('Arial', 'B', 13);
        $pdf->Cell(0, 7, 'Order receipt', 0, 1);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(95, 6, 'Order: '.$this->pdfText($orderReference, 'Order'), 0, 0);
        $placedAt = $order->placed_at?->setTimezone(config('app.timezone', 'UTC'))->format('d M Y, h:i A T');
        $pdf->Cell(0, 6, 'Placed: '.$placedAt, 0, 1);
        $pdf->Cell(95, 6, 'Table: '.$this->pdfText($order->table_name, 'Table'), 0, 0);
        $pdf->Cell(0, 6, 'Menu: '.$this->pdfText($order->menu_name, 'Menu'), 0, 1);
        $pdf->Ln(5);
        $addTableHeading();

        foreach ($lines as $line) {
            $label = $this->pdfText($line->item_name, 'Menu item');
            if (filled($line->variant_name)) {
                $label .= ' - '.$this->pdfText($line->variant_name, 'Option');
            }
            $wrapped = $this->wrapText($pdf, $label, 88);
            $rowHeight = max(7, count($wrapped) * 5 + 2);
            if ($pdf->GetY() + $rowHeight + 22 > $pdf->pageBreakTrigger()) {
                $pdf->AddPage();
                $addTableHeading();
            }

            $startX = 16;
            $startY = $pdf->GetY();
            $pdf->SetDrawColor(222, 226, 232);
            $pdf->MultiCell(92, 5, implode("\n", $wrapped), 0, 'L');
            $pdf->SetXY($startX + 92, $startY);
            $pdf->Cell(16, $rowHeight, (string) $line->quantity, 0, 0, 'C');
            $pdf->Cell(34, $rowHeight, self::formatAmount($line->unit_price_minor, $order->currency), 0, 0, 'R');
            $pdf->Cell(36, $rowHeight, self::formatAmount($line->line_total_minor, $order->currency), 0, 1, 'R');
            $pdf->Line($startX, $startY + $rowHeight, $startX + 178, $startY + $rowHeight);
        }

        if ($pdf->GetY() + 22 > $pdf->pageBreakTrigger()) {
            $pdf->AddPage();
        }
        $pdf->Ln(4);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(142, 7, 'Subtotal', 0, 0, 'R');
        $pdf->Cell(36, 7, self::formatAmount($order->subtotal_minor, $order->currency), 0, 1, 'R');
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(142, 9, 'Total', 0, 0, 'R');
        $pdf->Cell(36, 9, self::formatAmount($order->total_minor, $order->currency), 0, 1, 'R');

        return $pdf->Output('S');
    }

    public static function formatAmount(int $amountMinor, string $currency): string
    {
        $currencyCode = strtoupper($currency);
        if (preg_match('/\A[A-Z]{3}\z/', $currencyCode) !== 1) {
            throw new LogicException('An order receipt requires a three-letter currency code.');
        }

        $negative = $amountMinor < 0;
        $absoluteMinor = abs($amountMinor);
        $whole = (string) intdiv($absoluteMinor, 100);
        $fraction = str_pad((string) ($absoluteMinor % 100), 2, '0', STR_PAD_LEFT);
        $grouped = self::groupIndianDigits($whole);

        return $currencyCode.' '.($negative ? '-' : '').$grouped.'.'.$fraction;
    }

    /** @return list<string> */
    private function wrapText(FPDF $pdf, string $text, float $width): array
    {
        $words = preg_split('/\s+/', trim($text)) ?: [''];
        $result = [];
        $line = '';

        foreach ($words as $word) {
            if ($line !== '' && $pdf->GetStringWidth($line.' '.$word) <= $width) {
                $line .= ' '.$word;

                continue;
            }
            if ($line !== '') {
                $result[] = $line;
                $line = '';
            }
            if ($pdf->GetStringWidth($word) <= $width) {
                $line = $word;

                continue;
            }

            $part = '';
            foreach (str_split($word) as $character) {
                if ($part !== '' && $pdf->GetStringWidth($part.$character) > $width) {
                    $result[] = $part;
                    $part = '';
                }
                $part .= $character;
            }
            $line = $part;
        }

        if ($line !== '' || $result === []) {
            $result[] = $line;
        }

        return $result;
    }

    private function pdfText(string $value, string $fallback): string
    {
        $ascii = Str::ascii(Str::squish($value));
        $printable = trim(preg_replace('/[^\x20-\x7E]/', '', $ascii) ?? '');

        return $printable !== '' ? $printable : $fallback;
    }

    private static function groupIndianDigits(string $digits): string
    {
        if (strlen($digits) <= 3) {
            return $digits;
        }

        $lastThree = substr($digits, -3);
        $prefix = substr($digits, 0, -3);
        $groups = [];
        while ($prefix !== '') {
            array_unshift($groups, substr($prefix, -2));
            $prefix = strlen($prefix) > 2 ? substr($prefix, 0, -2) : '';
        }

        return implode(',', $groups).','.$lastThree;
    }
}
