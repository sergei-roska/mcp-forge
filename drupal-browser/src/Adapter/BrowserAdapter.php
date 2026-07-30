<?php

namespace DrupalMcp\Browser\Adapter;

use DrupalMcp\SharedArgs\ToolClock;

class BrowserAdapter {
    private string $sidecarPath;
    private string $artifactsDir;
    /** @var resource|null */
    private $process = null;
    private array $pipes = [];
    private int $commandTimeout;

    public function __construct(string $sidecarPath, ?string $artifactsDir = null, int $commandTimeout = 30) {
        if (!file_exists($sidecarPath)) {
            throw new AdapterException("Sidecar script not found: $sidecarPath");
        }
        $this->sidecarPath = $sidecarPath;
        $this->artifactsDir = $artifactsDir ?? dirname($sidecarPath, 2) . '/artifacts';
        $this->commandTimeout = $commandTimeout;
    }

    private function ensureSidecar(): void {
        if ($this->process !== null && is_resource($this->process)) {
            $status = proc_get_status($this->process);
            if ($status['running']) return;
            // Fallen sidecar — clean up and restart
            $this->cleanup();
        }

        // Verify node is available
        $check = proc_open(['node', '--version'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $checkPipes);
        if (!is_resource($check)) {
            throw new AdapterException("ENV_NOT_READY: 'node' not found on PATH");
        }
        proc_close($check);

        $descriptors = [
            0 => ['pipe', 'r'],  // stdin  — we write commands
            1 => ['pipe', 'w'],  // stdout — we read responses
            2 => ['pipe', 'w'],  // stderr — captured for error reporting
        ];

        $env = array_merge($_ENV, $_SERVER, ['ARTIFACTS_DIR' => $this->artifactsDir]);
        // Remove numeric keys that proc_open rejects
        $env = array_filter($env, fn($k) => is_string($k), ARRAY_FILTER_USE_KEY);

        $this->process = proc_open(['node', $this->sidecarPath], $descriptors, $this->pipes, null, $env);

        if (!is_resource($this->process)) {
            throw new AdapterException("Failed to start Playwright sidecar process");
        }

        // Non-blocking stdout so stream_select works
        stream_set_blocking($this->pipes[1], false);
        stream_set_blocking($this->pipes[2], false);
    }

    /**
     * Send one command to the sidecar and return the response data array.
     */
    public function command(string $action, array $params = []): array {
        // This server's tools have no RequestContext to hook, but each of them issues
        // exactly one command, so the round trip below is the whole cost of the call.
        ToolClock::restart();

        $this->ensureSidecar();

        $id = uniqid('r', true);
        $line = json_encode(['id' => $id, 'action' => $action, 'params' => $params]) . "\n";

        if (fwrite($this->pipes[0], $line) === false) {
            throw new AdapterException("Failed to write to sidecar stdin");
        }
        fflush($this->pipes[0]);

        $deadline = microtime(true) + $this->commandTimeout;

        while (microtime(true) < $deadline) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) break;

            $read = [$this->pipes[1]];
            $write = $except = null;
            $tvSec  = (int) $remaining;
            $tvUsec = (int)(($remaining - $tvSec) * 1_000_000);

            $ready = stream_select($read, $write, $except, $tvSec, $tvUsec);

            if ($ready === false || $ready === 0) {
                // Check sidecar alive
                $status = proc_get_status($this->process);
                if (!$status['running']) {
                    $stderr = @stream_get_contents($this->pipes[2]) ?: '';
                    throw new AdapterException("Sidecar process exited unexpectedly. Stderr: $stderr");
                }
                continue;
            }

            $responseLine = fgets($this->pipes[1]);
            if ($responseLine === false || $responseLine === '') continue;

            $trimmed = trim($responseLine);
            if ($trimmed === '') continue;

            $response = json_decode($trimmed, true);
            if (!is_array($response)) continue;
            if (($response['id'] ?? null) !== $id) continue;

            if ($response['ok'] === true) {
                return $response['data'] ?? [];
            } else {
                throw new AdapterException($response['error'] ?? 'Unknown sidecar error');
            }
        }

        throw new AdapterException("Timeout ({$this->commandTimeout}s) waiting for sidecar response (action: $action)");
    }

    private function cleanup(): void {
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) @fclose($pipe);
        }
        $this->pipes = [];
        if ($this->process !== null && is_resource($this->process)) {
            @proc_close($this->process);
        }
        $this->process = null;
    }

    public function __destruct() {
        $this->cleanup();
    }
}
