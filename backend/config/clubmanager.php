<?php

return [
    // NFR-18: minutes of inactivity before a sign-in token stops working.
    'session_idle_minutes' => (int) env('SESSION_IDLE_MINUTES', 30),

    // NFR-17: brute-force protection.
    'max_failed_logins' => 5,
    'lockout_minutes' => 15,

    'roles' => ['admin', 'coach', 'staff'],

    // FR-07: name used until the Admin enters the club's details.
    'default_club_name' => 'Sports Club',

    // NFR-16: minimum password length (letters and digits are also required).
    'password_min_length' => 8,

    // Modules a Staff account can be given access to (FR-04).
    // "staff" (Deliverable 05) opens the coaches and staff directory with contact details (FR-22).
    'staff_modules' => ['players', 'teams', 'matches', 'training', 'staff'],

    'attendance_statuses' => ['Present', 'Absent', 'Late', 'Excused'],

    'availability_statuses' => ['Available', 'Injured', 'Suspended', 'Unavailable'],

    'match_statuses' => ['Scheduled', 'Postponed', 'Cancelled', 'Completed'],
];
