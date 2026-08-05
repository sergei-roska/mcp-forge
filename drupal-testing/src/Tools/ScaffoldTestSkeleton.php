<?php

namespace DrupalMcp\Testing\Tools;

use DrupalMcp\Testing\Adapter\AdapterException;
use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\Envelope;
use Mcp\Server\RequestContext;

class ScaffoldTestSkeleton {
    public function __construct(private readonly TestingAdapter $adapter) {
    }

    public function execute(
        string $requirement_id,
        int $revision,
        string $requirement_source,
        string $expected_behavior,
        string $test_level,
        string $module,
        ?string $actor = null,
        ?string $class_name = null,
        array $dependencies = [],
        bool $write = false,
        ?string $output_path = null,
        bool $overwrite = false,
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        try {
            $this->validateRequirement($requirement_id, $revision, $requirement_source, $expected_behavior);
            $level = strtolower($test_level);
            $allowed = ['unit', 'kernel', 'functional', 'functional_javascript', 'javascript'];
            if (!in_array($level, $allowed, true)) {
                throw new \InvalidArgumentException('Unsupported test_level.');
            }
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $module)) {
                throw new \InvalidArgumentException('module must be a Drupal machine name.');
            }

            $className = $class_name ?: $this->defaultClassName($requirement_id);
            if (!preg_match('/^[A-Z][A-Za-z0-9_]*Test$/', $className)) {
                throw new \InvalidArgumentException('class_name must be a valid PHP test class ending in Test.');
            }

            [$modules, $unresolved] = $this->resolveDependencies($dependencies);
            $content = $level === 'javascript'
                ? $this->javascriptSkeleton($requirement_id, $revision, $requirement_source, $expected_behavior, $actor)
                : $this->phpSkeleton(
                    $requirement_id,
                    $revision,
                    $requirement_source,
                    $expected_behavior,
                    $actor,
                    $level,
                    $module,
                    $className,
                    $modules
                );
            $suggestedPath = $output_path ?: $this->suggestedPath($module, $level, $className);
            $writtenPath = null;
            if ($write) {
                $writtenPath = $this->adapter->writeScaffold($suggestedPath, $content, $overwrite);
            }

