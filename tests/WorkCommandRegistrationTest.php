<?php

namespace Bhamner\RedisStreams\Tests;

use Bhamner\RedisStreams\RedisStreamsServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Orchestra\Testbench\TestCase;
use ReflectionProperty;

class WorkCommandRegistrationTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [RedisStreamsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $runningInConsole = new ReflectionProperty($app, 'isRunningInConsole');
        $runningInConsole->setValue($app, false);
    }

    public function test_the_work_command_is_registered_for_a_web_request(): void
    {
        $this->assertFalse($this->app->runningInConsole());

        $commands = $this->app->make(Kernel::class)->all();

        $this->assertArrayHasKey('redis-streams:work', $commands);
    }
}
