<?php

namespace DrupalMcp\Testing\Tools;

use DrupalMcp\Testing\Adapter\TestingAdapter;
use DrupalMcp\Testing\Support\Envelope;
use Mcp\Server\RequestContext;

class ScaffoldTestFixtures {
    public function __construct(private readonly TestingAdapter $adapter) {
    }

    public function execute(
        string $requirement_id,
        int $revision,
        string $entity_type,
        string $bundle,
        array $content_evidence,
        array $values = [],
        array $actor_evidence = [],
        ?RequestContext $context = null
    ): array {
        $this->adapter->setRequestContext($context);
        try {
            if (!preg_match('/^[A-Z][A-Z0-9]+-\d+-(?:AC|FR)-\d+$/', $requirement_id) || $revision < 1) {
                throw new \InvalidArgumentException('A valid ledger requirement_id and revision are required.');
            }
            foreach ([$entity_type, $bundle] as $machineName) {
                if (!preg_match('/^[a-z][a-z0-9_]*$/', $machineName)) {
                    throw new \InvalidArgumentException('entity_type and bundle must be machine names.');
                }
            }

            $requiredFields = [];
            $allowedValues = [];
            $unresolved = [];
            foreach ((array) ($content_evidence['fields'] ?? []) as $fieldName => $definition) {
                if (!is_array($definition)) {
                    continue;
                }
                if (($definition['required'] ?? false) === true) {
                    $requiredFields[] = $fieldName;
                    if (!array_key_exists($fieldName, $values)
                        && !array_key_exists('default_value', $definition)
                    ) {
                        $unresolved[] = [
                            'field' => $fieldName,
                            'reason' => 'Required field has no supplied or evidenced default value.',
                        ];
                    }
                }
                if (isset($definition['allowed_values'])) {
                    $allowedValues[$fieldName] = $definition['allowed_values'];
                }
            }

            $fixtureValues = ['type' => $bundle];
            foreach ($values as $field => $value) {
                if (!is_string($field) || !preg_match('/^[a-z][a-z0-9_]*$/', $field)) {
                    throw new \InvalidArgumentException('Fixture field names must be machine names.');
                }
                if (isset($allowedValues[$field]) && is_scalar($value)
                    && !array_key_exists((string) $value, (array) $allowedValues[$field])
                    && !in_array($value, (array) $allowedValues[$field], true)
                ) {
                    $unresolved[] = [
                        'field' => $field,
                        'reason' => 'Value is not present in the evidenced allowed-values set.',
                    ];
                }
                $fixtureValues[$field] = $value;
            }

            foreach ((array) ($content_evidence['fields'] ?? []) as $field => $definition) {
                if (!array_key_exists($field, $fixtureValues) && is_array($definition)
                    && array_key_exists('default_value', $definition)
                ) {
                    $fixtureValues[$field] = $definition['default_value'];
                }
            }

            $entityClass = (string) ($content_evidence['entity_class'] ?? '\\Drupal\\node\\Entity\\Node');
            if (!preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_\\\\]+$/', $entityClass)) {
                $unresolved[] = ['entity_class' => $entityClass, 'reason' => 'Entity class evidence is invalid.'];
                $entityClass = '\\Drupal\\node\\Entity\\Node';
            }

            $entityCode = "\$entity = $entityClass::create(" . var_export($fixtureValues, true) . ");\n"
                . "\$entity->save();\n";
            $accountCode = $this->accountFixture($actor_evidence, $unresolved);

            return Envelope::ok(
                'Fixture proposal generated without creating live content.',
                [[
                    'requirement_id' => $requirement_id,
                    'revision' => $revision,
                    'entity_type' => $entity_type,
                    'bundle' => $bundle,
                    'required_fields' => $requiredFields,
                    'allowed_values' => $allowedValues,
                    'entity_fixture_code' => $entityCode,
                    'account_fixture_code' => $accountCode,
                    'translations' => $content_evidence['translations'] ?? null,
                    'revisions' => $content_evidence['revisions'] ?? null,
                    'moderation' => $content_evidence['moderation'] ?? null,
                    'references' => $content_evidence['references'] ?? [],
                    'unresolved_dependencies' => $unresolved,
                    'confidence' => $unresolved === [] ? 'high' : 'low',
                    'requires_human_review' => $unresolved !== [],
                    'live_content_created' => false,
                ]],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'scaffold_test_fixtures', 'execution' => 'none'],
                $unresolved === [] ? [] : ['Fixture evidence is incomplete or contains unresolved dependencies.']
            );
        } catch (\InvalidArgumentException $e) {
            return Envelope::error(
                'INVALID_FIXTURE_REQUEST',
                $e->getMessage(),
                'Pass ledger identity and drupal-content evidence for the entity and actor.',
                ['tool' => 'scaffold_test_fixtures']
            );
        } catch (\Throwable $e) {
            return Envelope::error(
                'FIXTURE_SCAFFOLD_FAILED',
                $e->getMessage(),
                'Review content evidence and fixture values.',
                ['tool' => 'scaffold_test_fixtures']
            );
        }
    }

    private function accountFixture(array $evidence, array &$unresolved): ?string {
        if ($evidence === []) {
            return null;
        }
        $roles = array_values(array_filter(
            (array) ($evidence['roles'] ?? []),
            static fn(mixed $role): bool => is_string($role) && preg_match('/^[a-z][a-z0-9_]*$/', $role)
        ));
        $permissions = array_values(array_filter(
            (array) ($evidence['permissions'] ?? []),
            'is_string'
        ));
        if (($evidence['required'] ?? false) === true && $roles === [] && $permissions === []) {
            $unresolved[] = ['actor' => true, 'reason' => 'Actor is required but roles and permissions are unresolved.'];
        }
        return "\$account = \$this->drupalCreateUser("
            . var_export($permissions, true)
            . ", NULL, FALSE, ['roles' => "
            . var_export($roles, true)
            . "]);\n";
    }
}
