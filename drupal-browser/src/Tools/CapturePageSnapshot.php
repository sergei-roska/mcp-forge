<?php

namespace DrupalMcp\Browser\Tools;

use DrupalMcp\Browser\Adapter\BrowserAdapter;
use DrupalMcp\Browser\Adapter\AdapterException;
use DrupalMcp\Browser\Support\Envelope;
use Mcp\Attribute\Schema;

class CapturePageSnapshot {
    private BrowserAdapter $adapter;

    public function __construct(BrowserAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Session ID returned by open_page_session.")]
        string $session_id,
        #[Schema(description: "Maximum number of DOM nodes to include in the snapshot.")]
        ?int $max_nodes = 100
    ): array {
        try {
            $res = $this->adapter->command('page_snapshot', [
                'session_id' => $session_id,
                'max_nodes'  => $max_nodes ?? 100,
            ]);
            return Envelope::ok(
                $res['summary'],
                $res['excerpt'] ?? [],
                ['returned' => $res['node_count'] ?? 0, 'total' => $res['node_count'] ?? 0],
                ['tool' => 'capture_page_snapshot']
            );
        } catch (AdapterException $e) {
            if (str_contains($e->getMessage(), 'Session not found')) {
                return Envelope::error('NOT_FOUND', $e->getMessage(), 'Create a session first with open_page_session', ['tool' => 'capture_page_snapshot']);
            }
            return Envelope::error('ENV_NOT_READY', $e->getMessage(), 'Ensure Node.js and Playwright are installed', ['tool' => 'capture_page_snapshot']);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs', ['tool' => 'capture_page_snapshot']);
        }
    }
}
