<?php

namespace DrupalMcp\Browser\Tools;

use DrupalMcp\Browser\Adapter\BrowserAdapter;
use DrupalMcp\Browser\Adapter\AdapterException;
use DrupalMcp\Browser\Support\Envelope;
use Mcp\Attribute\Schema;

class ClosePageSession {
    private BrowserAdapter $adapter;

    public function __construct(BrowserAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Session ID returned by open_page_session.")]
        string $session_id
    ): array {
        try {
            $res = $this->adapter->command('close_session', [
                'session_id' => $session_id,
            ]);
            $summary = $res['closed']
                ? "Session {$res['session_id']} closed."
                : "Session {$res['session_id']} not found.";
            return Envelope::ok(
                $summary,
                [$res],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'close_page_session']
            );
        } catch (AdapterException $e) {
            if (str_contains($e->getMessage(), 'Session not found')) {
                return Envelope::error('NOT_FOUND', $e->getMessage(), 'Create a session first with open_page_session', ['tool' => 'close_page_session']);
            }
            return Envelope::error('ENV_NOT_READY', $e->getMessage(), 'Ensure Node.js and Playwright are installed', ['tool' => 'close_page_session']);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs', ['tool' => 'close_page_session']);
        }
    }
}
