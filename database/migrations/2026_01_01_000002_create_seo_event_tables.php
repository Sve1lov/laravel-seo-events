<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE TABLE seo_events (
            seq bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            site_id bigint NOT NULL,
            event_id uuid NOT NULL,
            page_id bigint NOT NULL,
            occurred_at timestamptz NOT NULL,
            kind text NOT NULL CHECK (kind IN ('click', 'impression')),
            processed boolean NOT NULL DEFAULT false,
            UNIQUE (site_id, event_id)
        )");
        DB::statement('CREATE INDEX seo_pending_idx ON seo_events (seq) WHERE NOT processed');
        DB::statement('CREATE TABLE seo_page_days (
            site_id bigint NOT NULL,
            page_id bigint NOT NULL,
            day date NOT NULL,
            clicks bigint NOT NULL,
            impressions bigint NOT NULL,
            PRIMARY KEY (site_id, page_id, day)
        )');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE seo_page_days');
        DB::statement('DROP TABLE seo_events');
    }
};
