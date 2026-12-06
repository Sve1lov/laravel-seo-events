<?php

declare(strict_types=1);

namespace Sve1lov\SeoEvents\Tests;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sve1lov\SeoEvents\EventKind;
use Sve1lov\SeoEvents\EventStore;
use Sve1lov\SeoEvents\SearchEvent;

final class EventStoreTest extends DatabaseTestCase
{
    private function event(EventKind $kind = EventKind::Click): SearchEvent
    {
        return new SearchEvent((string) Str::uuid(), 42, $kind, new DateTimeImmutable('2026-03-02T01:15:00+03:00'));
    }

    public function test_replays_late_events_and_site_isolation(): void
    {
        $store = app(EventStore::class);
        $click = $this->event();
        self::assertSame(0, $store->record(1));
        self::assertSame(1, $store->record(1, $click, $click));
        self::assertSame(1, $store->record(2, $click));
        self::assertSame(2, $store->rollup());
        self::assertSame(0, $store->record(1, $click));
        self::assertSame(1, $store->record(1, $this->event(EventKind::Impression)));
        $this->artisan('seo:rollup', ['--limit' => 1, '--batches' => 2])
            ->expectsOutput('Processed: 1')->assertSuccessful();
        $this->assertDatabaseHas('seo_page_days', ['site_id' => 1, 'day' => '2026-03-01', 'clicks' => 1, 'impressions' => 1]);
        $this->assertDatabaseHas('seo_page_days', ['site_id' => 2, 'day' => '2026-03-01', 'clicks' => 1, 'impressions' => 0]);
    }

    public function test_rollback_keeps_batch_available_for_retry(): void
    {
        $store = app(EventStore::class);
        $store->record(1, $this->event());
        DB::beginTransaction();
        try {
            self::assertSame(1, $store->rollup());
        } finally {
            DB::rollBack();
        }

        self::assertSame(0, DB::table('seo_page_days')->count());
        self::assertSame(1, $store->rollup());
        self::assertSame(0, $store->rollup());
    }

    public function test_ten_thousand_events_with_duplicate_delivery(): void
    {
        $store = app(EventStore::class);
        for ($batch = 0; $batch < 10; $batch++) {
            $events = [];
            for ($i = 0; $i < 1000; $i++) {
                $events[] = $this->event($i % 5 === 0 ? EventKind::Click : EventKind::Impression);
            }
            self::assertSame(1000, $store->record(1, ...$events));
            self::assertSame(0, $store->record(1, ...$events));
        }

        $this->artisan('seo:rollup', ['--limit' => 750, '--batches' => 20])
            ->expectsOutput('Processed: 10000')->assertSuccessful();
        self::assertSame(0, $store->rollup());
        $this->assertDatabaseHas('seo_page_days', ['site_id' => 1, 'page_id' => 42, 'clicks' => 2000, 'impressions' => 8000]);
    }

    public function test_parallel_workers_update_the_same_counter_once_per_event(): void
    {
        $store = app(EventStore::class);
        $store->record(1, $this->event(), $this->event(), $this->event());
        self::assertSame(1, $store->rollup(1));

        DB::beginTransaction();
        try {
            DB::table('seo_page_days')->lockForUpdate()->first();
            $first = $this->startWorker();
            $second = $this->startWorker();
            $this->waitForBlockedWorkers($first, $second);
        } finally {
            DB::rollBack();
        }

        foreach ([$first, $second] as $worker) {
            self::assertSame(0, $worker->wait(), $worker->getErrorOutput());
            self::assertSame('1', $worker->getOutput());
        }
        self::assertSame(0, $store->rollup());
        self::assertEquals(3, DB::table('seo_page_days')->value('clicks'));
    }
}
