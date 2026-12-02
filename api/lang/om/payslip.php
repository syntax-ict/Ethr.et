<?php

declare(strict_types=1);

return [
    // The payslip PDF (resources/views/payslip.blade.php), in the reader's language.
    'title' => 'Waraqaa mindaa :period',
    'voided' => 'HAQAME',
    'employee' => 'Hojjetaa',
    'code' => 'Koodii',
    'department' => 'Muummee',
    'position' => 'Gita hojii',
    'earnings' => 'Galiiwwan',
    'basic_salary' => 'Mindaa bu\'uuraa',
    'overtime' => 'Kaffaltii sa\'aatii dabalataa',
    'allowance' => 'Abbaltii',
    'gross' => 'Mindaa waliigalaa',
    'deductions' => 'Hir\'isoota',
    'income_tax' => 'Gibira galii',
    'employee_pension' => 'Soorama hojjetaa',
    'other_deductions' => 'Hir\'isoota biroo',
    'net' => 'Mindaa qulqulluu',
    'employer_pension' => 'Gumaacha soorama hojjechiisaa',
    'currency' => 'Birrii',
    'generated' => 'Guyyaa :date qophaa\'e. Kun sanada kompiitaraan qophaa\'eedha.',
    'powered_by' => ':organisation, ETHR irratti hundaa\'e',
    'employer_tin' => 'TIN hojjechiisaa',
    'employee_tin' => 'TIN hojjetaa',
    'pension_number' => 'Lakk. soorama',
    'bank' => 'Baankii',
    'account' => 'Lakk. herregaa',
    'pay_date' => 'Guyyaa kaffaltii',
    'not_taken_loan' => 'Kaffaltiin liqii guutummaatti hin hir\'atamne: mindaan qulqulluu zeeroo gadi ta\'uu hin danda\'u. Haftee irratti hafa.',
    'not_taken_cost_sharing' => 'Qooddachuun baasii guutummaatti hin hir\'atamne: mindaan qulqulluu zeeroo gadi ta\'uu hin danda\'u. Haftee irratti hafa.',
    'allowance_types' => [
        'fixed' => 'Abbaltii kaffalamaa',
        'percentage' => 'Abbaltii dhibbeentaa',
    ],
    'deduction_types' => [
        'loan' => 'Deebii liqii',
        'cost_sharing' => 'Qooddachuu baasii',
    ],
];
