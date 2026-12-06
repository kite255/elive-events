<?php

namespace Tests\Support;

final class MerchandiseTestDatabase
{
    public static function allows(array $config): bool
    {
        $host = $config['host'] ?? '';
        $port = (string) ($config['port'] ?? '');

        return ($config['database'] ?? '') === 'elive_merchandise_test'
            && empty($config['url'])
            && (($host === '127.0.0.1' && in_array($port, ['5433', '5435'], true))
                || ($host === 'postgres' && $port === '5432')
                || ($host === 'elive-revamp-test-postgres' && $port === '5432'));
    }

    public static function fromEnvironment(): array
    {
        return [
            'host' => getenv('DB_HOST'),
            'port' => getenv('DB_PORT'),
            'database' => getenv('DB_DATABASE'),
            'url' => getenv('DB_URL'),
        ];
    }
}
