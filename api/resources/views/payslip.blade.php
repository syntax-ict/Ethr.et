<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="UTF-8">
    <style>
        @font-face { font-family: 'Noto Sans Ethiopic'; font-weight: normal; src: url('{{ resource_path('fonts/NotoSansEthiopic-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Noto Sans Ethiopic'; font-weight: bold; src: url('{{ resource_path('fonts/NotoSansEthiopic-Bold.ttf') }}') format('truetype'); }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', 'Noto Sans Ethiopic', sans-serif; font-size: 10px; color: #0F172A; padding: 14px 20px; }
        .doc-title { font-size: 12px; font-weight: bold; color: #0F172A; margin-bottom: 8px; }
        .info-grid { display: flex; justify-content: space-between; margin-bottom: 15px; }
        .info-block { width: 48%; }
        .info-row { display: flex; justify-content: space-between; padding: 3px 0; }
        .info-label { color: #64748B; font-size: 9px; }
        .info-value { font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th { background: #F1F5F9; text-align: left; padding: 3px 8px; font-size: 9px; color: #64748B; text-transform: uppercase; letter-spacing: 0.5px; }
        td { padding: 3px 8px; border-bottom: 1px solid #E2E8F0; }
        .amount { text-align: right; font-family: 'DejaVu Sans Mono', 'Noto Sans Ethiopic', monospace; }
        .total-row td { font-weight: 700; border-top: 2px solid #0F4C75; border-bottom: none; }
        .net-row td { font-size: 12px; background: #F1F5F9; color: #0F4C75; }
        .footer { position: fixed; bottom: 8px; left: 20px; right: 20px; text-align: center; font-size: 8px; color: #94A3B8; border-top: 1px solid #E2E8F0; padding-top: 8px; }
        .voided-watermark {
            position: fixed;
            top: 300px;
            left: 60px;
            font-size: 70px;
            font-weight: 700;
            color: #DC2626;
            opacity: 0.25;
            transform: rotate(-30deg);
        }
    </style>
</head>
<body>
    @if($is_voided)
    <div class="voided-watermark">{{ __('payslip.voided', [], $locale) }}</div>
    @endif
    @include('pdf.partials.letterhead', ['letterhead' => $letterhead ?? ['name' => (string) ($tenant_name ?? ''), 'logo' => null, 'lines' => []], 'compact' => true])
    <div class="doc-title">{{ __('payslip.title', ['period' => $period], $locale) }}</div>

    <table>
        <tr>
            <td class="info-label">{{ __('payslip.employee', [], $locale) }}</td>
            <td><strong>{{ $employee_name }}</strong></td>
            <td class="info-label">{{ __('payslip.code', [], $locale) }}</td>
            <td><strong>{{ $employee_code }}</strong></td>
        </tr>
        <tr>
            <td class="info-label">{{ __('payslip.department', [], $locale) }}</td>
            <td>{{ $department }}</td>
            <td class="info-label">{{ __('payslip.position', [], $locale) }}</td>
            <td>{{ $position }}</td>
        </tr>
        @if(! empty($employee_tin) || ! empty($pay_date))
        <tr>
            <td class="info-label">{{ __('payslip.employee_tin', [], $locale) }}</td>
            <td>{{ $employee_tin ?? '' }}</td>
            <td class="info-label">{{ __('payslip.pay_date', [], $locale) }}</td>
            <td>{{ $pay_date ?? '' }}</td>
        </tr>
        @endif
        @if(! empty($bank_name) || ! empty($bank_account))
        <tr>
            <td class="info-label">{{ __('payslip.bank', [], $locale) }}</td>
            <td>{{ $bank_name ?? '' }}</td>
            <td class="info-label">{{ __('payslip.account', [], $locale) }}</td>
            <td>{{ $bank_account ?? '' }}</td>
        </tr>
        @endif
    </table>

    <table>
        <thead>
            <tr><th colspan="2">{{ __('payslip.earnings', [], $locale) }}</th></tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ __('payslip.basic_salary', [], $locale) }}</td>
                <td class="amount">{{ number_format($basic_salary_cents / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
            @if(($overtime_cents ?? 0) > 0)
            <tr>
                <td>{{ __('payslip.overtime', [], $locale) }}</td>
                <td class="amount">{{ number_format($overtime_cents / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
            @endif
            @foreach($allowances as $allowance)
            <tr>
                <td>{{ $allowance['label'] ?? __('payslip.allowance', [], $locale) }}</td>
                <td class="amount">{{ number_format(($allowance['amount_cents'] ?? 0) / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
            @endforeach
            <tr class="total-row">
                <td>{{ __('payslip.gross', [], $locale) }}</td>
                <td class="amount">{{ number_format($gross_cents / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
        </tbody>
    </table>

    <table>
        <thead>
            <tr><th colspan="2">{{ __('payslip.deductions', [], $locale) }}</th></tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ __('payslip.income_tax', [], $locale) }}</td>
                <td class="amount">{{ number_format($income_tax_cents / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
            <tr>
                <td>{{ __('payslip.employee_pension', [], $locale) }}{{ ($employee_pension_rate ?? null) ? ' ('.$employee_pension_rate.')' : '' }}</td>
                <td class="amount">{{ number_format($employee_pension_cents / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
            @foreach($deductions as $deduction)
            <tr>
                <td>{{ $deduction['label'] }}</td>
                <td class="amount">{{ number_format(($deduction['amount_cents'] ?? 0) / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
            @endforeach
            @foreach($not_taken_lines ?? [] as $line)
            <tr>
                <td style="color: #64748B;">{{ $line['label'] }}</td>
                <td class="amount" style="color: #64748B;">{{ number_format($line['amount_cents'] / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
            @endforeach
            @if($other_deductions_cents > 0 && empty($deductions))
            <tr>
                <td>{{ __('payslip.other_deductions', [], $locale) }}</td>
                <td class="amount">{{ number_format($other_deductions_cents / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
            @endif
        </tbody>
    </table>

    <table>
        <tbody>
            <tr class="total-row net-row">
                <td>{{ __('payslip.net', [], $locale) }}</td>
                <td class="amount">{{ number_format($net_cents / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
        </tbody>
    </table>

    <table>
        <tbody>
            <tr>
                <td class="info-label">{{ __('payslip.employer_pension', [], $locale) }}{{ ($employer_pension_rate ?? null) ? ' ('.$employer_pension_rate.')' : '' }}</td>
                <td class="amount" style="color: #64748B;">{{ number_format($employer_pension_cents / 100, 2) }} {{ __('payslip.currency', [], $locale) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        <p>{{ __('payslip.generated', ['date' => $generated_at], $locale) }}</p>
        <p>{{ __('payslip.powered_by', ['organisation' => $tenant_name], $locale) }}</p>
    </div>
</body>
</html>
