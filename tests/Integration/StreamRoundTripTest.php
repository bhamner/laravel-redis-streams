<?php

namespace Bhamner\RedisStreams\Tests\Integration;

use Bhamner\RedisStreams\Consumer;
use Bhamner\RedisStreams\Entry;
use Bhamner\RedisStreams\RedisStreamsServiceProvider;
use Bhamner\RedisStreams\Stream;
use Illuminate\Support\Facades\Redis;
use Orchestra\Testbench\TestCase;
use RuntimeException;

class StreamRoundTripTest extends TestCase
{
    private string $stream = '';

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->redisHost() === null) {
            $this->markTestSkipped('REDIS_HOST is not set.');
        }

        $client = getenv('REDIS_CLIENT') ?: 'phpredis';

        if ($client === 'phpredis' && ! extension_loaded('redis')) {
            $this->markTestSkipped('The PhpRedis extension is not loaded.');
        }

        if ($client === 'predis' && ! class_exists(\Predis\Client::class)) {
            $this->markTestSkipped('Predis is not installed.');
        }

        $this->stream = 'orders-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if ($this->stream !== '' && $this->redisHost() !== null) {
            Redis::connection()->del($this->stream, $this->stream.':dead');
        }

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [RedisStreamsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.redis.client', getenv('REDIS_CLIENT') ?: 'phpredis');
        $app['config']->set('database.redis.options.prefix', '');
        $app['config']->set('database.redis.default', [
            'url' => null,
            'host' => $this->redisHost() ?? '127.0.0.1',
            'username' => null,
            'password' => getenv('REDIS_PASSWORD') ?: null,
            'port' => (int) (getenv('REDIS_PORT') ?: 6379),
            'database' => 15,
            'prefix' => '',
        ]);
    }

    public function test_a_handled_entry_is_acknowledged(): void
    {
        $this->openGroup();
        Stream::on($this->stream)->add(['type' => 'order.placed', 'order_id' => '123']);

        $worker = new RoundTripConsumer($this->stream);
        $processed = $worker->once();

        $this->assertSame(1, $processed);
        $this->assertSame(['123'], $worker->handled);
        $this->assertSame(0, Stream::on($this->stream)->group('billing')->summary()->count);
    }

    public function test_a_failed_entry_stays_pending_until_it_is_claimed(): void
    {
        $this->openGroup();
        Stream::on($this->stream)->add(['type' => 'order.placed', 'order_id' => '9']);

        $worker = new RoundTripConsumer($this->stream);
        $worker->fail = true;
        $worker->once();

        $pending = Stream::on($this->stream)->group('billing')->pending();

        $this->assertCount(1, $pending);
        $this->assertSame('9', Stream::on($this->stream)->whereId($pending->first()->id)->first()?->get('order_id'));

        $claimed = Stream::on($this->stream)->group('billing')->consumer('worker-2')->claimIdle(0);

        $this->assertCount(1, $claimed);
        $this->assertSame('9', $claimed->first()->get('order_id'));
    }

    public function test_exhausted_deliveries_are_copied_to_the_dead_letter_stream(): void
    {
        $this->openGroup();
        $entry = Stream::on($this->stream)->add(['type' => 'order.placed', 'order_id' => '9']);

        $worker = new RoundTripConsumer($this->stream, maxDeliveries: 1);
        $worker->fail = true;
        $worker->once();

        $dead = Stream::on($this->stream.':dead')->get();

        $this->assertCount(1, $dead);
        $this->assertSame($entry->id, $dead->first()->get('dead_id'));
        $this->assertSame('billing down', $dead->first()->get('dead_error'));
        $this->assertSame(0, Stream::on($this->stream)->group('billing')->summary()->count);
    }

    public function test_a_blocking_read_with_no_entries_returns_empty(): void
    {
        $entries = $this->openGroup()->read(count: 1, block: 50);

        $this->assertCount(0, $entries);
    }

    private function openGroup(): \Bhamner\RedisStreams\Group
    {
        return Stream::on($this->stream)->group('billing')->consumer('worker-1')->ensure('$');
    }

    private function redisHost(): ?string
    {
        $host = getenv('REDIS_HOST');

        if (! is_string($host) || $host === '') {
            return null;
        }

        return $host;
    }
}

class RoundTripConsumer extends Consumer
{
    protected string $stream;

    protected string $group = 'billing';

    protected ?string $consumer = 'worker-1';

    protected ?int $count = 10;

    protected ?int $block = 50;

    protected ?int $claimAfter = 0;

    protected ?int $maxDeliveries = 5;

    /** @var list<string> */
    public array $handled = [];

    public bool $fail = false;

    public function __construct(string $stream, int $maxDeliveries = 5)
    {
        $this->stream = $stream;
        $this->maxDeliveries = $maxDeliveries;
    }

    public function handle(Entry $entry): void
    {
        if ($this->fail) {
            throw new RuntimeException('billing down');
        }

        $this->handled[] = (string) $entry->get('order_id');
    }
}
