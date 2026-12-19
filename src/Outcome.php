<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce;

/** Only an explicit fresh result can mark a registration positive or negative. */
enum Outcome: string
{
    case Absent = 'absent';
    case Malformed = 'malformed';
    case Unsupported = 'unsupported';
    case FormatOnly = 'local';
    case Registered = 'registered';
    case Negative = 'negative';
    case Review = 'review';
    case Unavailable = 'unavailable';
    case Configuration = 'configuration';
    case Simulation = 'test';
}
