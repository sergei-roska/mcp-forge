<?php

namespace DrupalMcp\DbOps\Tools;

use DrupalMcp\DbOps\Adapter\PdoAdapter;
use DrupalMcp\DbOps\Adapter\AdapterException;
use DrupalMcp\DbOps\Support\Envelope;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

/**
 * SQL-only implementation: queries the `watchdog` table directly via PDO.
 * Requires: database reachable. Does not require Drupal to bootstrap.
 */
class DebugWatchdog {
    private PdoAdapter $adapter;

    public function __construct(PdoAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Specific log entry ID (WID).")]
        ?int $wid = null,
        #[Schema(description: "Filter by severity (0=Emergency..7=Debug).")]
        ?string $severity = null,
        #[Schema(description: "Filter by log type/channel.")]
        ?string $type = null,
        #[Schema(description: "Substring to match against the message template and its serialized variables (class names, file paths, exception text).")]
        ?string $query = null,
        #[Schema(description: "Filter entries since datetime (e.g., -1 hour, 2026-01-01).")]
        ?string $since = null,
        #[Schema(description: "Filter entries until datetime.")]
        ?string $until = null,
        #[Schema(description: "Filter by user ID.")]
        ?int $uid = null,
        #[Schema(description: "Max entries to return.")]
        ?int $limit = 50,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        try {
            $pdo   = $this->adapter->getPdo();
            $table = $this->adapter->table('watchdog');

            [$sql, $params] = $this->buildQuery($table, [
                'wid'      => $wid,
                'severity' => $severity,
                'type'     => $type,
                'query'    => $query,
                'since'    => $since,
                'until'    => $until,
                'uid'      => $uid,
            ], $limit);

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            $items = [];
            foreach ($rows as $row) {
                $vars    = @unserialize((string) $row->variables);
                $message = Envelope::safeTranslate((string) $row->message, $vars);
                $items[] = [
                    'event_id'  => (int)   $row->wid,
                    'timestamp' => date('Y-m-d\TH:i:sP', (int) $row->timestamp),
                    'severity'  => (int)   $row->severity,
                    'type'      => (string) $row->type,
                    'message'   => $message,
                ];
            }

            return Envelope::ok(
                "Found " . count($items) . " watchdog entries.",
                $items,
                ['returned' => count($items), 'total' => count($items)],
                ['tool' => 'debug_watchdog']
            );
        } catch (AdapterException $e) {
            return Envelope::error('DB_CONNECTION_FAILED', $e->getMessage(), 'Verify PROJECT_ROOT and settings.php are correct', [
                'tool' => 'debug_watchdog'
            ]);
        } catch (\Exception $e) {
            if (Envelope::isMissingTable($e)) {
                // Distinct from a genuine error: there is no log to read, because
                // Drupal is not writing one to the database.
                return Envelope::error('WATCHDOG_TABLE_MISSING', 'The watchdog table does not exist: ' . $e->getMessage(), 'The dblog module is probably not installed, or logging is routed to syslog/monolog — check the PHP error log and the site log files instead', [
                    'tool' => 'debug_watchdog'
                ]);
            }

            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs for details', [
                'tool' => 'debug_watchdog'
            ]);
        }
    }

    /**
     * Build the SELECT and its bound parameters from the supplied filters.
     *
     * Extracted so the filter logic can be asserted without a live database —
     * see tests/unit_watchdog_sql.php.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildQuery(string $table, array $filters, ?int $limit): array {
        $sql    = "SELECT wid, uid, type, message, variables, severity, link, location, hostname, timestamp FROM $table WHERE 1=1";
        $params = [];

        // Compared with !== null, never !empty(): severity 0 is Emergency, the most
        // severe level there is, and must not be treated as "no filter given".
        if ($filters['wid'] !== null) {
            $sql .= " AND wid = :wid";
            $params[':wid'] = $filters['wid'];
        }
        if ($filters['severity'] !== null) {
            $sql .= " AND severity = :severity";
            $params[':severity'] = (int) $filters['severity'];
        }
        if ($filters['type'] !== null) {
            $sql .= " AND type = :type";
            $params[':type'] = $filters['type'];
        }
        if ($filters['query'] !== null) {
            // `message` holds the untranslated template (e.g. "%type: @message in
            // %function") while the class name, file path and exception text live in
            // the serialized `variables` column. Matching only `message` misses the
            // actual error text — the common case when triaging a crash.
            $sql .= " AND (message LIKE :query_message OR variables LIKE :query_variables)";
            $params[':query_message']   = '%' . $filters['query'] . '%';
            $params[':query_variables'] = '%' . $filters['query'] . '%';
        }
        if ($filters['since'] !== null) {
            $ts = strtotime($filters['since']);
            if ($ts !== false) {
                $sql .= " AND timestamp >= :since";
                $params[':since'] = $ts;
            }
        }
        if ($filters['until'] !== null) {
            $ts = strtotime($filters['until']);
            if ($ts !== false) {
                $sql .= " AND timestamp <= :until";
                $params[':until'] = $ts;
            }
        }
        if ($filters['uid'] !== null) {
            $sql .= " AND uid = :uid";
            $params[':uid'] = $filters['uid'];
        }

        // Clamped to an integer before interpolation — never bound, because MySQL
        // does not accept a placeholder in LIMIT under emulated prepares.
        $limitVal = max(1, min(500, $limit ?? 50));
        $sql .= " ORDER BY wid DESC LIMIT $limitVal";

        return [$sql, $params];
    }
}
