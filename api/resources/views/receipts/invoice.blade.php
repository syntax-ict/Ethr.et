<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invoice Receipt {{ $invoice->public_id }}</title>
<style>
  @font-face { font-family: 'Noto Sans Ethiopic'; font-weight: normal; src: url('{{ resource_path('fonts/NotoSansEthiopic-Regular.ttf') }}') format('truetype'); }
  @font-face { font-family: 'Noto Sans Ethiopic'; font-weight: bold; src: url('{{ resource_path('fonts/NotoSansEthiopic-Bold.ttf') }}') format('truetype'); }
  body { font-family: 'DejaVu Sans', 'Noto Sans Ethiopic', sans-serif; color: #1a1a2e; font-size: 12px; margin: 0; padding: 0; }
  .page { padding: 40px; }
  .layout { width: 100%; margin: 0 0 32px; }
  .layout td { border-bottom: none; padding: 0; vertical-align: top; }
  .brand { font-size: 22px; font-weight: 700; color: #0F4C75; }
  .brand-sub { font-size: 11px; color: #6b7280; margin-top: 2px; }
  .badge { background: #dcfce7; color: #166534; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: bold; }
  h2 { font-size: 18px; margin: 0 0 4px; }
  .meta { color: #6b7280; font-size: 11px; }
  .section-title { font-weight: bold; font-size: 11px; text-transform: uppercase; color: #9ca3af; letter-spacing: 0.05em; margin-bottom: 8px; margin-top: 24px; }
  table { width: 100%; border-collapse: collapse; margin-top: 4px; }
  th { text-align: left; padding: 8px; background: #f3f4f6; font-size: 11px; font-weight: bold; color: #374151; }
  td { padding: 8px; border-bottom: 1px solid #e5e7eb; font-size: 12px; }
  .amount { text-align: right; }
  .total-row td { font-weight: 700; border-top: 2px solid #374151; border-bottom: none; }
  .footer { margin-top: 40px; font-size: 10px; color: #9ca3af; text-align: center; }
</style>
</head>
<body>
<div class="page">
  <table class="layout"><tr>
    <td>
      <div class="brand">ETHR</div>
      <div class="brand-sub">Ethiopian Workforce Operating System</div>
      @if(!empty($invoice->seller))
      <div style="margin-top:8px">
        <div style="font-weight:bold">{{ $invoice->seller['legal_name'] }}</div>
        @if(!empty($invoice->seller['tin']))
        <div class="meta">TIN: {{ $invoice->seller['tin'] }}</div>
        @endif
        @if(!empty($invoice->seller['vat_number']))
        <div class="meta">VAT Reg. No: {{ $invoice->seller['vat_number'] }}</div>
        @endif
      </div>
      @endif
    </td>
    <td style="text-align:right">
      <h2>RECEIPT</h2>
      <div class="meta">{{ $invoice->public_id }}</div>
      @if($invoice->paid_at)
      <div style="margin-top:6px"><span class="badge">PAID</span></div>
      @endif
    </td>
  </tr></table>

  <table class="layout"><tr>
    <td style="width:50%; padding-right:16px">
      <div class="section-title">Billed To</div>
      <div style="font-weight:bold">{{ $tenant->name }}</div>
      <div class="meta">{{ $address }}</div>
    </td>
    <td style="width:50%; padding-left:16px">
      <div class="section-title">Invoice Details</div>
      <table>
        <tr>
          <td class="meta">Invoice Date</td>
          <td>{{ $dates->date($invoice->created_at) }}</td>
        </tr>
        <tr>
          <td class="meta">Due Date</td>
          <td>{{ $invoice->due_date ? $dates->date($invoice->due_date->toDateString()) : '' }}</td>
        </tr>
        @if($invoice->paid_at)
        <tr>
          <td class="meta">Paid On</td>
          <td>{{ $dates->date($invoice->paid_at) }}</td>
        </tr>
        @endif
      </table>
    </td>
  </tr></table>

  <div class="section-title" style="margin-top:32px">Line Items</div>
  <table>
    <thead>
      <tr>
        <th>Description</th>
        <th class="amount">Amount</th>
      </tr>
    </thead>
    <tbody>
      @foreach($line_items as $item)
      <tr>
        <td>{{ $item['description'] ?? '' }}</td>
        <td class="amount">{{ number_format(($item['amount_cents'] ?? 0) / 100, 2) }} ETB</td>
      </tr>
      @endforeach
      @if(empty($line_items))
      <tr>
        <td>{{ $invoice->description ?? 'Subscription' }}</td>
        <td class="amount">{{ number_format(($invoice->amount_cents ?? 0) / 100, 2) }} ETB</td>
      </tr>
      @endif
    </tbody>
    <tfoot>
      @if(($invoice->tax_cents ?? 0) > 0)
      <tr>
        <td>Subtotal (excluding VAT)</td>
        <td class="amount">{{ number_format(($invoice->amount_cents ?? 0) / 100, 2) }} ETB</td>
      </tr>
      <tr>
        <td>VAT ({{ rtrim(rtrim(number_format(($invoice->seller['vat_rate_bps'] ?? 0) / 100, 2), '0'), '.') }}%)</td>
        <td class="amount">{{ number_format($invoice->tax_cents / 100, 2) }} ETB</td>
      </tr>
      @endif
      <tr class="total-row">
        <td>Total</td>
        <td class="amount">{{ number_format(($invoice->total_cents ?? $invoice->amount_cents ?? 0) / 100, 2) }} ETB</td>
      </tr>
    </tfoot>
  </table>

  @if(!empty($invoice->seller))
  <p class="meta" style="margin-top:16px">
    This is a statement of account, not a tax invoice. {{ $invoice->seller['legal_name'] }} issues the VAT invoice from its registered sales system.
  </p>
  @endif

  <div class="footer">
    Generated by ETHR: Ethiopian Workforce Operating System &bull; support@ethr.et
  </div>
</div>
</body>
</html>
