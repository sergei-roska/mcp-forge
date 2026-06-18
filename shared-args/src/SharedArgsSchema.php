<?php

namespace DrupalMcp\SharedArgs;

class SharedArgsSchema {
    public static function merge(array $toolSpecific): array {
        return array_merge(self::base(), $toolSpecific);
    }

    private static function base(): array {
        return [
            'limit'           => ['type' => 'integer', 'default' => 50],
            'offset'          => ['type' => 'integer'],
            'sort'            => ['type' => 'string'],
            'sort_direction'  => ['type' => 'string', 'enum' => ['ASC', 'DESC'], 'default' => 'ASC'],
            'query'           => ['type' => 'string'],
            'verbosity'       => ['type' => 'string', 'enum' => ['minimal','normal','diagnostic','raw'], 'default' => 'minimal'],
            'summary_only'    => ['type' => 'boolean', 'default' => false],
            'exclude_noise'   => ['type' => 'boolean', 'default' => true],
            'max_chars'       => ['type' => 'integer', 'default' => 10000],
        ];
    }
}
