<?php

require_once __DIR__ . '/../vendor/autoload.php';

use DrupalMcp\Browser\Adapter\BrowserAdapter;
use DrupalMcp\Browser\Adapter\AdapterException;
use DrupalMcp\Browser\Tools\OpenPageSession;
use DrupalMcp\Browser\Tools\CaptureFullPageScreenshot;
use DrupalMcp\Browser\Tools\CaptureViewportScreenshot;
use DrupalMcp\Browser\Tools\CaptureRegionScreenshot;
use DrupalMcp\Browser\Tools\InspectDomExcerpt;
use DrupalMcp\Browser\Tools\InspectLayout;
use DrupalMcp\Browser\Tools\CapturePageSnapshot;
use DrupalMcp\Browser\Tools\ClosePageSession;

// Mock adapter — bypasses sidecar entirely.
class MockBrowserAdapter extends BrowserAdapter {
    public function __construct() {} // skip sidecar existence check

    public function command(string $action, array $params = []): array {
        switch ($action) {
            case 'open_session':
                return [
                    'session_id' => 'mock-session-abc',
                    'url'        => $params['url'],
                    'title'      => 'Mock Page Title',
                    'viewport'   => ['width' => $params['width'] ?? 1280, 'height' => $params['height'] ?? 720],
                ];
            case 'screenshot_full':
                return [
                    'image_path' => '/tmp/mock_full_123.png',
                    'width'      => 1280,
                    'height'     => 720,
                    'full_page'  => true,
                ];
            case 'screenshot_viewport':
                return [
                    'image_path' => '/tmp/mock_viewport_123.png',
                    'width'      => 1280,
                    'height'     => 720,
                ];
            case 'screenshot_region':
                return [
                    'image_path' => '/tmp/mock_region_123.png',
                    'bounds'     => ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 100],
                    'source'     => 'coordinates',
                ];
            case 'dom_excerpt':
                return [
                    'source'    => $params['selector'] ?? 'body',
                    'found'     => true,
                    'excerpt'   => '<div>Mock content</div>',
                    'truncated' => false,
                ];
            case 'inspect_layout':
                $sels = $params['selectors'] ?? [];
                return [
                    'inspected_count' => count($sels),
                    'items'           => array_map(fn($s) => [
                        'selector' => $s,
                        'found'    => true,
                        'bounds'   => ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 50],
                        'styles'   => ['display' => 'block', 'visibility' => 'visible', 'opacity' => '1', 'zIndex' => 'auto', 'overflow' => 'visible'],
                    ], $sels),
                ];
            case 'page_snapshot':
                $max = $params['max_nodes'] ?? 100;
                return [
                    'node_count' => 3,
                    'summary'    => "Page snapshot with 3 nodes (capped at $max)",
                    'excerpt'    => [
                        ['tag' => 'html', 'id' => '', 'classes' => [], 'text_preview' => ''],
                        ['tag' => 'head', 'id' => '', 'classes' => [], 'text_preview' => ''],
                        ['tag' => 'body', 'id' => '', 'classes' => [], 'text_preview' => 'Mock content'],
                    ],
                ];
            case 'close_session':
                return [
                    'session_id' => $params['session_id'],
                    'closed'     => true,
                ];
            default:
                throw new AdapterException("Unknown action: $action");
        }
    }
}

// Failing adapter for NOT_FOUND error test.
class FailingBrowserAdapter extends BrowserAdapter {
    public function __construct() {} // skip sidecar existence check

    public function command(string $action, array $params = []): array {
        if ($action === 'screenshot_full') {
            throw new AdapterException("Session not found: {$params['session_id']}");
        }
        throw new AdapterException("Unexpected action: $action");
    }
}

$adapter        = new MockBrowserAdapter();
$failingAdapter = new FailingBrowserAdapter();
$allPassed      = true;

function assertEnvelope(array $envelope, string $toolName): void {
    if (!isset($envelope['ok'])) {
        throw new \Exception("[$toolName] Envelope missing 'ok' key.");
    }
    if ($envelope['ok'] !== true) {
        throw new \Exception("[$toolName] Expected ok=true, got ok=false. Errors: " . json_encode($envelope['errors'] ?? []));
    }
    if (!isset($envelope['summary'])) {
        throw new \Exception("[$toolName] Envelope missing 'summary' key.");
    }
    if (!is_array($envelope['data'])) {
        throw new \Exception("[$toolName] Envelope 'data' is not an array.");
    }
    if (!is_array($envelope['counts'])) {
        throw new \Exception("[$toolName] Envelope 'counts' is not an array.");
    }
    if (!is_array($envelope['meta'])) {
        throw new \Exception("[$toolName] Envelope 'meta' is not an array.");
    }
    if ($envelope['meta']['tool'] !== $toolName) {
        throw new \Exception("[$toolName] Expected meta.tool='$toolName', got '{$envelope['meta']['tool']}'");
    }
}

