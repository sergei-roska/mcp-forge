<?php

namespace DrupalMcp\Static\Tools;

use DrupalMcp\Static\Adapter\FileAdapter;
use DrupalMcp\Static\Adapter\AdapterException;
use DrupalMcp\Static\Support\Envelope;
use Mcp\Attribute\Schema;

class FindServiceDefinitions {
    private FileAdapter $adapter;

    public function __construct(FileAdapter $adapter) {
        $this->adapter = $adapter;
    }

    public function execute(
        #[Schema(description: "Exact service ID to search for")]
        ?string $service_id = null,
        #[Schema(description: "Class name substring to filter results")]
        ?string $class_name = null
    ): array {
        try {
            $files = $this->adapter->findFiles('/', '*.services.yml');
            
            $results = [];
            foreach ($files as $file) {
                $path = $file->getRealPath();
                $relativePath = str_replace($this->adapter->getProjectRoot(), '', $path);
                $module = basename($path, '.services.yml');
                
                try {
                    $yml = $this->adapter->parseYaml($path);
                    if (isset($yml['services']) && is_array($yml['services'])) {
                        foreach ($yml['services'] as $id => $def) {
                            if ($id === '_defaults' || !is_array($def)) {
                                continue;
                            }
                            
                            $class = $def['class'] ?? '';
                            $tags = [];
                            if (isset($def['tags']) && is_array($def['tags'])) {
                                foreach ($def['tags'] as $tag) {
                                    if (is_array($tag) && isset($tag['name'])) {
                                        $tags[] = $tag['name'];
                                    } elseif (is_string($tag)) {
                                        $tags[] = $tag;
                                    }
                                }
                            }
                            
                            if ($service_id && $id !== $service_id) {
                                continue;
                            }
                            
                            if ($class_name && (empty($class) || stripos($class, $class_name) === false)) {
                                continue;
                            }
                            
                            $results[] = [
                                'service_id' => $id,
                                'class' => $class,
                                'file_path' => $relativePath,
                                'tags' => $tags,
                                'module' => $module,
                                'confidence' => 1.0,
                            ];
                        }
                    }
                } catch (\Exception $e) {
                    // Skip unparseable
                }
            }
            
            return Envelope::ok("Found " . count($results) . " service definitions.", $results, [], [
                'tool' => 'find_service_definitions'
            ]);
        } catch (AdapterException $e) {
            return Envelope::error('ENV_NOT_READY', $e->getMessage(), 'Check PROJECT_ROOT', [
                'tool' => 'find_service_definitions'
            ]);
        }
    }
}
