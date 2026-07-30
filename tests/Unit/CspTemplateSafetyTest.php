<?php

declare(strict_types=1);

namespace Tests\Unit;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

class CspTemplateSafetyTest extends TestCase
{
    public function test_project_owned_literal_script_and_style_tags_use_the_request_nonce(): void
    {
        foreach ($this->bladeTemplates() as $path => $contents) {
            preg_match_all('/<(script|style)\b[^>]*>/i', $contents, $tagMatches);

            foreach ($tagMatches[0] as $tag) {
                $this->assertStringContainsString(
                    'nonce="{{ \\Illuminate\\Support\\Facades\\Vite::cspNonce() }}"',
                    $tag,
                    "Literal executable tag in [{$path}] must reuse the request CSP nonce.",
                );
            }
        }
    }

    public function test_project_templates_do_not_use_native_html_event_handler_attributes(): void
    {
        foreach ($this->bladeTemplates() as $path => $contents) {
            $this->assertDoesNotMatchRegularExpression(
                '/\s(onabort|onauxclick|onbeforeinput|onbeforetoggle|onblur|oncancel|oncanplay|onchange|onclick|'
                    .'onclose|oncontextmenu|oncopy|oncut|ondblclick|ondrag|ondrop|onerror|onfocus|oninput|onkeydown|'
                    .'onkeypress|onkeyup|onload|onmousedown|onmouseenter|onmouseleave|onmousemove|onmouseout|'
                    .'onmouseover|onmouseup|onpaste|onpause|onplay|onpointerdown|onpointerup|onreset|onresize|'
                    .'onscroll|onsubmit|ontoggle|ontouchstart|onwheel)\s*=/i',
                $contents,
                "Native event handler attribute found in [{$path}].",
            );
        }
    }

    /**
     * Read project-owned Blade templates without scanning third-party vendor views.
     *
     * @return array<string, string>
     */
    private function bladeTemplates(): array
    {
        $templates = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path('views')),
        );

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $path = $file->getPathname();

            if (! str_ends_with($path, '.blade.php')) {
                continue;
            }

            $contents = file_get_contents($path);
            $this->assertIsString($contents);
            $templates[$path] = $contents;
        }

        return $templates;
    }
}
