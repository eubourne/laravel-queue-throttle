<?php

namespace EuBourne\LaravelQueueThrottle\Tests;

use EuBourne\LaravelQueueThrottle\Events\LimitExceeded;
use EuBourne\LaravelQueueThrottle\Jobs\TestJob;
use EuBourne\LaravelQueueThrottle\QueueServiceProvider;
use EuBourne\LaravelQueueThrottle\RateLimitedWorker;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;

final class QueueThrottleTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [QueueServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'cache.default' => 'array',
            'cache.limiter' => 'array',
            'database.default' => 'testing',
            'database.connections.testing' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'queue.default' => 'database',
            'queue.connections.database' => [
                'driver' => 'database',
                'connection' => 'testing',
                'table' => 'jobs',
                'queue' => 'default',
                'retry_after' => 90,
            ],
            'queue.throttle' => [
                'mail,notifications' => ['allows' => 1, 'every' => 60],
                'imports:exports' => ['allows' => 3, 'every' => 120],
            ],
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    public function testSingleJobWorkersShareQuotaAcrossQueuesAndResumeAfterItExpires(): void
    {
        $this->freezeTime();
        Event::fake([LimitExceeded::class]);

        self::assertInstanceOf(RateLimitedWorker::class, $this->app->make('queue.worker'));
        Queue::push(new TestJob('mail'), queue: 'mail');
        Queue::push(new TestJob('notifications'), queue: 'notifications');

        $this->artisan('queue:work', ['--queue' => 'mail', '--once' => true, '--sleep' => 0])->assertSuccessful();
        self::assertSame(0, Queue::size('mail'));

        $this->artisan('queue:work', ['--queue' => 'notifications', '--once' => true, '--sleep' => 0])->assertSuccessful();
        self::assertSame(1, Queue::size('notifications'));
        Event::assertDispatched(LimitExceeded::class, fn (LimitExceeded $event) =>
            $event->connection === 'database' && $event->queue === 'notifications' && $event->availableIn === 60
        );

        $this->travel(61)->seconds();
        $this->artisan('queue:work', ['--queue' => 'notifications', '--once' => true, '--sleep' => 0])->assertSuccessful();
        self::assertSame(0, Queue::size('notifications'));
    }

    public function testDaemonSkipsAThrottledQueueAndProcessesAnUnrestrictedQueue(): void
    {
        Queue::push(new TestJob('mail'), queue: 'mail');
        $this->artisan('queue:work', ['--queue' => 'mail', '--once' => true, '--sleep' => 0])->assertSuccessful();

        Queue::push(new TestJob('mail'), queue: 'mail');
        Queue::push(new TestJob('default'), queue: 'default');

        $this->artisan('queue:work', [
            '--queue' => 'mail,default',
            '--sleep' => 0,
            '--max-jobs' => 1,
            '--max-time' => 2,
        ])->assertSuccessful();

        self::assertSame(1, Queue::size('mail'));
        self::assertSame(0, Queue::size('default'));
    }

    public function testArtisanCanInspectCacheAndClearConfiguredLimits(): void
    {
        $manager = $this->app->make('queue.throttle');

        self::assertFalse($manager->isCached());
        self::assertSame('mail,notifications', $manager->getQueueConfiguration('notifications')->get('group'));
        self::assertSame('imports:exports', $manager->getQueueConfiguration('exports')->get('group'));
        self::assertNull($manager->getQueueConfiguration('default'));

        $this->artisan('queue:throttle')->expectsOutputToContain('3 jobs every 120 seconds')->assertSuccessful();
        $this->artisan('queue:cache')->assertSuccessful();
        self::assertTrue($manager->isCached());
        self::assertSame(3, $manager->getQueueConfiguration('imports')->get('allows'));

        $this->artisan('queue:clear-cache')->assertSuccessful();
        self::assertFalse($manager->isCached());
    }

    public function testFillCommandDispatchesJobsToTheRequestedQueue(): void
    {
        Queue::fake();

        $this->artisan('queue:fill', ['count' => 3, '--queue' => 'mail'])->assertSuccessful();
        Queue::assertPushed(TestJob::class, 3);
        Queue::assertPushedOn('mail', TestJob::class);
    }
}
