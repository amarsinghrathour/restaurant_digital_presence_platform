<?php

namespace App\Domain\Orders;

use App\Models\RestaurantOrder;
use FPDF;
use Illuminate\Support\Str;
use LogicException;

class RenderRestaurantOrderThermalReceipt
{
    public function pdf(RestaurantOrder $order): string
    {
        $lines = $this->textLines($order, 34);
        $separatorCount = count(array_filter($lines, fn (string $line): bool => $line === '=='));
        $height = max(70, 18 + (count($lines) - 1) * 4.2 - $separatorCount * 1.2);
        $pdf = new FPDF('P', 'mm', [80, $height]);
        $orderReference = $order->display_number ?: $order->order_number;
        $pdf->SetTitle($this->safeText('Receipt '.$orderReference, 'Receipt'));
        $pdf->SetAuthor($this->safeText($order->restaurant_name, 'Restaurant'));
        $pdf->SetCompression(false);
        $pdf->SetMargins(5, 5, 5);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->SetTextColor(24, 30, 27);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->MultiCell(70, 5, substr($lines[0], 2), 0, 'C');
        $pdf->SetFont('Arial', '', 8);
        foreach (array_slice($lines, 1) as $line) {
            if (str_starts_with($line, '==')) {
                $pdf->SetDrawColor(110, 117, 112);
                $pdf->SetLineWidth(0.2);
                $pdf->Line(5, $pdf->GetY() + 1.3, 75, $pdf->GetY() + 1.3);
                $pdf->Ln(3);

                continue;
            }

            if (str_starts_with($line, '**')) {
                $pdf->SetFont('Arial', 'B', 9);
                $line = substr($line, 2);
            } else {
                $pdf->SetFont('Arial', '', 8);
            }
            $pdf->MultiCell(70, 4.2, $line, 0, 'L');
        }

        return $pdf->Output('S');
    }

    public function svg(RestaurantOrder $order): string
    {
        $lines = $this->textLines($order, 62);
        $lineHeight = 30;
        $height = max(360, 42 + count($lines) * $lineHeight);
        $content = [];
        $cursor = 32;
        foreach ($lines as $index => $line) {
            if ($line === '==') {
                $cursor += 10;
                $y = $cursor;
                $content[] = '<path d="M36 '.$y.' H564" stroke="#aeb5b1" stroke-width="2" stroke-dasharray="6 5" />';
                $cursor += 20;

                continue;
            }
            $bold = str_starts_with($line, '**');
            $label = $bold ? substr($line, 2) : $line;
            $anchor = $index === 0 ? 'middle' : 'start';
            $x = $anchor === 'middle' ? 300 : 36;
            $size = $index === 0 ? 26 : ($bold ? 19 : 17);
            $cursor += $lineHeight;
            $content[] = '<text x="'.$x.'" y="'.$cursor.'" text-anchor="'.$anchor.'" font-family="Arial, sans-serif" font-size="'.$size.'" font-weight="'.($bold ? '700' : '400').'" fill="#181e1b">'.$this->xml($label).'</text>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="'.$height.'" viewBox="0 0 600 '.$height.'"><rect width="600" height="'.$height.'" fill="#fff"/>'.implode('', $content).'</svg>';
    }

    public function png(RestaurantOrder $order): string
    {
        $lines = $this->textLines($order, 62);
        $width = 640;
        $lineHeight = 26;
        $height = max(384, 32 + count($lines) * $lineHeight);
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new LogicException('The receipt image could not be initialized.');
        }

        try {
            $white = imagecolorallocate($image, 255, 255, 255);
            $ink = imagecolorallocate($image, 24, 30, 27);
            $muted = imagecolorallocate($image, 160, 168, 163);
            imagefill($image, 0, 0, $white);
            foreach ($lines as $index => $line) {
                $y = 16 + ($index + 1) * $lineHeight;
                if ($line === '==') {
                    imageline($image, 32, $y - 13, $width - 32, $y - 13, $muted);

                    continue;
                }

                $bold = str_starts_with($line, '**');
                $label = $bold ? substr($line, 2) : $line;
                $font = $index === 0 || $bold ? 5 : 4;
                $textWidth = imagefontwidth($font) * strlen($label);
                $x = $index === 0 ? max(16, (int) (($width - $textWidth) / 2)) : 32;
                imagestring($image, $font, $x, $y - imagefontheight($font), $label, $ink);
            }

            ob_start();
            imagepng($image);
            $content = ob_get_clean();
            if (! is_string($content)) {
                throw new LogicException('The receipt image could not be rendered.');
            }

            return $content;
        } finally {
            imagedestroy($image);
        }
    }

