<?php

namespace App\Domain\Restaurants;

use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use App\Models\RestaurantSiteImage;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Logo\Logo;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\Result\ResultInterface;
use Endroid\QrCode\Writer\SvgWriter;
use FPDF;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RenderRestaurantQrExport
{
    public function __construct(private readonly PublicRestaurantSite $site) {}

    public function url(string $key): string
    {
        return $this->site->canonical('menu.qr', ['key' => $key]);
    }

    public function label(?RestaurantQrCode $code): string
    {
        return $code?->table_label ?: ($code?->name ?? 'Menu');
    }

    public function image(Restaurant $restaurant, string $key, ?RestaurantQrCode $code, string $format): ResultInterface
    {
        $foreground = $code?->foreground ?? '#000000';
        $background = $code?->background ?? '#ffffff';
        if (! RestaurantQrColors::areReadable($foreground, $background)) {
            $foreground = '#000000';
            $background = '#ffffff';
        }

        $qrCode = new QrCode(
            data: $this->url($key),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 512,
            margin: 104,
            foregroundColor: $this->color($foreground),
            backgroundColor: $this->color($background),
        );
        $writer = match ($format) {
            'svg' => new SvgWriter,
            'png' => new PngWriter,
        };

        return $writer->write($qrCode, $code?->use_logo ? $this->logo($restaurant) : null);
    }

    public function pdf(Restaurant $restaurant, string $key, ?RestaurantQrCode $code): string
    {
        $png = $this->image($restaurant, $key, $code, 'png')->getString();
        $file = tmpfile();
        abort_if($file === false, 503, 'The print file could not be prepared.');

        try {
            abort_unless(fwrite($file, $png) === strlen($png), 503, 'The print file could not be prepared.');
            $label = $this->label($code);
            $url = $this->url($key);
            $pdf = new FPDF('P', 'mm', [105, 148]);
            $pdf->SetMargins(10, 10, 10);
            $pdf->SetAutoPageBreak(false);
            $pdf->SetTitle($restaurant->name.' | '.$label, true);
            $pdf->AddPage();

            $pdf->SetDrawColor(35, 71, 54);
            $pdf->SetLineWidth(0.35);
            $pdf->Rect(7, 7, 91, 134);
            $pdf->SetTextColor(24, 37, 30);
            $pdf->SetFont('Helvetica', 'B', 18);
            $pdf->SetXY(11, 16);
            $pdf->Cell(83, 7, $this->fitText($pdf, $restaurant->name, 'Restaurant'), align: 'C');

            $pdf->SetFont('Helvetica', '', 12);
            $pdf->SetXY(11, 27);
            $pdf->Cell(83, 5.5, $this->fitText($pdf, $label, 'Menu'), align: 'C');

            $pdf->Image(stream_get_meta_data($file)['uri'], 17.5, 38, 70, 70, 'PNG', $url);
            $pdf->SetFont('Helvetica', 'B', 13);
            $pdf->SetXY(11, 110);
            $pdf->Cell(83, 7, 'Scan for menu', align: 'C', link: $url);

            $displayUrl = preg_replace('/\Ahttps?:\/\//i', '', $url) ?? $url;
            $pdf->SetFont('Helvetica', '', 8);
            $pdf->SetXY(11, 124);
            if ($pdf->GetStringWidth($displayUrl) <= 81) {
                $pdf->Cell(83, 5, $displayUrl, align: 'C', link: $url);
            } else {
                $pdf->MultiCell(83, 4, Str::limit($displayUrl, 110, '...'), 0, 'C');
                $pdf->Link(11, 124, 83, 16, $url);
            }

            return $pdf->Output('S');
        } finally {
            fclose($file);
        }
    }

    private function color(string $hex): Color
    {
        [$red, $green, $blue] = str_split(substr($hex, 1), 2);

        return new Color(hexdec($red), hexdec($green), hexdec($blue));
    }

    private function logo(Restaurant $restaurant): ?Logo
    {
        $image = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'logo')
            ->orderBy('position')->orderBy('id')->first();
        if ($image === null) {
            return null;
        }

        $path = Storage::disk('local')->path($image->path());
        $dimensions = @getimagesize($path);
        if ($dimensions === false || ! in_array($dimensions[2], [IMAGETYPE_WEBP, IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return null;
        }

        $scale = 48 / max($dimensions[0], $dimensions[1]);

        return new Logo(
            $path,
            resizeToWidth: max(1, (int) floor($dimensions[0] * $scale)),
            resizeToHeight: max(1, (int) floor($dimensions[1] * $scale)),
        );
    }

    private function fitText(FPDF $pdf, string $text, string $fallback): string
    {
        $ascii = preg_replace('/[^\x20-\x7e]/', '', Str::ascii(Str::squish($text))) ?: $fallback;
        if ($pdf->GetStringWidth($ascii) <= 81) {
            return $ascii;
        }

        $available = 81 - $pdf->GetStringWidth('...');
        while ($pdf->GetStringWidth($ascii) > $available) {
            $ascii = substr($ascii, 0, -1);
        }

        return rtrim($ascii).'...';
    }
}
