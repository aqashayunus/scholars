<?php

/*
| Public contact details shown on the website (footer, FAQ, teacher profile)
| and used as defaults in emails. Source: Sisi, 2026-11-30.
*/

return [
    'name' => 'Olympian Scholars',
    'email' => 'admin@olympianscholars.com',
    'phone' => '03-8959 7999',
    'phone_tel' => '+60389597999',
    'address' => '56-60, Jalan Dagang SB 4/2, Taman Sungai Besi Indah, 43300 Seri Kembangan, Selangor',
    'since' => 2026,
    // Registered company (SSM), shown on formal documents such as the teacher
    // claim form. Left empty until Sisi confirms them; the form hides an
    // empty value.
    'legal_name' => env('COMPANY_LEGAL_NAME'),
    'registration_no' => env('COMPANY_REGISTRATION_NO'),
];
