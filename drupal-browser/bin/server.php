<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Mcp\Server;
use Mcp\Server\Transport\StdioTransport;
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

$container = new \Mcp\Capability\Registry\Container();

$builder = Server::builder()
    ->setServerInfo('drupal-browser', '0.1.0')
    ->setContainer($container);

// Register Tools

$openPageSession = new OpenPageSession($adapter);
$container->set(OpenPageSession::class, $openPageSession);
$builder->addTool(
    handler: [OpenPageSession::class, 'execute'],
    name: 'open_page_session',
    description: 'Open a Playwright page for subsequent inspection. Call first for any browser workflow; returns the session_id required by all other tools and waits according to wait_until.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'url'        => ['type' => 'string', 'description' => 'Absolute URL to navigate to. The returned session remains open for subsequent browser tools.'],
            'wait_until' => ['type' => 'string', 'description' => 'When navigation is considered complete: load, domcontentloaded, networkidle, or commit. Choose networkidle only when the page settles.'],
            'width'      => ['type' => 'integer', 'description' => 'Initial viewport width in CSS pixels.'],
            'height'     => ['type' => 'integer', 'description' => 'Initial viewport height in CSS pixels.'],
        ]
    ]
);

$captureFullPageScreenshot = new CaptureFullPageScreenshot($adapter);
$container->set(CaptureFullPageScreenshot::class, $captureFullPageScreenshot);
$builder->addTool(
    handler: [CaptureFullPageScreenshot::class, 'execute'],
    name: 'capture_full_page_screenshot',
    description: 'Capture the full scrollable page from an active session. Use when visual evidence must include content below the viewport; returns the saved artifact path.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'session_id' => ['type' => 'string', 'description' => 'session_id returned by open_page_session; identifies the page to inspect.'],
        ]
    ]
);

$captureViewportScreenshot = new CaptureViewportScreenshot($adapter);
$container->set(CaptureViewportScreenshot::class, $captureViewportScreenshot);
$builder->addTool(
    handler: [CaptureViewportScreenshot::class, 'execute'],
    name: 'capture_viewport_screenshot',
    description: 'Capture only the currently visible viewport of an active session. Use for above-the-fold or viewport-specific visual checks; returns the saved artifact path.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
        ]
    ]
);

$captureRegionScreenshot = new CaptureRegionScreenshot($adapter);
$container->set(CaptureRegionScreenshot::class, $captureRegionScreenshot);
$builder->addTool(
    handler: [CaptureRegionScreenshot::class, 'execute'],
    name: 'capture_region_screenshot',
    description: 'Capture a selected page region from an active session. Prefer selector for an element; otherwise provide x, y, width, and height pixel coordinates; returns the saved artifact path.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
            'selector'   => ['type' => 'string', 'description' => 'CSS selector to screenshot. Overrides pixel coordinates.'],
            'x'          => ['type' => 'integer', 'description' => 'Region left offset in pixels (ignored if selector is provided).'],
            'y'          => ['type' => 'integer', 'description' => 'Region top offset in pixels (ignored if selector is provided).'],
            'width'      => ['type' => 'integer', 'description' => 'Region width in pixels (ignored if selector is provided).'],
            'height'     => ['type' => 'integer', 'description' => 'Region height in pixels (ignored if selector is provided).'],
        ]
    ]
);

$inspectDomExcerpt = new InspectDomExcerpt($adapter);
$container->set(InspectDomExcerpt::class, $inspectDomExcerpt);
$builder->addTool(
    handler: [InspectDomExcerpt::class, 'execute'],
    name: 'inspect_dom_excerpt',
    description: 'Extract innerHTML or outerHTML for one CSS-selected element in an active session. Use to inspect exact markup; max_chars limits the returned text.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'session_id'         => ['type' => 'string', 'description' => 'Active browser session ID.'],
            'selector'           => ['type' => 'string', 'description' => 'CSS selector of target element.'],
            'max_chars'          => ['type' => 'integer', 'description' => 'Limit total returned HTML character count.'],
            'include_outer_html' => ['type' => 'boolean', 'description' => 'Return outerHTML instead of innerHTML.'],
        ]
    ]
);

$inspectLayout = new InspectLayout($adapter);
$container->set(InspectLayout::class, $inspectLayout);
$builder->addTool(
    handler: [InspectLayout::class, 'execute'],
    name: 'inspect_layout',
    description: 'Inspect geometry and computed CSS for multiple CSS selectors in an active session. Use to diagnose layout or visibility; returns one result per selector.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
            'selectors'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'List of CSS selectors to inspect.'],
        ]
    ]
);

$capturePageSnapshot = new CapturePageSnapshot($adapter);
$container->set(CapturePageSnapshot::class, $capturePageSnapshot);
$builder->addTool(
    handler: [CapturePageSnapshot::class, 'execute'],
    name: 'capture_page_snapshot',
    description: 'Return a bounded DOM outline with tags, IDs, classes, and text previews. Use for structural page discovery before targeted DOM or layout inspection; max_nodes limits output size.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
            'max_nodes'  => ['type' => 'integer', 'description' => 'Maximum number of DOM nodes to include in snapshot.'],
        ]
    ]
);

$closePageSession = new ClosePageSession($adapter);
$container->set(ClosePageSession::class, $closePageSession);
$builder->addTool(
    handler: [ClosePageSession::class, 'execute'],
    name: 'close_page_session',
    description: 'Close an active browser session and release its Playwright resources. Call after the browser workflow is complete; returns the close result.',
    inputSchema: [
        'type' => 'object',
        'properties' => [
            'session_id' => ['type' => 'string', 'description' => 'Active browser session ID.'],
        ]
    ]
);

$server = $builder->build();
$server->run(new StdioTransport());
