<?php

/*
| Public pricing (pricing page and FAQ). One place for the numbers shown to
| families; invoices are calculated from the subject fees and fee structures
| in the admin, so keep the two in step when prices change.
| Source: Sisi's pricing sheet, 2026-11-30.
*/

return [
    'currency' => 'RM',

    // Monthly packages: standard price, and the early-bird price for the first month.
    'packages' => [
        [
            'key' => 'primary',
            'name' => 'Primary',
            'levels' => 'Year 4–6',
            'standard' => 149,
            'early_bird' => 129,
            'subjects' => ['Bahasa Melayu', 'English', 'Mathematics', 'Science'],
        ],
        [
            'key' => 'lower_secondary',
            'name' => 'Lower Secondary',
            'levels' => 'Form 1–3',
            'standard' => 219,
            'early_bird' => 199,
            'subjects' => ['Bahasa Melayu', 'English', 'Mathematics', 'Science', 'History'],
        ],
        [
            'key' => 'upper_secondary',
            'name' => 'Upper Secondary',
            'levels' => 'Form 4–5',
            'standard' => 249,
            'early_bird' => 229,
            'subjects' => ['Bahasa Melayu', 'English', 'Mathematics', 'Science', 'History'],
        ],
    ],

    // Pay per subject, per month.
    'per_subject' => [
        ['name' => 'Primary', 'levels' => 'Year 4–6', 'price' => 49],
        ['name' => 'Lower Secondary', 'levels' => 'Form 1–3', 'price' => 69],
        ['name' => 'Upper Secondary', 'levels' => 'Form 4–5', 'price' => 79],
    ],

    'early_bird_discount' => 20,

    'promotions' => [
        ['icon' => 'gift', 'title' => 'Free Trial Class', 'text' => 'Your first 1-hour class is free.'],
        ['icon' => 'tag', 'title' => 'Early Bird', 'text' => 'RM20 off your first month only.'],
        ['icon' => 'clipboard', 'title' => 'Free Registration', 'text' => 'No registration fee when you sign up early.'],
        ['icon' => 'calendar', 'title' => 'From the Second Month', 'text' => 'The standard monthly price applies.'],
    ],
];
