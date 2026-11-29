<?php

namespace Tests\Feature;

use Tests\TestCase;

class StudentPdfTest extends TestCase
{
    public function test_student_number_is_printed_beneath_student_qr_codes(): void
    {
        $studentNumber = '2026314001';
        $qrCode = 'qr-image';

        $studentQr = view('pdf_templates.partials.qrcode', [
            'qrCode' => $qrCode,
            'qrStudent' => (object) ['student_number' => $studentNumber],
        ])->render();

        $this->assertMatchesRegularExpression(
            '/<img[^>]*>\\s*<div[^>]*>\\s*Student Number: '.$studentNumber.'/s',
            $studentQr
        );

        $footerQr = view('pdf_templates.partials.footer', [
            'qrCode' => $qrCode,
            'setting' => (object) ['authorization_signature' => 'signature.png'],
            'student' => (object) ['gender' => 'Male', 'student_number' => $studentNumber],
        ])->render();

        $this->assertMatchesRegularExpression(
            '/<img[^>]*>\\s*<div[^>]*>\\s*Student Number: '.$studentNumber.'/s',
            $footerQr
        );
    }

    public function test_non_student_qr_codes_do_not_get_a_student_number_label(): void
    {
        $html = view('pdf_templates.partials.qrcode', ['qrCode' => 'qr-image'])->render();

        $this->assertStringNotContainsString('Student Number:', $html);
    }
}
