<?php

declare(strict_types=1);

namespace Sve1lov\SeoEvents;

use Illuminate\Console\Command;

final class RollupCommand extends Command
{
    protected $signature = 'seo:rollup {--limit=1000 : Maximum events per batch} {--batches=1 : Maximum batches per run}';
    protected $description = 'Aggregate pending search events into daily page totals';

    public function handle(EventStore $events): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 10000],
        ]);
        $batches = filter_var($this->option('batches'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 1000],
        ]);
        if ($limit === false || $batches === false) {
            $this->error('Use a limit from 1 to 10000 and a batch count from 1 to 1000.');
            return self::INVALID;
        }

        $total = 0;
        for ($batch = 0; $batch < $batches; $batch++) {
            $count = $events->rollup($limit);
            $total += $count;
            if ($count < $limit) {
                break;
            }
        }

        $this->info('Processed: '.$total);
        return self::SUCCESS;
    }
}
