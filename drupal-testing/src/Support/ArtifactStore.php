<?php

namespace DrupalMcp\Testing\Support;

class ArtifactStore {
    private string $root;

    public function __construct(
        string $root,
        private readonly int $maxArtifactBytes = 1048576,
        private readonly int $retentionDays = 7
    ) {
        if (!is_dir($root) && !mkdir($root, 0770, true) && !is_dir($root)) {
            throw new \RuntimeException("Unable to create artifact directory: $root");
        }

        $real = realpath($root);
        if ($real === false) {
            throw new \RuntimeException("Unable to resolve artifact directory: $root");
        }
        $this->root = $real;
    }

    public function root(): string {
        return $this->root;
    }

    public function createRun(string $kind, array $metadata): array {
        $testRunId = gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(8));
        $directory = $this->root . DIRECTORY_SEPARATOR . $testRunId;
        if (!mkdir($directory, 0770, false) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create test run artifact directory.');
        }

        $record = array_merge($metadata, [
            'test_run_id' => $testRunId,
            'kind' => $kind,
            'artifact_directory' => $directory,
            'retention_days' => $this->retentionDays,
            'max_artifact_bytes' => $this->maxArtifactBytes,
        ]);
        $this->writeJson($testRunId, 'metadata.json', $record);
        return $record;
    }

    public function runDirectory(string $testRunId): string {
        $this->assertRunId($testRunId);
        $directory = $this->root . DIRECTORY_SEPARATOR . $testRunId;
        if (!is_dir($directory)) {
            throw new \InvalidArgumentException("Unknown test_run_id: $testRunId");
        }
        return $directory;
    }

    public function writeText(string $testRunId, string $filename, string $content): array {
        $path = $this->artifactPath($testRunId, $filename);
        $redacted = Redactor::text($content);
        $truncated = strlen($redacted) > $this->maxArtifactBytes;
        if ($truncated) {
            $redacted = substr($redacted, 0, $this->maxArtifactBytes)
                . "\n[TRUNCATED BY DRUPAL-TESTING]\n";
        }
        if (file_put_contents($path, $redacted, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write artifact: $filename");
        }

        return [
            'name' => $filename,
            'path' => $path,
            'size' => filesize($path) ?: 0,
            'truncated' => $truncated,
            'sha256' => hash_file('sha256', $path) ?: null,
        ];
    }

    public function writeJson(string $testRunId, string $filename, array $data): array {
        $json = json_encode(
            Redactor::value($data),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($json === false) {
            throw new \RuntimeException("Unable to encode artifact: $filename");
        }
        return $this->writeText($testRunId, $filename, $json . "\n");
    }

    public function copyFile(string $testRunId, string $filename, string $source): ?array {
        if (!is_file($source)) {
            return null;
        }
        $content = file_get_contents($source, false, null, 0, $this->maxArtifactBytes + 1);
        if ($content === false) {
            return null;
        }
        return $this->writeText($testRunId, $filename, $content);
    }

    public function manifest(string $testRunId): array {
        $directory = $this->runDirectory($testRunId);
        $artifacts = [];
        foreach (scandir($directory) ?: [] as $filename) {
            if ($filename === '.' || $filename === '..') {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $filename;
            if (!is_file($path)) {
                continue;
            }
            $artifacts[] = [
                'name' => $filename,
                'path' => $path,
                'size' => filesize($path) ?: 0,
                'sha256' => hash_file('sha256', $path) ?: null,
                'modified_at' => gmdate(DATE_ATOM, filemtime($path) ?: time()),
            ];
        }

        return [
            'test_run_id' => $testRunId,
            'artifact_directory' => $directory,
            'artifacts' => $artifacts,
            'retention_days' => $this->retentionDays,
        ];
    }

    public function collect(string $testRunId, bool $includeContents, int $maxChars): array {
        $manifest = $this->manifest($testRunId);
        if (!$includeContents) {
            return $manifest;
        }

        $remaining = max(0, $maxChars);
        foreach ($manifest['artifacts'] as &$artifact) {
            if ($remaining === 0) {
                $artifact['content_unavailable'] = 'response_limit_reached';
                continue;
            }
            $content = file_get_contents($artifact['path']);
            if ($content === false) {
                $artifact['content_unavailable'] = 'read_failed';
                continue;
            }
            $excerpt = substr($content, 0, $remaining);
            $artifact['content'] = Redactor::text($excerpt);
            $artifact['content_truncated'] = strlen($content) > strlen($excerpt);
            $remaining -= strlen($excerpt);
        }
        unset($artifact);

        return $manifest;
    }

    private function artifactPath(string $testRunId, string $filename): string {
        $directory = $this->runDirectory($testRunId);
        if ($filename !== basename($filename) || !preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
            throw new \InvalidArgumentException('Artifact filename is invalid.');
        }
        return $directory . DIRECTORY_SEPARATOR . $filename;
    }

    private function assertRunId(string $testRunId): void {
        if (!preg_match('/^\d{8}T\d{6}Z-[a-f0-9]{16}$/', $testRunId)) {
            throw new \InvalidArgumentException('Invalid test_run_id.');
        }
    }
}
