<?php

declare(strict_types=1);

namespace Sve1lov\SeoEvents;

enum EventKind: string
{
    case Click = 'click';
    case Impression = 'impression';
}
