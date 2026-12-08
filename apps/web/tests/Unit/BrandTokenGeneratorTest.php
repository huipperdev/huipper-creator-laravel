<?php

namespace Tests\Unit;

use App\Domains\Configuration\Services\BrandTokenGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class BrandTokenGeneratorTest extends TestCase
{
    public function test_derives_accessible_tokens_for_two_distinct_primary_colors(): void
    {
        $generator = new BrandTokenGenerator();

        $teal = $generator->derive('#0F766E');
        $royalBlue = $generator->derive('#1D4ED8');

        $this->assertTrue($teal['contrast_report']['wcag_aa_passed']);
        $this->assertGreaterThanOrEqual(4.5, $teal['contrast_report']['light_on_primary_ratio']);
        $this->assertGreaterThanOrEqual(3.0, $teal['contrast_report']['light_surface_boundary_ratio']);

        $this->assertTrue($royalBlue['contrast_report']['wcag_aa_passed']);
        $this->assertSame('#1D4ED8', $royalBlue['light_tokens']['primary']);
        $this->assertNotSame($teal['light_tokens']['primary'], $royalBlue['light_tokens']['primary']);
    }

    public function test_rejects_inaccessible_low_contrast_primary_colors_with_guidance(): void
    {
        $generator = new BrandTokenGenerator();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/contrast/i');

        // Pale yellow fails 3:1 boundary contrast on light surfaces and 4.5:1 with white text
        $generator->derive('#FEF08A');
    }

    public function test_react_components_contain_no_hardcoded_accent_hex_literals(): void
    {
        // PRD Section 05 Acceptance: Inspect source for unauthorized hard-coded accent values
        $jsRoot = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'js';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($jsRoot));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $ext = $file->getExtension();
            if (! in_array($ext, ['ts', 'tsx'], true)) {
                continue;
            }
            $contents = (string) file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression(
                '/#[0-9A-Fa-f]{6}\b/',
                $contents,
                "Found unauthorized hardcoded 6-digit hex color in [{$file->getPathname()}]. Use semantic --cp-* tokens instead."
            );
        }
    }
}
