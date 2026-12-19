<?php

namespace App\Enums;

/**
 * The three roles of the platform. Super admin = platform owner (no agency); agency admin = runs an
 * agency and holds all permissions; agency employee = only the permissions the admin gave.
 */
enum Role: string
{
    case SuperAdmin = 'super_admin';
    case AgencyAdmin = 'agency_admin';
    case AgencyEmployee = 'agency_employee';
}
