<?php

namespace Tests\Feature\Security;

use App\Support\Ui\IconCatalog;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use Tests\TestCase;

class UiFoundationTest extends TestCase
{
    public function test_icon_component_renders_decorative_svg_by_default(): void
    {
        $html = Blade::render('<x-icon name="shield-check" />');

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('class="icon icon-20"', $html);
        $this->assertStringContainsString('stroke-width="1.75"', $html);
        $this->assertStringContainsString('stroke="currentColor"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('focusable="false"', $html);
        $this->assertStringNotContainsString('role="img"', $html);
        $this->assertStringContainsString('width="20"', $html);
        $this->assertStringContainsString('height="20"', $html);
        $this->assertStringContainsString('<path', $html);
    }

    public function test_icon_component_renders_labelled_standalone_svg(): void
    {
        $html = Blade::render('<x-icon name="shield-check" :size="24" label="Verified grade slip" />');

        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString('aria-label="Verified grade slip"', $html);
        $this->assertStringNotContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('width="24"', $html);
        $this->assertStringContainsString('height="24"', $html);
        $this->assertStringContainsString('class="icon icon-24"', $html);
    }

    public function test_icon_component_supports_16_20_24_sizes_and_falls_back_to_20(): void
    {
        foreach ([16, 20, 24] as $size) {
            $html = Blade::render('<x-icon name="check" :size="'.$size.'" />');
            $this->assertStringContainsString('width="'.$size.'"', $html);
            $this->assertStringContainsString('class="icon icon-'.$size.'"', $html);
        }

        $fallback = Blade::render('<x-icon name="check" :size="18" />');
        $this->assertStringContainsString('class="icon icon-20"', $fallback);
    }

    public function test_every_catalog_icon_renders_on_the_shared_grid(): void
    {
        $names = IconCatalog::names();
        $this->assertGreaterThanOrEqual(50, count($names));

        foreach ($names as $name) {
            $html = Blade::render('<x-icon name="'.$name.'" :size="16" />');
            $this->assertStringContainsString('<svg', $html, $name);
            $this->assertStringContainsString('viewBox="0 0 24 24"', $html, $name);
            $this->assertStringContainsString('stroke-width="1.75"', $html, $name);
            $this->assertStringContainsString('aria-hidden="true"', $html, $name);
        }
    }

    public function test_unknown_icon_name_is_rejected(): void
    {
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('Unknown BAKAS icon [not-a-real-icon].');

        Blade::render('<x-icon name="not-a-real-icon" />');
    }

    public function test_self_hosted_fonts_and_tokens_v2_are_present_and_offline_safe(): void
    {
        $inter = resource_path('fonts/inter-latin-wght-normal.woff2');
        $interTight = resource_path('fonts/inter-tight-latin-wght-normal.woff2');

        $this->assertFileExists($inter);
        $this->assertFileExists($interTight);
        $this->assertGreaterThan(20000, filesize($inter));
        $this->assertGreaterThan(20000, filesize($interTight));
        $this->assertFileExists(resource_path('fonts/LICENSE-Inter.txt'));
        $this->assertFileExists(resource_path('fonts/LICENSE-Inter-Tight.txt'));
        $this->assertFileExists(resource_path('icons/LICENSE-Lucide.txt'));

        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('@font-face', $css);
        $this->assertStringContainsString("font-family: 'Inter'", $css);
        $this->assertStringContainsString("font-family: 'Inter Tight'", $css);
        $this->assertStringContainsString("url('../fonts/inter-latin-wght-normal.woff2')", $css);
        $this->assertStringContainsString("url('../fonts/inter-tight-latin-wght-normal.woff2')", $css);
        $this->assertStringContainsString('font-display: swap', $css);
        $this->assertStringNotContainsString('http://', $css);
        $this->assertStringNotContainsString('https://', $css);

        foreach ([
            '--space-1: 4px',
            '--space-2: 8px',
            '--space-3: 12px',
            '--space-4: 16px',
            '--space-6: 24px',
            '--space-8: 32px',
            '--space-12: 48px',
            '--radius-sm: 6px',
            '--radius-md: 10px',
            '--radius-lg: 14px',
            '--shadow-sm:',
            '--shadow-md:',
            '--font-ui:',
            '--font-display:',
            '--text-xs: 0.75rem',
            '--text-sm: 0.875rem',
            '--text-base: 1rem',
            '--text-lg: 1.25rem',
            '--text-xl: 1.5rem',
            '--text-2xl: 2rem',
            '--color-surface:',
            '--color-border:',
            '--color-text:',
            '--color-muted:',
            '--color-accent:',
            '--color-success:',
            '--color-warning:',
            '--color-danger:',
            '--color-info:',
            'prefers-reduced-motion: reduce',
        ] as $token) {
            $this->assertStringContainsString($token, $css, $token);
        }
    }

    public function test_auth_page_uses_the_icon_component(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('class="icon icon-24"', false)
            ->assertSee('class="icon icon-20"', false)
            ->assertSee('stroke-width="1.75"', false);
    }
}
