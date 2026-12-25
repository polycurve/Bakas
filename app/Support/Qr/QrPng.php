<?php

namespace App\Support\Qr;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Rasterize QR codes to PNG with GD (no external service, no JS library).
 * Used for TOTP enrollment QR codes (otpauth:// URIs) and grade-slip
 * verification QR codes embedded in PDFs.
 */
class QrPng
{
    /**
     * Render a QR code as PNG bytes (10 px per module by default, 4-module
     * quiet zone, error-correction level M).
     */
    public static function render(string $content, int $scale = 10, int $quietZone = 4): string
    {
        $scale = max(2, $scale);
        $quietZone = max(0, $quietZone);

        $matrix = Encoder::encode($content, ErrorCorrectionLevel::M())->getMatrix();
        $width = $matrix->getWidth();
        $height = $matrix->getHeight();
        $pixelWidth = ($width + ($quietZone * 2)) * $scale;
        $pixelHeight = ($height + ($quietZone * 2)) * $scale;

        $image = imagecreatetruecolor($pixelWidth, $pixelHeight);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, $pixelWidth, $pixelHeight, $white);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $left = ($x + $quietZone) * $scale;
                    $top = ($y + $quietZone) * $scale;
                    imagefilledrectangle($image, $left, $top, $left + $scale - 1, $top + $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    public static function dataUri(string $content, int $scale = 10, int $quietZone = 4): string
    {
        return 'data:image/png;base64,'.base64_encode(self::render($content, $scale, $quietZone));
    }
}
