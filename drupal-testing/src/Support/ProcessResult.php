<?php

namespace DrupalMcp\Testing\Support;

class ProcessResult {
    public function __construct(
        public readonly array $command,
        public readonly ?int $exitCode,
        public readonly string $stdout,
        public readonly string $stderr,
        public readonly int $durationMs,
        public readonly bool $timedOut,
        public readonly bool $signaled
    ) {
    }
}
