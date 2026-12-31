<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Memory;

enum EventType: string
{
    case Action = 'action';
    case StateStart = 'state_start';
    case StateEnd = 'state_end';
}