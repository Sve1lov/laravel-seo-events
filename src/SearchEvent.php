<?php

declare(strict_types=1);

namespace Sve1lov\SeoEvents;

use DateTimeImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class SearchEvent
{
    public function __construct(
        public string $id,
        public int $pageId,
        public EventKind $kind,
        public DateTimeImmutable $occurredAt,
    ) {
        if (! Str::isUuid($id) || $pageId < 1) {
            throw new InvalidArgumentException('Expected an event UUID and a positive page ID.');
        }
    }
}
