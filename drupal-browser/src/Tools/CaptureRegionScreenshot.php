<?php

namespace DrupalMcp\Browser\Tools;

use DrupalMcp\Browser\Adapter\BrowserAdapter;
use DrupalMcp\Browser\Adapter\AdapterException;
use DrupalMcp\Browser\Support\Envelope;
use Mcp\Attribute\Schema;

class CaptureRegionScreenshot {
    private BrowserAdapter $adapter;

    public function __construct(BrowserAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Active browser session ID.")]
        string $session_id,
        #[Schema(description: "CSS selector to screenshot. Overrides pixel coordinates.")]
        ?string $selector = null,
        #[Schema(description: "Region left offset in pixels (ignored if selector is provided).")]
        ?int $x = null,
        #[Schema(description: "Region top offset in pixels (ignored if selector is provided).")]
        ?int $y = null,
        #[Schema(description: "Region width in pixels (ignored if selector is provided).")]
        ?int $width = null,
        #[Schema(description: "Region height in pixels (ignored if selector is provided).")]
        ?int $height = null
    ): array {
        try {
            $params = ['session_id' => $session_id];
            if ($selector !== null) $params['selector'] = $selector;
            if ($x !== null) $params['x'] = $x;
            if ($y !== null) $params['y'] = $y;
            if ($width !== null) $params['width'] = $width;
            if ($height !== null) $params['height'] = $height;

            $res = $this->adapter->command('screenshot_region', $params);
            return Envelope::ok(
                "Region screenshot ({$res['source']}) saved to {$res['image_path']}",
                [$res],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'capture_region_screenshot']
            );
        } catch (AdapterException $e) {
            if (str_contains($e->getMessage(), 'Session not found')) {
                return Envelope::error('NOT_FOUND', $e->getMessage(), 'Create a session first with open_page_session', ['tool' => 'capture_region_screenshot']);
            }
            return Envelope::error('ENV_NOT_READY', $e->getMessage(), 'Ensure Node.js and Playwright are installed', ['tool' => 'capture_region_screenshot']);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs', ['tool' => 'capture_region_screenshot']);
        }
    }
}
