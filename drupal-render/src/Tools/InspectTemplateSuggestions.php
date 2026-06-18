<?php

namespace DrupalMcp\Render\Tools;

use DrupalMcp\Render\Adapter\DrushAdapter;
use DrupalMcp\Render\Adapter\AdapterException;
use DrupalMcp\Render\Support\Envelope;

class InspectTemplateSuggestions {
    private DrushAdapter $adapter;

    public function __construct(DrushAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(string $theme_hook): array {
        try {
            $php = <<<'PHP'
$theme_hook = $params['theme_hook'];
$suggestions = \Drupal::moduleHandler()->invokeAll('theme_suggestions_' . $theme_hook, [[]]);
\Drupal::moduleHandler()->alter('theme_suggestions_' . $theme_hook, $suggestions, []);
return [
    'theme_hook' => $theme_hook,
    'suggestions' => array_reverse($suggestions),
    'chosen_priority' => 'The last element in suggestions array usually wins in Drupal.',
];
PHP;

            $result = $this->adapter->evaluate($php, ['theme_hook' => $theme_hook]);
            $count = count($result['suggestions'] ?? []);

            return Envelope::ok(
                "Found $count suggestions for {$theme_hook}.",
                [$result],
                ['returned' => 1, 'total' => 1],
                ['tool' => 'inspect_template_suggestions']
            );
        } catch (AdapterException $e) {
            return Envelope::error('DRUPAL_BOOTSTRAP_FAILED', $e->getMessage(), 'Make sure your local site is running and bootstrapped', [
                'tool' => 'inspect_template_suggestions'
            ]);
        } catch (\Exception $e) {
            return Envelope::error('UNEXPECTED_ERROR', $e->getMessage(), 'Check server logs for details', [
                'tool' => 'inspect_template_suggestions'
            ]);
        }
    }
}
