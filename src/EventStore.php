<?php

declare(strict_types=1);

namespace Sve1lov\SeoEvents;

use Illuminate\Database\Connection;
use InvalidArgumentException;

final class EventStore
{
    public function __construct(private readonly Connection $db) {}

    public function record(int $siteId, SearchEvent ...$events): int
    {
        if ($siteId < 1 || count($events) > 1000) {
            throw new InvalidArgumentException('Use a positive site ID and at most 1000 events.');
        }

        $rows = [];
        foreach ($events as $event) {
            $id = strtolower($event->id);
            $rows[$id] ??= [
                'site_id' => $siteId,
                'event_id' => $id,
                'page_id' => $event->pageId,
                'kind' => $event->kind->value,
                'occurred_at' => $event->occurredAt->format('Y-m-d H:i:s.uP'),
            ];
        }
        ksort($rows, SORT_STRING);

        return $this->db->table('seo_events')->insertOrIgnore(array_values($rows));
    }

    public function rollup(int $limit = 1000): int
    {
        if ($limit < 1 || $limit > 10000) {
            throw new InvalidArgumentException('Batch size must be between 1 and 10000.');
        }

        $row = $this->db->selectOne(<<<'SQL'
            WITH picked AS (
                SELECT seq FROM seo_events WHERE NOT processed
                ORDER BY seq LIMIT ? FOR UPDATE SKIP LOCKED
            ), marked AS (
                UPDATE seo_events e SET processed = true
                FROM picked WHERE e.seq = picked.seq
                RETURNING e.site_id, e.page_id, (e.occurred_at AT TIME ZONE 'UTC')::date AS day, e.kind
            ), totals AS (
                INSERT INTO seo_page_days (site_id, page_id, day, clicks, impressions)
                SELECT site_id, page_id, day,
                       count(*) FILTER (WHERE kind = 'click'),
                       count(*) FILTER (WHERE kind = 'impression')
                FROM marked GROUP BY site_id, page_id, day ORDER BY site_id, page_id, day
                ON CONFLICT (site_id, page_id, day) DO UPDATE
                SET clicks = seo_page_days.clicks + excluded.clicks,
                    impressions = seo_page_days.impressions + excluded.impressions
                RETURNING 1
            )
            SELECT count(*) AS processed FROM marked
            SQL, [$limit], false);

        return (int) $row->processed;
    }
}
