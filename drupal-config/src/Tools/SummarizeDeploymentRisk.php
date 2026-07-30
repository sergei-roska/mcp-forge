<?php

namespace DrupalMcp\Config\Tools;

use DrupalMcp\Config\Adapter\DrushAdapter;
use DrupalMcp\Config\Adapter\AdapterException;
use DrupalMcp\Config\Support\Envelope;
use Mcp\Server\RequestContext;

class SummarizeDeploymentRisk {
    private DrushAdapter $adapter;

    public function __construct(DrushAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(?RequestContext $context = null): array {
        $this->adapter->setRequestContext($context);

        try {
            $driftTool = new DetectConfigDrift($this->adapter);
            $driftRes = $driftTool->execute();

            // Drift is the substance of this summary. Without it there is no risk
            // assessment to report, and returning ok:true with an unknown drift count
            // would hand a deploy gate a green light it has not earned.
            if (!$driftRes['ok']) {
                $err = $driftRes['errors'][0] ?? [];

                return Envelope::error(
                    $err['code'] ?? 'UNEXPECTED_ERROR',
                    'Deployment risk cannot be assessed: drift detection failed. ' . ($err['message'] ?? 'no detail reported'),
                    'Do not treat this as a clean deployment — resolve the failure and re-run',
                    ['tool' => 'summarize_deployment_risk']
                );
            }

            $splitTool = new InspectConfigSplitState($this->adapter);
            $splitRes = $splitTool->execute();

            $driftItems = $driftRes['data'];
            // Split state is supplementary; losing it degrades the answer, not voids it.
            $splits = $splitRes['ok'] ? $splitRes['data'] : [];
            $degraded = !$splitRes['ok'] || !empty($driftRes['meta']['degraded']);

            $riskItems = [];
            $blockers = [];
            $checks = ['Check if all config is exported to sync storage.'];

            if (!$splitRes['ok']) {
                $blockers[] = 'Config split state unavailable: ' . ($splitRes['errors'][0]['message'] ?? 'unknown error');
            }

            $driftCount = $driftRes['counts']['total'] ?? count($driftItems);
            foreach ($driftItems as $item) {
                if (isset($item['name'])) {
                    if (strpos($item['name'], 'field.storage') !== false || strpos($item['name'], 'core.extension') !== false) {
                        $riskItems[] = $item['name'];
                    }
                }
            }

            // Check active splits
            $activeSplits = [];
            foreach ($splits as $s) {
                if (!empty($s['status'])) {
                    $activeSplits[] = $s['name'];
                }
            }
            
            if (!empty($activeSplits)) {
                $checks[] = 'Verify split-specific config for: ' . implode(', ', $activeSplits);
            }
            
            $summary = "Found " . $driftCount . " items drifting.";
            if (!empty($blockers)) {
                $summary = "PARTIAL: " . $driftCount . " items drifting, but " . $blockers[0];
            }

            $result = [
                'summary' => $summary,
                'highest_risk_items' => $riskItems,
                'blockers' => $blockers,
                'suggested_checks' => $checks
            ];

            $meta = ['tool' => 'summarize_deployment_risk'];
            if ($degraded) {
                $meta['degraded'] = true;
            }

            return Envelope::ok($summary, [$result], [], $meta);
        } catch (AdapterException $e) {
            return Envelope::error('DRUPAL_BOOTSTRAP_FAILED', $e->getMessage(), 'Do not treat this as a clean deployment — resolve the failure and re-run', [
                'tool' => 'summarize_deployment_risk'
            ]);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs for details', [
                'tool' => 'summarize_deployment_risk'
            ]);
        }
    }
}
