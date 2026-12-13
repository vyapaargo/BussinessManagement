<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Restaurant Bill Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; margin: 16px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        .org-name { font-size: 18px; font-weight: bold; text-transform: uppercase; }
        .report-title { font-size: 14px; font-weight: bold; color: #b45309; margin-top: 4px; }
        .meta { font-size: 10px; color: #475569; margin-top: 2px; }
        .summary-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary-grid td { border: 1px solid #cbd5e1; padding: 6px 10px; background: #f8fafc; }
        .summary-label { font-size: 9px; text-transform: uppercase; color: #64748b; font-weight: bold; }
        .summary-val { font-size: 13px; font-weight: bold; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #0f172a; color: #ffffff; padding: 7px 8px; text-align: left; font-size: 10px; text-transform: uppercase; }
        table.data td { border-bottom: 1px solid #e2e8f0; padding: 6px 8px; font-size: 10px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        table.data tfoot td { background: #fef3c7; font-weight: bold; border-top: 2px solid #0f172a; font-size: 11px; padding: 8px; }
        .text-right { text-align: right !important; }
        .badge-gst { background: #dcfce7; color: #166534; padding: 2px 5px; border-radius: 3px; font-weight: bold; font-size: 9px; }
        .badge-nongst { background: #fef3c7; color: #92400e; padding: 2px 5px; border-radius: 3px; font-weight: bold; font-size: 9px; }
    </style>
</head>
<body>
    @php
        $title = match ($billType) {
            'gst' => 'GST Bill Report (Tax Invoices)',
            'non_gst' => 'Non-GST Bill Report (Without GST)',
            default => 'All Restaurant Bills Report',
        };
        $dateLabel = ($startDate || $endDate)
            ? (($startDate ? \Carbon\Carbon::parse($startDate)->format('d M Y') : 'Beginning') . ' to ' . ($endDate ? \Carbon\Carbon::parse($endDate)->format('d M Y') : 'Today'))
            : 'All Dates';
    @endphp

    <div class="header">
        <div>
            <div class="org-name">{{ $organization->name ?? 'Restaurant' }}</div>
            <div class="meta">
                Location: {{ $location->name ?? 'Main' }}
                @if($billType !== 'non_gst' && $organization && $organization->gst_number)
                    &nbsp;|&nbsp; GSTIN: {{ $organization->gst_number }}
                @endif
            </div>
            <div class="report-title">{{ $title }}</div>
            <div class="meta">Period: {{ $dateLabel }} &nbsp;|&nbsp; Generated: {{ now()->format('d M Y, h:i A') }}</div>
        </div>
    </div>

    <table class="summary-grid">
        <tr>
            <td>
                <div class="summary-label">Total Bills</div>
                <div class="summary-val">{{ number_format($summary['count']) }}</div>
            </td>
            <td>
                <div class="summary-label">Subtotal</div>
                <div class="summary-val">Rs. {{ number_format($summary['subtotal'], 2) }}</div>
            </td>
            @if($billType !== 'non_gst')
            <td>
                <div class="summary-label">CGST</div>
                <div class="summary-val">Rs. {{ number_format($summary['cgst'], 2) }}</div>
            </td>
            <td>
                <div class="summary-label">SGST</div>
                <div class="summary-val">Rs. {{ number_format($summary['sgst'], 2) }}</div>
            </td>
            @endif
            <td>
                <div class="summary-label">Discount</div>
                <div class="summary-val">Rs. {{ number_format($summary['discount'], 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Grand Total</div>
                <div class="summary-val">Rs. {{ number_format($summary['grand_total'], 2) }}</div>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>Bill #</th>
                <th>Type</th>
                <th>Date</th>
                <th>Items</th>
                <th class="text-right">Subtotal</th>
                @if($billType !== 'non_gst')
                <th class="text-right">CGST</th>
                <th class="text-right">SGST</th>
                @endif
                <th class="text-right">Discount</th>
                <th class="text-right">Grand Total</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $inv)
                @php $isGst = ($inv->bill_type ?? 'gst') !== 'non_gst'; @endphp
                <tr>
                    <td><strong>{{ $inv->invoice_number }}</strong></td>
                    <td>
                        @if($isGst)
                            <span class="badge-gst">GST</span>
                        @else
                            <span class="badge-nongst">Non-GST</span>
                        @endif
                    </td>
                    <td>{{ $inv->invoice_date ? $inv->invoice_date->format('d-m-Y') : $inv->created_at->format('d-m-Y') }}</td>
                    <td>{{ $inv->items->map(fn($i) => $i->product_name_snapshot . ' x' . $i->quantity)->implode(', ') }}</td>
                    <td class="text-right">{{ number_format((float)$inv->subtotal, 2) }}</td>
                    @if($billType !== 'non_gst')
                    <td class="text-right">{{ number_format((float)$inv->cgst, 2) }}</td>
                    <td class="text-right">{{ number_format((float)$inv->sgst, 2) }}</td>
                    @endif
                    <td class="text-right">{{ number_format((float)$inv->discount, 2) }}</td>
                    <td class="text-right"><strong>{{ number_format((float)$inv->grand_total, 2) }}</strong></td>
                    <td>{{ $inv->status }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $billType !== 'non_gst' ? 10 : 8 }}" style="text-align:center; padding: 20px;">No bills found for the selected date range.</td>
                </tr>
            @endforelse
        </tbody>
        @if($invoices->isNotEmpty())
        <tfoot>
            <tr>
                <td colspan="4">TOTAL ({{ $summary['count'] }} Bills)</td>
                <td class="text-right">{{ number_format($summary['subtotal'], 2) }}</td>
                @if($billType !== 'non_gst')
                <td class="text-right">{{ number_format($summary['cgst'], 2) }}</td>
                <td class="text-right">{{ number_format($summary['sgst'], 2) }}</td>
                @endif
                <td class="text-right">{{ number_format($summary['discount'], 2) }}</td>
                <td class="text-right">{{ number_format($summary['grand_total'], 2) }}</td>
                <td></td>
            </tr>
        </tfoot>
        @endif
    </table>
</body>
</html>
