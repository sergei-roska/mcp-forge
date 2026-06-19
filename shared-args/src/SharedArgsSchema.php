<?php

namespace DrupalMcp\SharedArgs;

class SharedArgsSchema {
    public static function merge(array $toolSpecific): array {
        return array_merge(self::base(), $toolSpecific);
    }

    private static function base(): array {
        return [
            'limit'           => ['type' => 'integer', 'default' => 50, 'description' => 'Max items per page.'],
            'offset'          => ['type' => 'integer', 'description' => 'Items to skip for pagination.'],
            'sort'            => ['type' => 'string', 'description' => 'Field name to sort by.'],
            'sort_direction'  => ['type' => 'string', 'enum' => ['ASC', 'DESC'], 'default' => 'ASC', 'description' => 'Sort order.'],
            'query'           => ['type' => 'string', 'description' => 'Substring filter on name/label fields.'],
            'verbosity'       => ['type' => 'string', 'enum' => ['minimal','normal','diagnostic','raw'], 'default' => 'minimal', 'description' => 'Response detail level.'],
            'summary_only'    => ['type' => 'boolean', 'default' => false, 'description' => 'Return count/metadata only; suppress item list.'],
            'exclude_noise'   => ['type' => 'boolean', 'default' => true, 'description' => 'Strip Drupal core boilerplate fields from output.'],
            'max_chars'       => ['type' => 'integer', 'default' => 10000, 'description' => 'Truncate output at this many characters.'],
        ];
    }
}
