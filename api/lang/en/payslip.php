<?php

declare(strict_types=1);

return [
    // The payslip PDF (resources/views/payslip.blade.php), in the reader's language.
    'title' => 'Payslip for :period',
    'voided' => 'VOIDED',
    'employee' => 'Employee',
    'code' => 'Code',
    'department' => 'Department',
    'position' => 'Position',
    'earnings' => 'Earnings',
    'basic_salary' => 'Basic salary',
    'overtime' => 'Overtime',
    'allowance' => 'Allowance',
    'gross' => 'Gross salary',
    'deductions' => 'Deductions',
    'income_tax' => 'Income tax',
    'employee_pension' => 'Employee pension',
    'other_deductions' => 'Other deductions',
    'net' => 'Net pay',
    'employer_pension' => 'Employer pension contribution',
    'currency' => 'ETB',
    'generated' => 'Generated on :date. This is a computer-generated document.',
    'powered_by' => ':organisation, powered by ETHR',
    'employer_tin' => 'Employer TIN',
    'employee_tin' => 'Employee TIN',
    'pension_number' => 'Pension no.',
    'bank' => 'Bank',
    'account' => 'Account',
    'pay_date' => 'Pay date',
    'not_taken_loan' => 'Loan instalment not deducted in full: net pay cannot be below zero. It stays on the balance.',
    'not_taken_cost_sharing' => 'Cost sharing not deducted in full: net pay cannot be below zero. It stays on the balance.',
    'allowance_types' => [
        'fixed' => 'Fixed allowance',
        'percentage' => 'Percentage allowance',
    ],
    'deduction_types' => [
        'loan' => 'Loan repayment',
        'cost_sharing' => 'Cost sharing',
    ],
];
