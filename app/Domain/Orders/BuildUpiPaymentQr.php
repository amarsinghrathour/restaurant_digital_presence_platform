<?php

namespace App\Domain\Orders;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use InvalidArgumentException;

class BuildUpiPaymentQr
{
    /**
     * @return array{uri: string, svg: string}
     */
    public function __invoke(string $upiId, string $payeeName, int $amountMinor, string $orderReference): array
    {
        $upiId = trim($upiId);
        $payeeName = trim($payeeName);
        $orderReference = trim($orderReference);

        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{1,254}@[A-Za-z0-9][A-Za-z0-9.-]{1,63}\z/', $upiId) !== 1) {
            throw new InvalidArgumentException('A valid UPI ID is required to create a payment QR code.');
        }

        if ($payeeName === '' || mb_strlen($payeeName) > 255) {
            throw new InvalidArgumentException('The UPI payee name must contain between 1 and 255 characters.');
        }

        if ($amountMinor < 1) {
            throw new InvalidArgumentException('The UPI payment amount must be greater than zero.');
        }

        if (preg_match('/\A[A-Za-z0-9_-]{1,35}\z/', $orderReference) !== 1) {
            throw new InvalidArgumentException('The UPI order reference must be a unique alphanumeric reference.');
        }

        $rupees = intdiv($amountMinor, 100);
        $paise = str_pad((string) ($amountMinor % 100), 2, '0', STR_PAD_LEFT);
        $amount = $rupees.'.'.$paise;
        $transactionNote = 'Order #'.$orderReference;
        $parameters = [
            'pa' => $upiId,
            'pn' => $payeeName,
            'am' => $amount,
            'cu' => 'INR',
            'tn' => $transactionNote,
            'tr' => $orderReference,
        ];
        $uri = 'upi://pay?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
        $qrCode = new QrCode(data: $uri, size: 400, margin: 10);
        $svg = (new SvgWriter)->write($qrCode)->getString();

        return [
            'uri' => $uri,
            'svg' => $svg,
        ];
    }
}
