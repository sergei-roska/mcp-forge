<?php

namespace DrupalMcp\Browser\Tools;

use DrupalMcp\Browser\Adapter\BrowserAdapter;
use DrupalMcp\Browser\Adapter\AdapterException;
use DrupalMcp\Browser\Support\Envelope;
use Mcp\Attribute\Schema;

class InspectDomExcerpt {
    private BrowserAdapter $adapter;

    public function __construct(BrowserAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Session ID returned by open_page_session.")]
        string $session_id,
        #[Schema(description: "CSS selector of the element to extract HTML from.")]
        ?string $selector = 'body',
        #[Schema(description: "Maximum number of characters to return from the HTML.")]
        ?int $max_chars = 2000,
        #[Schema(description: "Return outerHTML instead of innerHTML.")]
        ?bool $include_outer_html = false
    ): array {
        try {
            $res = $this->adapter->command('dom_excerpt', [
                'session_id'         => $session_id,
                'selector'           => $selector ?? 'body',
                'max_chars'          => $max_chars ?? 2000,
                'include_outer_html' => $include_outer_html ?? false,
            ]);

            if ($res['found'] ?? false) {
                $charCount = strlen($res['excerpt'] ?? '');
                $summary = "Excerpt for {$res['source']} ($charCount chars)";
            } else {
                $summary = "Selector {$res['source']} not found";
            }

            return Envelope::ok(
                $summary,
                [$res],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'inspect_dom_excerpt']
            );
        } catch (AdapterException $e) {
            if (str_contains($e->getMessage(), 'Session not found')) {
                return Envelope::error('NOT_FOUND', $e->getMessage(), 'Create a session first with open_page_session', ['tool' => 'inspect_dom_excerpt']);
            }
            return Envelope::error('ENV_NOT_READY', $e->getMessage(), 'Ensure Node.js and Playwright are installed', ['tool' => 'inspect_dom_excerpt']);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs', ['tool' => 'inspect_dom_excerpt']);
        }
    }
}
