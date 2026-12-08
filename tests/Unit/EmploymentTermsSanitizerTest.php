<?php

namespace Tests\Unit;

use App\Services\EmploymentTermsSanitizer;
use Tests\TestCase;

class EmploymentTermsSanitizerTest extends TestCase
{
    public function test_removes_script_and_event_handler_content(): void
    {
        $sanitizer = app(EmploymentTermsSanitizer::class);

        $clean = $sanitizer->sanitize(
            '<p onclick="alert(1)">Contract</p><script>alert(2)</script><img src=x onerror=alert(3)>'
        );

        $this->assertSame('<p>Contract</p>', $clean);
    }

    public function test_preserves_allowed_rich_text_formatting(): void
    {
        $sanitizer = app(EmploymentTermsSanitizer::class);

        $clean = $sanitizer->sanitize(
            '<ol><li><strong>Duties</strong></li></ol><p><a href="https://example.com" target="_blank">Terms</a></p>'
        );

        $this->assertStringContainsString('<ol><li><strong>Duties</strong></li></ol>', $clean);
        $this->assertStringContainsString('<a href="https://example.com"', $clean);
    }
}
