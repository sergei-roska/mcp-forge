<?php

namespace DrupalMcp\Browser\Tools;

use DrupalMcp\Browser\Adapter\BrowserAdapter;
use DrupalMcp\Browser\Adapter\AdapterException;
use DrupalMcp\Browser\Support\Envelope;
use Mcp\Attribute\Schema;

class InspectLayout {
    private BrowserAdapter $adapter;

    public function __construct(BrowserAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Session ID returned by open_page_session.")]
        string $session_id,
        #[Schema(description: "List of CSS selectors to inspect for bounding box and computed styles.")]
        array $selectors
    ): array {
        try {
            $res = $this->adapter->command('inspect_layout', [
                'session_id' => $session_id,
                'selectors'  => $selectors,
            ]);
            return Envelope::ok(
                "Inspected layout for {$res['inspected_count']} elements.",
                $res['items'] ?? [],
                ['returned' => $res['inspected_count'] ?? 0, 'total' => $res['inspected_count'] ?? 0],
                ['tool' => 'inspect_layout']
            );
        } catch (AdapterException $e) {
            if (str_contains($e->getMessage(), 'Session not found')) {
                return Envelope::error('NOT_FOUND', $e->getMessage(), 'Create a session first with open_page_session', ['tool' => 'inspect_layout']);
            }
            return Envelope::error('ENV_NOT_READY', $e->getMessage(), 'Ensure Node.js and Playwright are installed', ['tool' => 'inspect_layout']);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs', ['tool' => 'inspect_layout']);
        }
    }
}
