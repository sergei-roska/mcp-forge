# Code Generation & CLI Bridge Specification

This document details the code generation workflows, Drush/Drupal Code Generator integration, automated test scaffolding, and plugin attribute generators designed for the **Drupal MCP Forge** ecosystem.

---

## 1. Core Code Generation Workflows

### 1.1 Drush & Drupal Code Generator Integration
* **Goal**: Safe programmatic wrapper for `drush generate` and Drupal Code Generator to scaffold boilerplate code without syntax errors.
* **Workflow**:
  1. **`drupal-ops`**: Validates available service definitions and module namespace registrations.
  2. **Scaffolding Execution**: Executes non-interactive code generation for Controllers, Services, Custom Form classes, and Event Subscribers with proper PSR-4 namespaces, dependency injection parameters, and module dependencies.
  3. **`drupal-static`**: Immediately inspects generated files to verify namespace correctness and PHP 8 syntax compliance.

### 1.2 Automated PHPUnit Test Generator
* **Goal**: Automated generation of PHPUnit Unit and Kernel test classes for custom services, form handlers, and controllers.
* **Workflow**:
  1. **`drupal-static`**: Analyzes the target class AST to extract constructor arguments, injected services, public methods, and return type declarations.
  2. **`drupal-ops`**: Resolves core service container definitions to generate appropriate service mocks (`$this->createMock()`) or kernel test module dependencies (`static::$modules`).
  3. **Test Generation**: Produces a clean `[ClassName]Test.php` file in `tests/src/Unit` or `tests/src/Kernel` containing test stubs for each public method, complete with data providers (`@dataProvider`).
  4. **Verification**: Executes the generated test via PHPUnit runner to confirm execution without fatal errors.

---

## 2. Additional Recommended Code Generators

### 2.1 Plugin & Attribute Scaffolder with Schema Contracts (`plugin-attribute-scaffolder`)
* **Why it's essential**: Modern Drupal (D10.2+) transitioned from Annotations to PHP 8.2+ Attributes (`#[Block]`, `#[Filter]`, `#[\Drupal\Core\Hook\Attribute\Hook]`). Developers frequently struggle with exact attribute parameters and often forget to create matching Drupal Config Schema files (`config/schema/[module].schema.yml`), leading to `SchemaIncompleteException` during testing.
* **Workflow**:
  1. **`drupal-static`**: Analyzes core/contrib plugin definitions and attribute classes to resolve mandatory attribute properties and interface requirements.
  2. **Dual Artifact Generation**:
     * Plugin PHP class with PHP 8.2+ Attribute metadata and dependency injection via `ContainerFactoryPluginInterface`.
     * Matching YAML config schema file (`config/schema/[module].schema.yml`) defining data types for plugin settings.
  3. **`drupal-config`**: Validates the generated YAML schema against active config definitions to guarantee zero schema validation errors.
