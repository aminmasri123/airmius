<?php

namespace Tests\Unit;

use Carbon\CarbonImmutable;
use Tests\TestCase;

class SharedFilePreviewRenderTest extends TestCase
{
    public function test_header_renders_optional_expiration_without_template_directives(): void
    {
        foreach ([null, CarbonImmutable::parse('2026-12-12 10:26:00', 'UTC')] as $expiration) {
            $html = view('files.shared-preview', [
                'file' => (object) ['display_name' => '<b>Photo</b>', 'type' => 'image/webp', 'size' => 139264],
                'expiresAt' => $expiration,
                'previewKind' => 'image',
                'contentUrl' => '/files/test/content',
                'downloadUrl' => '/files/test/download',
            ])->render();

            $this->assertStringNotContainsString('@if', $html);
            $this->assertStringNotContainsString('@endif', $html);
            $this->assertStringContainsString('136,0 KB', $html);
            $this->assertStringContainsString('&lt;b&gt;Photo&lt;/b&gt;', $html);
            if ($expiration) {
                $this->assertStringContainsString('verfügbar bis 12.12.2026, 11:26 Uhr', $html);
            } else {
                $this->assertStringNotContainsString('verfügbar bis', $html);
            }
        }
    }
}
