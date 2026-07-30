<?php

namespace DrupalMcp\Config\Tools;

use DrupalMcp\Config\Adapter\DrushAdapter;
use DrupalMcp\Config\Adapter\AdapterException;
use DrupalMcp\Config\Support\Envelope;
use Mcp\Attribute\Schema;
use Mcp\Server\RequestContext;

class AnalyzeConfigImpact {
    private DrushAdapter $adapter;

    public function __construct(DrushAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Name of the configuration object to analyze.")]
        string $config_name,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);

        try {
            // Both sub-tools return envelopes rather than throwing, so their failures
            // have to be propagated explicitly — otherwise an unreachable Drupal
            // produces a confident-looking risk assessment built on empty data.
            $diffTool = new DiffActiveVsSync($this->adapter);
            $diffRes = $diffTool->execute($config_name);
            if (!$diffRes['ok']) {
                return $this->propagate($diffRes, 'diff_active_vs_sync', $config_name);
            }
            $diffData = !empty($diffRes['data']) ? $diffRes['data'][0] : [];

            $depsTool = new TraceConfigDependencies($this->adapter);
            $depsRes = $depsTool->execute($config_name, 1, 'required_by');
            if (!$depsRes['ok']) {
                return $this->propagate($depsRes, 'trace_config_dependencies', $config_name);
            }
            $depsData = !empty($depsRes['data']) ? $depsRes['data'][0] : [];

            $degraded = !empty($diffRes['meta']['degraded']) || !empty($depsRes['meta']['degraded']);

            $status = $diffData['status'] ?? 'unknown';
            $riskLevel = $diffData['risk_level'] ?? 'medium';
            $dependents = $depsData['required_by'] ?? [];
            
            $touchedDomains = [];
            if (str_starts_with($config_name, 'field.')) {
                $touchedDomains[] = 'data_schema';
            }
            if (str_starts_with($config_name, 'views.view.')) {
                $touchedDomains[] = 'ui_display';
            }
            if (str_starts_with($config_name, 'core.extension')) {
                $touchedDomains[] = 'module_lifecycle';
            }
            
            $followups = [];
            if ($riskLevel === 'high') {
                $followups[] = 'Manual database backup verification recommended';
            }
            if (count($dependents) > 0) {
                $followups[] = 'Verify dependent objects: ' . implode(', ', array_slice($dependents, 0, 3)) . '...';
            }
            
            $result = [
                'target' => $config_name,
                'impact_summary' => "Deployment of " . $config_name . " is " . $status . ". It has " . count($dependents) . " dependents.",
                'touched_domains' => $touchedDomains,
                'risk_level' => $riskLevel,
                'required_followups' => $followups
            ];
            
            $meta = ['tool' => 'analyze_config_impact'];
            if ($degraded) {
                $meta['degraded'] = true;
            }

            return Envelope::ok("Impact analysis for " . $config_name . ". Risk: " . $riskLevel . ".", [$result], [], $meta);
        } catch (AdapterException $e) {
            return Envelope::error('DRUPAL_BOOTSTRAP_FAILED', $e->getMessage(), 'Make sure your local site is running and bootstrapped', [
                'tool' => 'analyze_config_impact'
            ]);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs for details', [
                'tool' => 'analyze_config_impact'
            ]);
        }
    }

    /**
     * Re-emit a failed sub-tool envelope under this tool's name, preserving its code.
     */
    private function propagate(array $subResult, string $subTool, string $configName): array {
        $err = $subResult['errors'][0] ?? [];

        return Envelope::error(
            $err['code'] ?? 'UNEXPECTED_ERROR',
            'Impact analysis for ' . $configName . ' aborted: ' . $subTool . ' failed. ' . ($err['message'] ?? 'no detail reported'),
            $err['hint'] ?? 'Make sure your local site is running and bootstrapped',
            ['tool' => 'analyze_config_impact']
        );
    }
}
