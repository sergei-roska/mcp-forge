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
    description: 'Open a browser session at a URL. Returns a session_id for subsequent tools.',
    inputSchema: [
        'url'        => ['type' => 'string', 'description' => 'Target URL to open.'],
        'wait_until' => ['type' => 'string', 'description' => 'Navigation wait condition: load, domcontentloaded, networkidle, or commit.'],
        'width'      => ['type' => 'integer', 'description' => 'Viewport width in pixels.'],
        'height'     => ['type' => 'integer', 'description' => 'Viewport height in pixels.'],
    ]
);

$captureFullPageScreenshot = new CaptureFullPageScreenshot($adapter);
$server->addTool(
    callback: [$captureFullPageScreenshot, 'execute'],
    name: 'capture_full_page_screenshot',
    description: 'Save screenshot of entire page height. Returns file path.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
    ]
);

$captureViewportScreenshot = new CaptureViewportScreenshot($adapter);
$server->addTool(
    callback: [$captureViewportScreenshot, 'execute'],
    name: 'capture_viewport_screenshot',
    description: 'Save screenshot of visible viewport area. Returns file path.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
    ]
);

$captureRegionScreenshot = new CaptureRegionScreenshot($adapter);
$server->addTool(
    callback: [$captureRegionScreenshot, 'execute'],
    name: 'capture_region_screenshot',
    description: 'Save screenshot of element bounding box or specific pixel region. Returns file path.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
        'selector'   => ['type' => 'string', 'description' => 'CSS selector to screenshot. Overrides pixel coordinates.'],
        'x'          => ['type' => 'integer', 'description' => 'Region left offset in pixels (ignored if selector is provided).'],
        'y'          => ['type' => 'integer', 'description' => 'Region top offset in pixels (ignored if selector is provided).'],
        'width'      => ['type' => 'integer', 'description' => 'Region width in pixels (ignored if selector is provided).'],
        'height'     => ['type' => 'integer', 'description' => 'Region height in pixels (ignored if selector is provided).'],
    ]
);

$inspectDomExcerpt = new InspectDomExcerpt($adapter);
$server->addTool(
    callback: [$inspectDomExcerpt, 'execute'],
    name: 'inspect_dom_excerpt',
    description: 'Extract HTML content from an element matching a CSS selector.',
    inputSchema: [
        'session_id'         => ['type' => 'string', 'description' => 'Active browser session ID.'],
        'selector'           => ['type' => 'string', 'description' => 'CSS selector of target element.'],
        'max_chars'          => ['type' => 'integer', 'description' => 'Limit total returned HTML character count.'],
        'include_outer_html' => ['type' => 'boolean', 'description' => 'Return outerHTML instead of innerHTML.'],
    ]
);

$inspectLayout = new InspectLayout($adapter);
$server->addTool(
    callback: [$inspectLayout, 'execute'],
    name: 'inspect_layout',
    description: 'Get bounding boxes and computed CSS styles for a list of selectors.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
        'selectors'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'List of CSS selectors to inspect.'],
    ]
);

$capturePageSnapshot = new CapturePageSnapshot($adapter);
$server->addTool(
    callback: [$capturePageSnapshot, 'execute'],
    name: 'capture_page_snapshot',
    description: 'Get lightweight DOM tree: tag, ID, classes, and text preview for nodes.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
        'max_nodes'  => ['type' => 'integer', 'description' => 'Maximum number of DOM nodes to include in snapshot.'],
    ]
);

$closePageSession = new ClosePageSession($adapter);
$server->addTool(
    callback: [$closePageSession, 'execute'],
    name: 'close_page_session',
    description: 'Close a browser session and release resources.',
    inputSchema: [
        'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
    ]
);

$server->run();
