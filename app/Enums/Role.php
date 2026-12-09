<?php

namespace App\Enums;

/** The three roles of the platform. */
enum Role: string
{
    case SuperAdmin = 'super_admin';
    case AgencyAdmin = 'agency_admin';
    case AgencyEmployee = 'agency_employee';
}
