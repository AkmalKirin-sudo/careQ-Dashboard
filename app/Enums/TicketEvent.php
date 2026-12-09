<?php

namespace App\Enums;

enum TicketEvent: string
{
    case DrawTicket = 'draw_ticket';
    case CheckIn = 'check_in';
    case CallToRoom = 'call_to_room';
    case FinishSession = 'finish_session';
    case CheckInTimeout = 'check_in_timeout';
    case NoShow = 'no_show';
}