$tests = [
    'open_page_session' => function() use ($adapter) {
        $tool = new OpenPageSession($adapter);
        $res  = $tool->execute('https://example.com');
        assertEnvelope($res, 'open_page_session');
        if (($res['data'][0]['session_id'] ?? null) !== 'mock-session-abc') {
            throw new \Exception("Expected session_id='mock-session-abc'.");
        }
        echo "  [PASS] open_page_session works.\n";
    },

    'capture_full_page_screenshot' => function() use ($adapter) {
        $tool = new CaptureFullPageScreenshot($adapter);
        $res  = $tool->execute('mock-session-abc');
        assertEnvelope($res, 'capture_full_page_screenshot');
        if (($res['data'][0]['image_path'] ?? null) !== '/tmp/mock_full_123.png') {
            throw new \Exception("Expected image_path='/tmp/mock_full_123.png'.");
        }
        echo "  [PASS] capture_full_page_screenshot works.\n";
    },

    'capture_viewport_screenshot' => function() use ($adapter) {
        $tool = new CaptureViewportScreenshot($adapter);
        $res  = $tool->execute('mock-session-abc');
        assertEnvelope($res, 'capture_viewport_screenshot');
        if (($res['data'][0]['image_path'] ?? null) !== '/tmp/mock_viewport_123.png') {
            throw new \Exception("Expected image_path='/tmp/mock_viewport_123.png'.");
        }
        echo "  [PASS] capture_viewport_screenshot works.\n";
    },

    'capture_region_screenshot' => function() use ($adapter) {
        $tool = new CaptureRegionScreenshot($adapter);
        $res  = $tool->execute('mock-session-abc', null, 0, 0, 100, 100);
        assertEnvelope($res, 'capture_region_screenshot');
        if (($res['data'][0]['image_path'] ?? null) !== '/tmp/mock_region_123.png') {
            throw new \Exception("Expected image_path='/tmp/mock_region_123.png'.");
        }
        echo "  [PASS] capture_region_screenshot works.\n";
    },

    'inspect_dom_excerpt' => function() use ($adapter) {
        $tool = new InspectDomExcerpt($adapter);
        $res  = $tool->execute('mock-session-abc', 'body');
        assertEnvelope($res, 'inspect_dom_excerpt');
        if (($res['data'][0]['found'] ?? null) !== true) {
            throw new \Exception("Expected found=true.");
        }
        if (($res['data'][0]['source'] ?? null) !== 'body') {
            throw new \Exception("Expected source='body'.");
        }
        echo "  [PASS] inspect_dom_excerpt works.\n";
    },

    'inspect_layout' => function() use ($adapter) {
        $tool = new InspectLayout($adapter);
        $res  = $tool->execute('mock-session-abc', ['header', 'main', 'footer']);
        assertEnvelope($res, 'inspect_layout');
        if (count($res['data']) !== 3) {
            throw new \Exception("Expected 3 layout items.");
        }
        if (($res['data'][0]['selector'] ?? null) !== 'header') {
            throw new \Exception("Expected first selector='header'.");
        }
        echo "  [PASS] inspect_layout works.\n";
    },

    'capture_page_snapshot' => function() use ($adapter) {
        $tool = new CapturePageSnapshot($adapter);
        $res  = $tool->execute('mock-session-abc');
        assertEnvelope($res, 'capture_page_snapshot');
        if (count($res['data']) !== 3) {
            throw new \Exception("Expected 3 snapshot nodes.");
        }
        if (($res['data'][2]['tag'] ?? null) !== 'body') {
            throw new \Exception("Expected third node tag='body'.");
        }
        echo "  [PASS] capture_page_snapshot works.\n";
    },

    'close_page_session' => function() use ($adapter) {
        $tool = new ClosePageSession($adapter);
        $res  = $tool->execute('mock-session-abc');
        assertEnvelope($res, 'close_page_session');
        if (($res['data'][0]['closed'] ?? null) !== true) {
            throw new \Exception("Expected closed=true.");
        }
        echo "  [PASS] close_page_session works.\n";
    },

    'capture_full_page_screenshot:NOT_FOUND' => function() use ($failingAdapter) {
        $tool = new CaptureFullPageScreenshot($failingAdapter);
        $res  = $tool->execute('bad-id');
        if (($res['ok'] ?? null) !== false) {
            throw new \Exception("Expected ok=false for NOT_FOUND.");
        }
        $code = $res['errors'][0]['code'] ?? null;
        if ($code !== 'NOT_FOUND') {
            throw new \Exception("Expected error code NOT_FOUND, got '$code'.");
        }
        echo "  [PASS] capture_full_page_screenshot:NOT_FOUND works.\n";
    },
];

foreach ($tests as $name => $testFn) {
    echo "Running smoke test: $name ...\n";
    try {
        $testFn();
    } catch (\Exception $e) {
        echo "  [FAIL] $name failed: " . $e->getMessage() . "\n";
        $allPassed = false;
    }
}

if ($allPassed) {
    echo "\nALL BROWSER SMOKE TESTS PASSED SUCCESSFULLY!\n";
    exit(0);
} else {
    echo "\nSOME BROWSER SMOKE TESTS FAILED!\n";
    exit(1);
}
