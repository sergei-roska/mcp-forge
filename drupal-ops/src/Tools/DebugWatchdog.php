<?php

namespace DrupalMcp\Ops\Tools;

use DrupalMcp\Ops\Adapter\DrushAdapter;
use DrupalMcp\Ops\Adapter\AdapterException;
use DrupalMcp\Ops\Support\Envelope;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

/**
 * Queries the `watchdog` table through a booted Drupal.
 *
 * There is deliberately no request_id filter: core's watchdog schema has no such
 * column (checked against Drupal 10.6), so the parameter that used to be declared
 * here could never be applied and silently returned unfiltered results.
 */
class DebugWatchdog {
    private DrushAdapter $adapter;

    public function __construct(DrushAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Specific watchdog entry ID to retrieve")]
        ?int $wid = null,
        #[Schema(description: "Filter by severity level (0=Emergency, 1=Alert, 2=Critical, 3=Error, 4=Warning, 5=Notice, 6=Info, 7=Debug)")]
        ?string $severity = null,
        #[Schema(description: "Filter by log type/channel")]
        ?string $type = null,
        #[Schema(description: "Substring to match against the message template and its serialized variables (class names, file paths, exception text)")]
        ?string $query = null,
        #[Schema(description: "Return entries since this datetime (e.g. 2026-01-01 or -1 hour)")]
        ?string $since = null,
        #[Schema(description: "Return entries until this datetime")]
        ?string $until = null,
        #[Schema(description: "Filter by user ID")]
        ?int $uid = null,
        #[Schema(description: "Maximum number of entries to return")]
        ?int $limit = 50,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        try {
            $params = [];
            if ($wid !== null) $params['wid'] = $wid;
            if ($severity !== null) $params['severity'] = $severity;
            if ($type !== null) $params['type'] = $type;
            if ($query !== null) $params['query'] = $query;
            if ($since !== null) $params['since'] = $since;
            if ($until !== null) $params['until'] = $until;
            if ($uid !== null) $params['uid'] = $uid;
            $params['limit'] = $limit ?? 50;

            $php = <<<'PHP'
$query = \Drupal::database()->select('watchdog', 'w')
  ->fields('w', ['wid', 'uid', 'type', 'message', 'variables', 'severity', 'link', 'location', 'referer', 'hostname', 'timestamp']);
if (isset($params['wid'])) $query->condition('wid', $params['wid']);
if (isset($params['severity'])) $query->condition('severity', (int) $params['severity']);
if (!empty($params['type'])) $query->condition('type', $params['type']);
if (!empty($params['query'])) {
  // `message` holds the untranslated template (e.g. "%type: @message in %function")
  // while the class name, file path and exception text live in the serialized
  // `variables` column. Matching only `message` misses the actual error text.
  $like = '%' . \Drupal::database()->escapeLike($params['query']) . '%';
  $query->condition($query->orConditionGroup()
    ->condition('message', $like, 'LIKE')
    ->condition('variables', $like, 'LIKE'));
}
if (!empty($params['since'])) { $since = strtotime($params['since']); if ($since !== false) $query->condition('timestamp', $since, '>='); }
if (!empty($params['until'])) { $until = strtotime($params['until']); if ($until !== false) $query->condition('timestamp', $until, '<='); }
if (isset($params['uid'])) $query->condition('uid', $params['uid']);
$query->orderBy('wid', 'DESC');
$query->range(0, (int)($params['limit'] ?? 50));
$results = [];
try {
    $records = $query->execute();
    foreach ($records as $row) {
        // Return the template and the raw serialized variables untouched. The
        // interpolation happens on the server side through Envelope::safeTranslate(),
        // so both this server and drupal-db-ops share one hardened code path.
        $results[] = ['event_id' => (int)$row->wid, 'timestamp' => date('Y-m-d\TH:i:sP', $row->timestamp), 'severity' => (int)$row->severity, 'type' => (string)$row->type, 'message' => (string)$row->message, 'variables' => (string)$row->variables];
    }
} catch (\Exception $e) { return ['error' => 'watchdog query failed', 'details' => $e->getMessage()]; }
return $results;
PHP;

            $res = $this->adapter->evaluate($php, $params);
            $rows = is_array($res) && !isset($res['error']) ? $res : [];

            $items = [];
            foreach ($rows as $row) {
                // Unserializing here means Drupal's classes are absent, so a value
                // whose class was removed arrives as __PHP_Incomplete_Class — the
                // case safeTranslate() exists to survive. A bare strtr() would raise
                // a TypeError on exactly the broken sites this tool is used on.
                $vars = @unserialize((string) ($row['variables'] ?? ''));
                $items[] = [
                    'event_id'  => (int) ($row['event_id'] ?? 0),
                    'timestamp' => (string) ($row['timestamp'] ?? ''),
                    'severity'  => (int) ($row['severity'] ?? 0),
                    'type'      => (string) ($row['type'] ?? ''),
                    'message'   => Envelope::safeTranslate((string) ($row['message'] ?? ''), $vars),
                ];
            }

            return Envelope::ok(
                "Found " . count($items) . " watchdog entries.",
                $items,
                ['returned' => count($items), 'total' => count($items)],
                ['tool' => 'debug_watchdog']
            );
        } catch (AdapterException $e) {
            return Envelope::error('DRUPAL_BOOTSTRAP_FAILED', $e->getMessage(), 'Make sure your local site is running and bootstrapped', [
                'tool' => 'debug_watchdog'
            ]);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs for details', [
                'tool' => 'debug_watchdog'
            ]);
        }
    }
}
