<?php

namespace Tests\Unit;

use App\Helpers\HtmlHelper;
use PHPUnit\Framework\TestCase;

class HtmlHelperSecurityTest extends TestCase
{
    public function test_sanitize_css_prevents_nested_style_tag_breakout(): void
    {
        $maliciousCss = 'body { color: red; }</st</styleyle><div>escaped</div>';
        $sanitized = HtmlHelper::sanitizeCss($maliciousCss);

        $this->assertStringNotContainsString('<', $sanitized);
        $this->assertStringNotContainsString('</style', strtolower($sanitized));
    }

    public function test_sanitize_css_preserves_valid_child_combinators(): void
    {
        $validCss = '.page-content > p { margin-bottom: 1rem; color: #1e3c72; }';
        $sanitized = HtmlHelper::sanitizeCss($validCss);

        $this->assertSame($validCss, $sanitized);
    }

    public function test_sanitize_css_blocks_dangerous_expressions_and_schemes(): void
    {
        $css = 'body { width: expression(1); background: url(javascript:void(0)); }';
        $sanitized = HtmlHelper::sanitizeCss($css);

        $this->assertStringNotContainsString('expression(', strtolower($sanitized));
        $this->assertStringNotContainsString('javascript:', strtolower($sanitized));
    }

    public function test_fix_html_tags_prevents_style_block_escape(): void
    {
        $input = '<style>body{color:red}</st</styleyle><div>teks-keluar</div></style><p>Aman</p>';
        $output = HtmlHelper::fixHtmlTags($input);

        // Exactly one opening and one closing style tag should exist
        $this->assertSame(1, substr_count(strtolower($output), '<style>'));
        $this->assertSame(1, substr_count(strtolower($output), '</style>'));
        $this->assertStringContainsString('<p>Aman</p>', $output);
    }
}
