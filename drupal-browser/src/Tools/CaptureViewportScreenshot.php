<?php

namespace DrupalMcp\Browser\Tools;

use DrupalMcp\Browser\Adapter\BrowserAdapter;
use DrupalMcp\Browser\Adapter\AdapterException;
use DrupalMcp\Browser\Support\Envelope;
use Mcp\Attribute\Schema;

class CaptureViewportScreenshot {
    private BrowserAdapter $adapter;

    public function __construct(BrowserAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Session ID returned by open_page_session.")]
        string $session_id
    ): array {
        try {
            $res = $this->adapter->command('screenshot_viewport', [
                'session_id' => $session_id,
            ]);
            return Envelope::ok(
                "Viewport screenshot saved to {$res['image_path']}",
                [$res],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'capture_viewport_screenshot']
            );
        } catch (AdapterException $e) {
            if (str_contains($e->getMessage(), 'Session not found')) {
                return Envelope::error('NOT_FOUND', $e->getMessage(), 'Create a session first with open_page_session', ['tool' => 'capture_viewport_screenshot']);
            }
            return Envelope::error('ENV_NOT_READY', $e->getMessage(), 'Ensure Node.js and Playwright are installed', ['tool' => 'capture_viewport_screenshot']);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs', ['tool' => 'capture_viewport_screenshot']);
        }
    }
}
