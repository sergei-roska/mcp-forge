<?php

namespace DrupalMcp\Testing\Tools;

use DrupalMcp\Testing\Adapter\AdapterException;
use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\Envelope;
use Mcp\Server\RequestContext;

class SelectTestsForChangeset {
    public function __construct(private readonly TestingAdapter $adapter) {
    }

    public function execute(
        array $changeset,
        array $reference_edges = [],
        bool $include_contrib = false,
        bool $module_fallback = true,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        try {
            if ($changeset === []) {
                throw new \InvalidArgumentException('changeset must contain at least one normalized change.');
            }

            $tests = $this->adapter->discoverTests($include_contrib, true);
            $changedModules = [];
            $changedIdentifiers = [];
            $affectedSurfaces = [];
            foreach ($changeset as $change) {
                if (!is_array($change)) {
                    throw new \InvalidArgumentException('Each changeset item must be an object.');
                }
                $path = (string) ($change['path'] ?? $change['file'] ?? '');
                if ($path === '') {
                    throw new \InvalidArgumentException('Each changeset item requires path or file.');
                }
                $module = (string) ($change['module'] ?? $this->moduleFromPath($path));
                $changedModules[$module] = true;
                $changedIdentifiers[] = $path;
                foreach ((array) ($change['symbols'] ?? []) as $symbol) {
                    if (is_string($symbol)) {
                        $changedIdentifiers[] = $symbol;
                    }
                }
                $surfaces = (array) ($change['surfaces'] ?? $change['surface'] ?? ['unknown']);
                foreach ($surfaces as $surface) {
                    if (is_string($surface) && $surface !== '') {
                        $affectedSurfaces[$surface] = true;
                    }
                }
            }

            $unsupportedReferences = [];
            foreach ($reference_edges as $edge) {
                if (!is_array($edge)) {
                    continue;
                }
                if (($edge['supported'] ?? true) === false || ($edge['dynamic'] ?? false) === true) {
                    $unsupportedReferences[] = $edge;
                    continue;
                }
                foreach (['source', 'target', 'source_symbol', 'target_symbol'] as $key) {
                    if (isset($edge[$key]) && is_string($edge[$key])) {
                        $changedIdentifiers[] = $edge[$key];
                    }
                }
            }

            $selected = [];
            $coveredModules = [];
            foreach ($tests as $test) {
                $reasons = [];
                $confidence = 'low';
                foreach ($test['source_associations'] as $association) {
                    foreach ($changedIdentifiers as $identifier) {
                        if ($association !== '' && (
                            str_contains($identifier, $association)
                            || str_contains($association, $identifier)
                        )) {
                            $reasons[] = "Explicit source association matched $association.";
                            $confidence = 'high';
                        }
                    }
                }

                if (isset($changedModules[$test['module']]) && $module_fallback) {
                    $reasons[] = 'Module-level fallback matched changed module ' . $test['module'] . '.';
                    if ($confidence === 'low') {
                        $confidence = 'medium';
                    }
                }

                if ($reasons === []) {
                    continue;
                }
                $test['selection_rationale'] = array_values(array_unique($reasons));
                $test['confidence'] = $confidence;
                $selected[$test['id']] = $test;
                $coveredModules[$test['module']] = true;
            }

            $noKnownTests = [];
            foreach (array_keys($changedModules) as $module) {
                if (!isset($coveredModules[$module])) {
                    $noKnownTests[] = [
                        'module' => $module,
                        'surfaces' => array_keys($affectedSurfaces),
                        'reason' => 'No explicit association or module-level test was discovered.',
                    ];
                }
            }

            $selected = array_values($selected);
            $estimatedSeconds = array_sum(array_map(
                static fn(array $test): int => (int) ($test['estimated_cost']['seconds'] ?? 0),
                $selected
            ));
            $warnings = [];
            if ($unsupportedReferences !== []) {
                $warnings[] = 'Unsupported or dynamic reference edges were excluded; selection is not complete.';
            }
            if ($noKnownTests !== []) {
                $warnings[] = 'One or more affected modules have no known tests.';
            }

            return Envelope::ok(
                'Selected ' . count($selected) . ' focused or fallback tests.',
                [[
                    'selected_tests' => $selected,
                    'module_fallback_enabled' => $module_fallback,
                    'estimated_cost' => [
                        'seconds' => $estimatedSeconds,
                        'relative' => $estimatedSeconds <= 20 ? 'low' : ($estimatedSeconds <= 120 ? 'medium' : 'high'),
                    ],
                    'affected_surfaces' => array_keys($affectedSurfaces),
                    'affected_surfaces_with_no_known_tests' => $noKnownTests,
                    'unsupported_dynamic_references' => $unsupportedReferences,
                    'completeness_claim' => false,
                ]],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'select_tests_for_changeset', 'execution' => 'filesystem'],
                $warnings
            );
        } catch (AdapterException $e) {
            return Envelope::error(
                'ENV_NOT_READY',
                $e->getMessage(),
                'Check project root resolution.',
                ['tool' => 'select_tests_for_changeset']
            );
        } catch (\InvalidArgumentException $e) {
            return Envelope::error(
                'INVALID_CHANGESET',
                $e->getMessage(),
                'Pass normalized changes containing path, module, surfaces, and symbols when known.',
                ['tool' => 'select_tests_for_changeset']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'TEST_SELECTION_FAILED',
                $e->getMessage(),
                'Inspect the changeset and reference edge payloads.',
                ['tool' => 'select_tests_for_changeset']
            );
        }
    }

    private function moduleFromPath(string $path): string {
        $path = str_replace('\\', '/', $path);
        if (preg_match('#/(?:modules|themes)/(?:custom|contrib)/([^/]+)/#', '/' . ltrim($path, '/'), $match)) {
            return $match[1];
        }
        return 'project';
    }
}
