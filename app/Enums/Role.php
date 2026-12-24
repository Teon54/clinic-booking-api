<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Doctor = 'doctor';
    case Receptionist = 'receptionist';
    case Patient = 'patient';

    public function isStaff(): bool
    {
        return $this !== self::Patient;
    }
}