    /** @return list<string> */
    private function textLines(RestaurantOrder $order, int $lineWidth): array
    {
        $orderReference = $order->display_number ?: $order->order_number;
        $lines = ['**'.$this->safeText($order->restaurant_name, 'Restaurant'), '**ORDER / TAX RECEIPT', '=='];
        $profile = is_array($order->invoice_profile_snapshot ?? null) ? array_change_key_case($order->invoice_profile_snapshot, CASE_LOWER) : [];
        foreach (['legal_name', 'gstin', 'supplier_address', 'state_code', 'business_phone'] as $key) {
            if (filled($profile[$key] ?? null)) {
                $prefix = match ($key) {
                    'gstin' => 'GSTIN: ',
                    'state_code' => 'State code: ',
                    default => '',
                };
                array_push($lines, ...$this->wrap($prefix.$this->safeText((string) $profile[$key], ''), $lineWidth));
            }
        }
        if (filled($orderReference)) {
            $lines[] = 'Order: '.$this->safeText((string) $orderReference, 'Order');
        }
        if (filled($order->menu_name)) {
            $lines[] = 'Menu: '.$this->safeText((string) $order->menu_name, 'Menu');
        }
        if ($order->placed_at !== null) {
            $lines[] = 'Date: '.$order->placed_at->setTimezone(config('app.timezone', 'UTC'))->format('d M Y h:i A T');
        }
        if (filled($order->table_name)) {
            $lines[] = 'Table: '.$this->safeText((string) $order->table_name, 'Table');
        }
        if ($order->payment_status !== 'not_required') {
            $paymentStatus = match ($order->payment_status) {
                'paid' => 'Confirmed',
                'failed' => 'Not confirmed',
                'unpaid' => 'Bill not requested',
                'pending' => 'Awaiting confirmation',
                default => 'Awaiting confirmation',
            };
            $paymentMethod = match ($order->payment_method) {
                'upi' => 'UPI',
                'cash' => 'Cash',
                'card' => 'Card',
                'other' => 'Other',
                default => 'Pay waiter',
            };
            $lines[] = 'Payment: '.$paymentMethod.' - '.$paymentStatus;
            if ($order->payment_method === 'upi' && filled($order->upi_vpa_snapshot)) {
                $lines[] = 'UPI ID: '.$this->safeText((string) $order->upi_vpa_snapshot, 'UPI');
            }
            if (filled($order->payment_reference)) {
                $lines[] = 'UPI reference: '.$this->safeText((string) $order->payment_reference, 'Reference');
            }
        }
        $lines[] = '==';
        foreach ($order->lines as $item) {
            $name = $this->safeText($item->item_name, 'Menu item');
            if (filled($item->variant_name)) {
                $name .= ' - '.$this->safeText((string) $item->variant_name, 'Option');
            }
            array_push($lines, ...$this->wrap($name, $lineWidth));
            $lines[] = $item->quantity.' x '.RenderRestaurantOrderReceipt::formatAmount($item->unit_price_minor, $order->currency);
            $lines[] = '  Amount: '.RenderRestaurantOrderReceipt::formatAmount($item->line_total_minor, $order->currency);
        }
        $lines[] = '==';
        $lines[] = 'Subtotal: '.RenderRestaurantOrderReceipt::formatAmount($order->subtotal_minor, $order->currency);
        foreach ($order->taxes ?? [] as $tax) {
            $rate = number_format(((int) $tax->rate_basis_points) / 100, 2, '.', '').'%';
            $taxLabel = $this->safeText($tax->label, 'Tax');
            $lines[] = $taxLabel.' ('.$rate.')';
            $lines[] = '  Taxable: '.RenderRestaurantOrderReceipt::formatAmount((int) $tax->taxable_minor, $order->currency);
            $lines[] = '  Tax: '.RenderRestaurantOrderReceipt::formatAmount((int) $tax->amount_minor, $order->currency);
        }
        foreach ($order->receipt_fields_snapshot ?? [] as $field) {
            if (is_array($field) && filled($field['label'] ?? null) && filled($field['value'] ?? null)) {
                array_push($lines, ...$this->wrap($this->safeText((string) $field['label'], 'Info').': '.$this->safeText((string) $field['value'], ''), $lineWidth));
            }
        }
        $lines[] = '==';
        $lines[] = '**TOTAL: '.RenderRestaurantOrderReceipt::formatAmount((int) ($order->grand_total_minor ?? $order->total_minor), $order->currency);
        $lines[] = '';
        $lines[] = 'Thank you for dining with us!';

        return $lines;
    }

    /** @return list<string> */
    private function wrap(string $text, int $width): array
    {
        return explode("\n", wordwrap($text, $width, "\n", true));
    }

    private function safeText(string $value, string $fallback): string
    {
        $text = trim(preg_replace('/[^\x20-\x7E]/', '', Str::ascii(Str::squish($value))) ?? '');

        return $text !== '' ? $text : $fallback;
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