            return Envelope::ok(
                $write ? 'Test skeleton was written explicitly.' : 'Test skeleton proposal generated without writing.',
                [[
                    'requirement_id' => $requirement_id,
                    'revision' => $revision,
                    'source' => $requirement_source,
                    'actor' => $actor,
                    'test_level' => $test_level,
                    'suggested_modules' => $modules,
                    'unresolved_dependencies' => $unresolved,
                    'confidence' => $unresolved === [] ? 'medium' : 'low',
                    'requires_human_review' => $unresolved !== [],
                    'proposed_content' => $content,
                    'suggested_path' => $suggestedPath,
                    'write_requested' => $write,
                    'written_path' => $writtenPath,
                ]],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'scaffold_test_skeleton', 'execution' => $write ? 'workspace_write' : 'none'],
                $unresolved === [] ? [] : ['Unresolved dependencies require human review before execution.']
            );
        } catch (AdapterException $e) {
            return Envelope::error(
                'ENV_NOT_READY',
                $e->getMessage(),
                'Check project root resolution.',
                ['tool' => 'scaffold_test_skeleton']
            );
        } catch (\InvalidArgumentException $e) {
            return Envelope::error(
                'INVALID_SCAFFOLD_REQUEST',
                $e->getMessage(),
                'Provide ledger-backed requirement fields and a supported test level.',
                ['tool' => 'scaffold_test_skeleton']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'SCAFFOLD_FAILED',
                $e->getMessage(),
                'Review the requested output path and filesystem permissions.',
                ['tool' => 'scaffold_test_skeleton']
            );
        }
    }

    private function validateRequirement(string $id, int $revision, string $source, string $behavior): void {
        if (!preg_match('/^[A-Z][A-Z0-9]+-\d+-(?:AC|FR)-\d+$/', $id)) {
            throw new \InvalidArgumentException('requirement_id must use a ticket-scoped AC/FR identifier.');
        }
        if ($revision < 1 || trim($source) === '' || trim($behavior) === '') {
            throw new \InvalidArgumentException('revision, requirement_source, and expected_behavior are required.');
        }
    }

    private function defaultClassName(string $requirementId): string {
        $parts = preg_split('/[^A-Za-z0-9]+/', strtolower($requirementId)) ?: [];
        return implode('', array_map('ucfirst', $parts)) . 'Test';
    }

    private function resolveDependencies(array $dependencies): array {
        $modules = [];
        $unresolved = [];
        foreach ($dependencies as $dependency) {
            if (is_string($dependency) && preg_match('/^[a-z][a-z0-9_]*$/', $dependency)) {
                $modules[] = $dependency;
                continue;
            }
            if (is_array($dependency)
                && ($dependency['resolved'] ?? false) === true
                && isset($dependency['module'])
                && is_string($dependency['module'])
                && preg_match('/^[a-z][a-z0-9_]*$/', $dependency['module'])
            ) {
                $modules[] = $dependency['module'];
                continue;
            }
            $unresolved[] = $dependency;
        }
        return [array_values(array_unique($modules)), $unresolved];
    }

    private function phpSkeleton(
        string $id,
        int $revision,
        string $source,
        string $behavior,
        ?string $actor,
        string $level,
        string $module,
        string $className,
        array $modules
    ): string {
        $mapping = [
            'unit' => ['namespace' => "Drupal\\Tests\\$module\\Unit", 'base' => 'PHPUnit\\Framework\\TestCase', 'short' => 'TestCase'],
            'kernel' => ['namespace' => "Drupal\\Tests\\$module\\Kernel", 'base' => 'Drupal\\KernelTests\\KernelTestBase', 'short' => 'KernelTestBase'],
            'functional' => ['namespace' => "Drupal\\Tests\\$module\\Functional", 'base' => 'Drupal\\Tests\\BrowserTestBase', 'short' => 'BrowserTestBase'],
            'functional_javascript' => ['namespace' => "Drupal\\Tests\\$module\\FunctionalJavascript", 'base' => 'Drupal\\FunctionalJavascriptTests\\WebDriverTestBase', 'short' => 'WebDriverTestBase'],
        ];
        $definition = $mapping[$level];
        $safeBehavior = str_replace(['*/', "\n"], ['* /', ' '], trim($behavior));
        $safeSource = str_replace(['*/', "\n"], ['* /', ' '], trim($source));
        $safeActor = str_replace(['*/', "\n"], ['* /', ' '], trim((string) $actor));
        $moduleProperty = '';
        if ($level !== 'unit') {
            $allModules = array_values(array_unique(array_merge([$module], $modules)));
            $moduleProperty = "\n    protected static \$modules = " . var_export($allModules, true) . ";\n";
        }

        return "<?php\n\n"
            . "namespace {$definition['namespace']};\n\n"
            . "use {$definition['base']};\n\n"
            . "/**\n"
            . " * Verifies $id revision $revision.\n"
            . " *\n"
            . " * Source: $safeSource\n"
            . ($safeActor !== '' ? " * Actor: $safeActor\n" : '')
            . " * Expected: $safeBehavior\n"
            . " *\n"
            . " * @group $module\n"
            . " */\n"
            . "class $className extends {$definition['short']} {"
            . $moduleProperty
            . "\n    /**\n"
            . "     * Verifies the ledger-backed expected behavior.\n"
            . "     */\n"
            . "    public function testExpectedBehavior(): void {\n"
            . "        \$this->markTestIncomplete('Implement assertions for $id revision $revision.');\n"
            . "    }\n"
            . "}\n";
    }

    private function javascriptSkeleton(
        string $id,
        int $revision,
        string $source,
        string $behavior,
        ?string $actor
    ): string {
        $description = json_encode("$id revision $revision: $behavior", JSON_UNESCAPED_SLASHES);
        $sourceLine = str_replace(["\n", '*/'], [' ', '* /'], $source);
        $actorLine = str_replace(["\n", '*/'], [' ', '* /'], (string) $actor);
        return "/**\n"
            . " * Source: $sourceLine\n"
            . ($actorLine !== '' ? " * Actor: $actorLine\n" : '')
            . " */\n"
            . "describe($description, () => {\n"
            . "  test.todo('implement the ledger-backed assertion');\n"
            . "});\n";
    }

    private function suggestedPath(string $module, string $level, string $className): string {
        if ($level === 'javascript') {
            return "web/modules/custom/$module/tests/js/" . preg_replace('/Test$/', '.test.js', $className);
        }
        $directory = match ($level) {
            'functional_javascript' => 'FunctionalJavascript',
            default => ucfirst($level),
        };
        return "web/modules/custom/$module/tests/src/$directory/$className.php";
    }
}
