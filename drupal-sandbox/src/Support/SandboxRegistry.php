<?php

namespace DrupalMcp\Sandbox\Support;

/**
 * Artifact storage and metadata tracking for sandbox clones and snapshots.
 *
 * Dumps of a Drupal database contain real user data, so everything written
 * here is created with owner-only permissions and carries an explicit retention
 * deadline that inspect_sandbox_state surfaces.
 */
class SandboxRegistry {

    private string $dir;

    public function __construct(string $projectRoot) {
        $this->dir = rtrim($projectRoot, '/') . '/artifacts/sandbox';
    }

    public function directory(): string {
        return $this->dir;
    }

    /** Owner-only: these files hold production-shaped data. */
    public function ensureDirectory(): void {
        if (!is_dir($this->dir)) {
            if (!@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
                throw new \RuntimeException("Unable to create sandbox artifact directory: {$this->dir}");
            }
        }
        @chmod($this->dir, 0700);

        // These dumps land in the target Drupal project, whose .gitignore this
        // server does not control. A self-ignoring directory makes committing
        // real user data impossible regardless of how that project is set up.
        $ignore = "{$this->dir}/.gitignore";
        if (!file_exists($ignore)) {
            file_put_contents($ignore, "# Database dumps contain real site data. Never commit them.\n*\n");
            @chmod($ignore, 0600);
        }
    }

    public function metaPath(string $sandboxId): string {
        return "{$this->dir}/{$sandboxId}.json";
    }

    public function dumpPath(string $id): string {
        return "{$this->dir}/{$id}.sql";
    }

    public function relative(string $absolute): string {
        return 'artifacts/sandbox/' . basename($absolute);
    }

    public function writeMeta(string $sandboxId, array $meta): void {
        $this->ensureDirectory();
        $path = $this->metaPath($sandboxId);
        file_put_contents($path, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod($path, 0600);
    }

    public function readMeta(string $sandboxId): ?array {
        $path = $this->metaPath($sandboxId);
        if (!file_exists($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }

    public function deleteMeta(string $sandboxId): void {
        @unlink($this->metaPath($sandboxId));
    }

    /** @return array<int,array<string,mixed>> */
    public function allMeta(): array {
        if (!is_dir($this->dir)) {
            return [];
        }
        $out = [];
        foreach (glob("{$this->dir}/*.json") ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && isset($data['sandbox_id'])) {
                $out[] = $data;
            }
        }
        return $out;
    }

    public function protectFile(string $path): void {
        @chmod($path, 0600);
    }

    public static function expiresAt(string $createdAt, int $retentionHours): string {
        $created = strtotime($createdAt) ?: time();
        return date('c', $created + ($retentionHours * 3600));
    }

    public static function isExpired(string $expiresAt): bool {
        $deadline = strtotime($expiresAt);
        return $deadline !== false && $deadline < time();
    }
}
