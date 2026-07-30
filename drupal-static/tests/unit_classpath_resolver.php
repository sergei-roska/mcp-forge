<?php

require_once __DIR__ . '/../vendor/autoload.php';

use DrupalMcp\Static\Support\ClassPathResolver;

$failed = 0;

function assertTrue(bool $cond, string $msg): void {
    global $failed;
    if (!$cond) {
        echo "[FAIL] $msg\n";
        $failed++;
    } else {
        echo "[PASS] $msg\n";
    }
}

$suffix = ClassPathResolver::psr4PathSuffix('Drupal\\id_psp_salesforce_integration\\Form\\SettingsForm');
assertTrue(
    $suffix === '/id_psp_salesforce_integration/src/Form/SettingsForm.php',
    'psr4PathSuffix for Salesforce SettingsForm'
);

$symbols = [
    [
        'name' => 'SettingsForm',
        'fqcn' => 'Drupal\\other_module\\Form\\SettingsForm',
        'type' => 'form',
        'file' => '/modules/contrib/other_module/src/Form/SettingsForm.php',
    ],
    [
        'name' => 'SettingsForm',
        'fqcn' => 'Drupal\\id_psp_salesforce_integration\\Form\\SettingsForm',
        'type' => 'form',
        'file' => '/modules/custom/id_psp_salesforce_integration/src/Form/SettingsForm.php',
    ],
];

$resolved = ClassPathResolver::resolve(
    'Drupal\\id_psp_salesforce_integration\\Form\\SettingsForm',
    $symbols,
    ['form']
);

assertTrue($resolved['ambiguous'] === false, 'exact FQCN is not ambiguous');
assertTrue(
    $resolved['file_path'] === '/modules/custom/id_psp_salesforce_integration/src/Form/SettingsForm.php',
    'exact FQCN picks salesforce module file'
);
assertTrue(($resolved['confidence'] ?? 0) >= 0.95, 'exact FQCN confidence is high');

// Ambiguous: only short-name evidence for both files (no FQCN / wrong namespace symbols).
$ambiguousSymbols = [
    [
        'name' => 'SettingsForm',
        'fqcn' => '',
        'type' => 'form',
        'file' => '/modules/contrib/other_module/src/Form/SettingsForm.php',
    ],
    [
        'name' => 'SettingsForm',
        'fqcn' => '',
        'type' => 'form',
        'file' => '/modules/custom/id_psp_salesforce_integration/src/Form/SettingsForm.php',
    ],
];

// Without FQCN on symbols, PSR-4 path still matches the correct suffix.
$resolvedPsr4 = ClassPathResolver::resolve(
    'Drupal\\id_psp_salesforce_integration\\Form\\SettingsForm',
    $ambiguousSymbols,
    ['form']
);
assertTrue($resolvedPsr4['ambiguous'] === false, 'PSR-4 path match is not ambiguous');
assertTrue(
    $resolvedPsr4['file_path'] === '/modules/custom/id_psp_salesforce_integration/src/Form/SettingsForm.php',
    'PSR-4 path picks salesforce module file'
);

// Pure short-name collision with no PSR-4 path match possible (non-Drupal namespace).
$shortOnly = ClassPathResolver::resolve(
    'Acme\\Shared\\SettingsForm',
    $ambiguousSymbols,
    ['form']
);
assertTrue($shortOnly['ambiguous'] === true, 'short-name-only collision is ambiguous');
assertTrue($shortOnly['file_path'] === null, 'short-name-only collision does not guess file_path');
assertTrue(count($shortOnly['candidates']) === 2, 'short-name-only collision returns both candidates');

echo "\nFailed: $failed\n";
exit($failed > 0 ? 1 : 0);
