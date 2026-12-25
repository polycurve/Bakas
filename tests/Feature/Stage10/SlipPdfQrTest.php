<?php

namespace Tests\Feature\Stage10;

use App\Support\Slips\SlipService;
use Tests\TestCase;

/**
 * Regression guard for the 2026-12-25 visual check: BaconQrCode inline SVG
 * was not rendered by Dompdf's SVG adapter, so issued slip PDFs silently
 * lacked the QR code. renderPdf() now embeds a GD-rasterized PNG QR image;
 * these assertions fail if the image disappears from the PDF again.
 */
class SlipPdfQrTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'student_name' => 'Synthetic Student',
            'student_number' => 'SYN-0001',
            'term' => [
                'term_id' => 1,
                'term_code' => '2026-2027-1',
                'academic_year' => '2026-2027',
                'semester_name' => 'First Semester',
            ],
            'version_no' => 1,
            'issued_at_utc' => '2026-12-25 10:00:00',
            'grades' => [[
                'subject_code' => 'IT101',
                'subject_title' => 'Synthetic Subject',
                'units' => '3.00',
                'mark_type' => 'NUMERIC',
                'percentage_normalized' => '95.0',
                'seait_grade' => '1.4',
            ]],
        ];
    }

    public function test_slip_pdf_embeds_qr_image_when_verify_url_is_given(): void
    {
        $verifyUrl = 'http://bakas.test/slips/verify/'.str_repeat('ab', 32);

        $pdf = app(SlipService::class)->renderPdf($this->snapshot(), $verifyUrl);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('/Subtype /Image', $pdf);
    }

    public function test_slip_pdf_without_verify_url_has_no_qr_image(): void
    {
        $pdf = app(SlipService::class)->renderPdf($this->snapshot(), null);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringNotContainsString('/Subtype /Image', $pdf);
    }
}
