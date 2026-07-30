<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Security\CspReportedOriginSanitizer;
use App\Application\Security\CspViolationReportParser;
use PHPUnit\Framework\TestCase;

class CspViolationReportParserTest extends TestCase
{
    public function test_legacy_report_is_reduced_to_safe_diagnostic_fields(): void
    {
        $payload = json_encode([
            'csp-report' => [
                'document-uri' => 'https://laac.test/reset-password/42/private-token?email=secret@example.com',
                'effective-directive' => 'script-src-elem',
                'violated-directive' => "script-src 'self'",
                'blocked-uri' => 'https://evil.example/collect?cookie=secret',
                'source-file' => 'https://laac.test/build/assets/app.js?id=secret',
                'script-sample' => 'document.cookie',
                'original-policy' => 'sensitive-policy',
                'status-code' => 200,
                'line-number' => 15,
                'column-number' => 7,
            ],
        ], JSON_THROW_ON_ERROR);

        $reports = $this->parser()->parse($payload);
        $serialized = json_encode($reports, JSON_THROW_ON_ERROR);

        $this->assertSame([[
            'effective_directive' => 'script-src-elem',
            'violated_directive' => 'script-src',
            'disposition' => null,
            'blocked_location' => 'https://evil.example',
            'document_origin' => 'https://laac.test',
            'source_origin' => 'https://laac.test',
            'status_code' => 200,
            'line_number' => 15,
            'column_number' => 7,
        ]], $reports);
        $this->assertStringNotContainsString('private-token', $serialized);
        $this->assertStringNotContainsString('secret@example.com', $serialized);
        $this->assertStringNotContainsString('document.cookie', $serialized);
        $this->assertStringNotContainsString('sensitive-policy', $serialized);
    }

    public function test_reporting_api_batch_and_special_blocked_locations_are_supported(): void
    {
        $payload = json_encode([
            [
                'type' => 'csp-violation',
                'url' => 'https://laac.test/admin/private/path',
                'body' => [
                    'effectiveDirective' => 'script-src-attr',
                    'blockedURL' => 'inline',
                    'sourceFile' => 'https://laac.test/admin/private/path',
                    'disposition' => 'report',
                    'statusCode' => 200,
                    'lineNumber' => 100,
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $reports = $this->parser()->parse($payload);

        $this->assertCount(1, $reports);
        $this->assertSame('script-src-attr', $reports[0]['effective_directive']);
        $this->assertSame('inline', $reports[0]['blocked_location']);
        $this->assertSame('report', $reports[0]['disposition']);
        $this->assertSame('https://laac.test', $reports[0]['document_origin']);
    }

    public function test_invalid_json_and_unrelated_reporting_entries_are_ignored(): void
    {
        $parser = $this->parser();

        $this->assertSame([], $parser->parse('{invalid'));
        $this->assertSame([], $parser->parse('[{"type":"network-error","body":{}}]'));
    }

    public function test_report_batches_are_bounded(): void
    {
        $payload = json_encode(array_fill(0, 25, [
            'body' => [
                'effectiveDirective' => 'img-src',
                'blockedURL' => 'https://example.com/private',
            ],
        ]), JSON_THROW_ON_ERROR);

        $this->assertCount(10, $this->parser()->parse($payload));
    }

    /**
     * Build the parser with its origin-only privacy boundary.
     */
    private function parser(): CspViolationReportParser
    {
        return new CspViolationReportParser(new CspReportedOriginSanitizer);
    }
}
