<?php

declare(strict_types=1);

namespace RingCode\Services;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use RingCode\Models\Doorbell;

class QrCodeService
{
    public function renderSvg(Doorbell $doorbell): string
    {
        $style = $doorbell->qr_style_config ?? [];

        $size = is_numeric($style['size'] ?? null) ? max(128, min(1024, (int) $style['size'])) : 320;
        $margin = is_numeric($style['margin'] ?? null) ? max(0, min(10, (int) $style['margin'])) : 2;
        $fgRaw = $style['fg_color'] ?? $style['foreground_color'] ?? null;
        $bgRaw = $style['bg_color'] ?? $style['background_color'] ?? null;
        $fgHex = is_string($fgRaw) ? $fgRaw : '#0F172A';
        $bgHex = is_string($bgRaw) ? $bgRaw : '#FFFFFF';

        $fill = Fill::uniformColor(
            $this->hexToRgb($bgHex, 255, 255, 255),
            $this->hexToRgb($fgHex, 17, 24, 39)
        );

        $renderer = new ImageRenderer(
            new RendererStyle($size, $margin, null, null, $fill),
            new SvgImageBackEnd()
        );

        $writer = new Writer($renderer);

        return $writer->writeString($doorbell->qrUrl());
    }

    private function hexToRgb(string $hex, int $defaultR, int $defaultG, int $defaultB): Rgb
    {
        $clean = ltrim(trim($hex), '#');
        if (strlen($clean) === 3) {
            $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
        }

        if (strlen($clean) !== 6 || ! ctype_xdigit($clean)) {
            return new Rgb($defaultR, $defaultG, $defaultB);
        }

        return new Rgb(
            (int) hexdec(substr($clean, 0, 2)),
            (int) hexdec(substr($clean, 2, 2)),
            (int) hexdec(substr($clean, 4, 2))
        );
    }
}
