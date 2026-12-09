<?php

namespace App\Enums;

enum TicketState: string
{
    case Scheduled = 'scheduled';
    case Waiting = 'waiting';
    case Engaged = 'engaged';
    case Completed = 'completed';
    case Missed = 'missed';

    /**
     * Terminal states are immutable after being reached.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Missed], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled (Off-Site)',
            self::Waiting => 'Waiting (On-Site Ready)',
            self::Engaged => 'Engaged (In Consultation)',
            self::Completed => 'Completed',
            self::Missed => 'Missed',
        };
    }
}
