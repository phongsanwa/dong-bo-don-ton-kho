<?php

namespace App\Channels;

enum EventType: string
{
    case New = 'new';
    case Cancelled = 'cancelled';
    case Returned = 'returned';
}
