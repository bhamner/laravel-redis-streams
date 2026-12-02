<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Redis stream benchmark targets
    |--------------------------------------------------------------------------
    |
    | Each entry is one provider and one Redis client. A run writes its
    | report under benchmarks/results/{slug}/report.md. Secrets stay in
    | the environment. Remove the host before publishing a report.
    |
    */

    'targets' => [

        'local-predis' => [
            'provider' => 'Local Redis',
            'client' => 'predis',
            'host' => env('LOCAL_REDIS_HOST', '127.0.0.1'),
            'port' => (int) env('LOCAL_REDIS_PORT', 6379),
            'scheme' => 'tcp',
            'username' => env('LOCAL_REDIS_USERNAME'),
            'password' => env('LOCAL_REDIS_PASSWORD'),
            'url' => null,
        ],

        'local-phpredis' => [
            'provider' => 'Local Redis',
            'client' => 'phpredis',
            'host' => env('LOCAL_REDIS_HOST', '127.0.0.1'),
            'port' => (int) env('LOCAL_REDIS_PORT', 6379),
            'scheme' => 'tcp',
            'username' => env('LOCAL_REDIS_USERNAME'),
            'password' => env('LOCAL_REDIS_PASSWORD'),
            'url' => null,
        ],

        'upstash-predis' => [
            'provider' => 'Upstash',
            'client' => 'predis',
            'host' => env('UPSTASH_REDIS_HOST', env('REDIS_HOST')),
            'port' => (int) env('UPSTASH_REDIS_PORT', env('REDIS_PORT', 6379)),
            'scheme' => 'tls',
            'username' => env('UPSTASH_REDIS_USERNAME', env('REDIS_USERNAME')),
            'password' => env('UPSTASH_REDIS_PASSWORD', env('REDIS_PASSWORD')),
            'url' => env('UPSTASH_REDIS_URL', env('REDIS_URL')),
        ],

        'elasticache-predis' => [
            'provider' => 'ElastiCache',
            'client' => 'predis',
            'host' => env('ELASTICACHE_REDIS_HOST'),
            'port' => (int) env('ELASTICACHE_REDIS_PORT', 6379),
            'scheme' => env('ELASTICACHE_REDIS_SCHEME', 'tls'),
            'username' => env('ELASTICACHE_REDIS_USERNAME'),
            'password' => env('ELASTICACHE_REDIS_PASSWORD'),
            'url' => env('ELASTICACHE_REDIS_URL'),
        ],

        'elasticache-phpredis' => [
            'provider' => 'ElastiCache',
            'client' => 'phpredis',
            'host' => env('ELASTICACHE_REDIS_HOST'),
            'port' => (int) env('ELASTICACHE_REDIS_PORT', 6379),
            'scheme' => env('ELASTICACHE_REDIS_SCHEME', 'tls'),
            'username' => env('ELASTICACHE_REDIS_USERNAME'),
            'password' => env('ELASTICACHE_REDIS_PASSWORD'),
            'url' => env('ELASTICACHE_REDIS_URL'),
        ],

    ],

];
