<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Organiser = 'organiser';
    case Attendee = 'attendee';

    /**
     * @return list<string>
     */
    public static function registerable(): array
    {
        return [
            self::Organiser->value,
            self::Attendee->value,
        ];
    }
}
