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
        #[Schema(description: "Session ID returned by open_page_session.")]
        string $session_id,
        #[Schema(description: "CSS selector to screenshot the bounding box of. Takes priority over x/y/width/height.")]
        ?string $selector = null,
        #[Schema(description: "Left edge of the region in pixels (used when selector is not provided).")]
        ?int $x = null,
        #[Schema(description: "Top edge of the region in pixels (used when selector is not provided).")]
        ?int $y = null,
        #[Schema(description: "Width of the region in pixels (used when selector is not provided).")]
        ?int $width = null,
        #[Schema(description: "Height of the region in pixels (used when selector is not provided).")]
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
