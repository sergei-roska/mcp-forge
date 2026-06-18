<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use DrupalMcp\Browser\Adapter\BrowserAdapter;
use DrupalMcp\Browser\Tools\OpenPageSession;
use DrupalMcp\Browser\Tools\CaptureFullPageScreenshot;
use DrupalMcp\Browser\Tools\CaptureViewportScreenshot;
use DrupalMcp\Browser\Tools\CaptureRegionScreenshot;
use DrupalMcp\Browser\Tools\InspectDomExcerpt;
use DrupalMcp\Browser\Tools\InspectLayout;
use DrupalMcp\Browser\Tools\CapturePageSnapshot;
use DrupalMcp\Browser\Tools\ClosePageSession;

$sidecarPath = realpath(__DIR__ . '/sidecar.js');
if (!$sidecarPath) {
    fwrite(STDERR, "ENV_NOT_READY: bin/sidecar.js not found.\n");
    exit(1);
}

$artifactsDir = getenv('ARTIFACTS_DIR') ?: dirname(__DIR__) . '/artifacts';

try {
    $adapter = new BrowserAdapter($sidecarPath, $artifactsDir);
} catch (\Exception $e) {
    fwrite(STDERR, "ENV_NOT_READY: " . $e->getMessage() . "\n");
    exit(1);
}

$server = Server::builder()
    ->setServerInfo('drupal-browser', '0.1.0')
    ->build();

// Register Tools

$openPageSession = new OpenPageSession($adapter);
$server->addTool(
    callback: [$openPageSession, 'execute'],
    name: 'open_page_session',
    description: 'Open a browser session at the given URL and return a session ID for subsequent tool calls.',
    inputSchema: [
        'url'        => ['type' => 'string', 'description' => 'URL to open in the browser.'],
        'wait_until' => ['type' => 'string', 'description' => 'When to consider navigation done: load, domcontentloaded, networkidle, commit.'],
        'width'      => ['type' => 'integer', 'description' => 'Viewport width in pixels.'],
        'height'     => ['type' => 'integer', 'description' => 'Viewport height in pixels.'],
    ]
);

$captureFullPageScreenshot = new CaptureFullPageScreenshot($adapter);
$server->addTool(
    callback: [$captureFullPageScreenshot, 'execute'],
    name: 'capture_full_page_screenshot',
    description: 'Capture a full-page screenshot (scrolled height) of the session page and return the file path.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Session ID returned by open_page_session.'],
    ]
);

$captureViewportScreenshot = new CaptureViewportScreenshot($adapter);
$server->addTool(
    callback: [$captureViewportScreenshot, 'execute'],
    name: 'capture_viewport_screenshot',
    description: 'Capture a viewport-only screenshot of the session page and return the file path.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Session ID returned by open_page_session.'],
    ]
);

$captureRegionScreenshot = new CaptureRegionScreenshot($adapter);
$server->addTool(
    callback: [$captureRegionScreenshot, 'execute'],
    name: 'capture_region_screenshot',
    description: 'Capture a screenshot of a specific region (by CSS selector or x/y/width/height coordinates) and return the file path.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Session ID returned by open_page_session.'],
        'selector'   => ['type' => 'string', 'description' => 'CSS selector to screenshot the bounding box of. Takes priority over x/y/width/height.'],
        'x'          => ['type' => 'integer', 'description' => 'Left edge of the region in pixels (used when selector is not provided).'],
        'y'          => ['type' => 'integer', 'description' => 'Top edge of the region in pixels (used when selector is not provided).'],
        'width'      => ['type' => 'integer', 'description' => 'Width of the region in pixels (used when selector is not provided).'],
        'height'     => ['type' => 'integer', 'description' => 'Height of the region in pixels (used when selector is not provided).'],
    ]
);

$inspectDomExcerpt = new InspectDomExcerpt($adapter);
$server->addTool(
    callback: [$inspectDomExcerpt, 'execute'],
    name: 'inspect_dom_excerpt',
    description: 'Extract an HTML excerpt from a DOM element matched by a CSS selector.',
    inputSchema: [
        'session_id'         => ['type' => 'string', 'description' => 'Session ID returned by open_page_session.'],
        'selector'           => ['type' => 'string', 'description' => 'CSS selector of the element to extract HTML from.'],
        'max_chars'          => ['type' => 'integer', 'description' => 'Maximum number of characters to return from the HTML.'],
        'include_outer_html' => ['type' => 'boolean', 'description' => 'Return outerHTML instead of innerHTML.'],
    ]
);

$inspectLayout = new InspectLayout($adapter);
$server->addTool(
    callback: [$inspectLayout, 'execute'],
    name: 'inspect_layout',
    description: 'Inspect bounding box and computed CSS styles for a list of CSS selectors.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Session ID returned by open_page_session.'],
        'selectors'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'List of CSS selectors to inspect.'],
    ]
);

$capturePageSnapshot = new CapturePageSnapshot($adapter);
$server->addTool(
    callback: [$capturePageSnapshot, 'execute'],
    name: 'capture_page_snapshot',
    description: 'Capture a lightweight DOM snapshot: tag, id, classes, and text preview for each node up to max_nodes.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Session ID returned by open_page_session.'],
        'max_nodes'  => ['type' => 'integer', 'description' => 'Maximum number of DOM nodes to include in the snapshot.'],
    ]
);

$closePageSession = new ClosePageSession($adapter);
$server->addTool(
    callback: [$closePageSession, 'execute'],
    name: 'close_page_session',
    description: 'Close a browser session and release its resources.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Session ID to close.'],
    ]
);

$server->run();
