@extends('report.layouts.page')

@php
$reportTitle = 'Detailed Commodity Report';
$reportSubtitle = 'Item-level commodity breakdown by store and date range.';
$reportBadge = 'Reports';
$breadcrumbLabel = 'Detailed Commodity Report';
@endphp

@push('report-css')
<style>
    .dcr-skip { width: 1%; white-space: nowrap; text-align: center; }
    .dcr-skip .form-check-input { width: 1.05rem; height: 1.05rem; cursor: pointer; }
    .dcr-print-hint { font-size: 0.78rem; color: #64748b; font-weight: 500; }
    .dcr-print-actions { display: flex; align-items: center; gap: 0.85rem; flex-wrap: wrap; }
    .dcr-bulk {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-bottom: 1rem;
        padding: 0.85rem 1rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 0.85rem;
    }
    .dcr-bulk-label {
        font-size: 0.75rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        margin-right: 0.25rem;
    }
    .dcr-bulk-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        border: none;
        color: #fff;
        font-size: 0.75rem;
        font-weight: 700;
        padding: 0.42rem 0.85rem;
        border-radius: 2rem;
        cursor: pointer;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
    }
    .dcr-bulk-btn.skip-zero { background: #dc2626; }
    .dcr-bulk-btn.skip-zero:hover { background: #b91c1c; color: #fff; }
    .dcr-bulk-btn.uncheck-zero { background: #059669; }
    .dcr-bulk-btn.uncheck-zero:hover { background: #047857; color: #fff; }
    .dcr-bulk-btn.skip-all { background: #4f46e5; }
    .dcr-bulk-btn.skip-all:hover { background: #4338ca; color: #fff; }
    .dcr-bulk-btn.clear { background: #475569; }
    .dcr-bulk-btn.clear:hover { background: #334155; color: #fff; }
    .dcr-skip-count {
        margin-left: auto;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 2rem;
        padding: 0.35rem 0.75rem;
    }
    #reportTable tbody tr.dcr-skipped { opacity: 0.45; }
    #reportTable tbody tr.dcr-skipped td { text-decoration: line-through; text-decoration-color: #94a3b8; }
</style>
@endpush

@section('filter')
<form method="POST" action="{{ route('report.searchCommodityDetails-report') }}">
    @csrf
    <div class="rp-filter-grid">
        @include('report.partials.date-range')
        @include('report.partials.store-select')
        <div><button type="submit" class="btn-rp-search w-100"><i class="bi bi-search"></i> Search</button></div>
    </div>
</form>
@endsection

@if(isset($reportData) && count($reportData) > 0)
@section('results-actions')
<div class="dcr-print-actions">
    <span class="dcr-print-hint"><i class="bi bi-info-circle me-1"></i>Tick items to hide from print and Excel. Skip zero balance to show only items with stock.</span>
    <form id="dcrExportForm" method="POST" class="d-flex flex-wrap gap-2 mb-0">
        @csrf
        <input type="hidden" name="start_date" value="{{ request()->start_date }}">
        <input type="hidden" name="end_date" value="{{ request()->end_date }}">
        <input type="hidden" name="department" value="{{ request()->department }}">
        <button type="submit" formaction="{{ route('report.commoditydetailedreport-print') }}" formtarget="_blank" class="btn-rp-print mb-0">
            <i class="bi bi-printer"></i> Print
        </button>
        <button type="submit" formaction="{{ route('report.commoditydetailedreport-excel') }}" class="btn-rp-excel">
            <i class="bi bi-file-earmark-excel"></i> Export Excel
        </button>
    </form>
</div>
@endsection

@section('results')
<div class="dcr-bulk">
    <span class="dcr-bulk-label">Bulk skip</span>
    <button type="button" class="dcr-bulk-btn skip-zero" data-skip-action="skip-zero">
        <i class="bi bi-dash-circle"></i> Skip zero balance
    </button>
    <button type="button" class="dcr-bulk-btn uncheck-zero" data-skip-action="uncheck-zero">
        <i class="bi bi-check2-circle"></i> Uncheck zero balance
    </button>
    <button type="button" class="dcr-bulk-btn skip-all" data-skip-action="skip-all">
        <i class="bi bi-check2-square"></i> Skip all
    </button>
    <button type="button" class="dcr-bulk-btn clear" data-skip-action="clear">
        <i class="bi bi-x-square"></i> Uncheck all
    </button>
    <span class="dcr-skip-count" id="dcrSkipCount"></span>
</div>
<div class="table-responsive">
    <table class="table rp-table mb-0" id="reportTable">
        <thead>
            <tr class="rp-table-title">
                <th colspan="15">
                    DETAILED COMMODITIES REPORT<br/>
                    @if(request()->start_date && request()->end_date)
                        {{ \Carbon\Carbon::parse(request()->start_date)->format('F Y') }}
                    @endif
                </th>
            </tr>
            <tr>
                <th class="dcr-skip">Skip</th>
                <th>ID</th>
                <th>Item Description</th>
                <th>UoM</th>
                <th>Price GHS</th>
                <th>Balance B/F (Qty)</th>
                <th>Balance B/F Value GHS</th>
                <th>Receipts (Qty)</th>
                <th>Receipt Value GHS</th>
                <th>Total Stock (Qty)</th>
                <th>Total Stock Value GHS</th>
                <th>Issued (Qty)</th>
                <th>Issued Value GHS</th>
                <th>Closing Balance (Qty)</th>
                <th>Closing Balance Value GHS</th>
            </tr>
        </thead>
        <tbody>
            @foreach($reportData as $item)
            @php
                $closingQty = is_numeric($item['closing_balance_qty'] ?? null)
                    ? (float) $item['closing_balance_qty']
                    : (float) str_replace(',', '', (string) ($item['closing_balance_qty'] ?? 0));
            @endphp
            <tr data-item-id="{{ $item['id'] }}" data-balance="{{ $closingQty }}">
                <td class="dcr-skip">
                    <input type="checkbox"
                           class="form-check-input dcr-skip-item"
                           value="{{ $item['id'] }}"
                           data-balance="{{ $closingQty }}"
                           title="Do not print or export this item">
                </td>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $item['item_description'] }}</td>
                <td>{{ $item['uom'] }}</td>
                <td class="text-end">{{ rp_amt($item['price']) }}</td>
                <td class="text-end">{{ rp_qty($item['balance_bf_qty']) }}</td>
                <td class="text-end">{{ rp_amt($item['balance_bf_value']) }}</td>
                <td class="text-end">{{ rp_qty($item['receipts_qty']) }}</td>
                <td class="text-end">{{ rp_amt($item['receipts_value']) }}</td>
                <td class="text-end">{{ rp_qty($item['total_stock_qty']) }}</td>
                <td class="text-end">{{ rp_amt($item['total_stock_value']) }}</td>
                <td class="text-end">{{ rp_qty($item['issued_qty']) }}</td>
                <td class="text-end">{{ rp_amt($item['issued_value']) }}</td>
                <td class="text-end">{{ rp_qty($item['closing_balance_qty']) }}</td>
                <td class="text-end">{{ rp_amt($item['closing_balance_value']) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
@endif

@push('report-scripts')
<script>
(function () {
    var skipped = {};
    var $table = $('#reportTable');
    var dt = null;

    if (!$table.length) {
        return;
    }

    function allCheckboxes() {
        if (dt) {
            return $(dt.rows().nodes()).find('.dcr-skip-item');
        }
        return $table.find('.dcr-skip-item');
    }

    function setSkipped($checkbox, on) {
        var id = String($checkbox.val());
        $checkbox.prop('checked', on);
        if (on) {
            skipped[id] = true;
        } else {
            delete skipped[id];
        }
        $checkbox.closest('tr').toggleClass('dcr-skipped dcr-filter-hide', on);
    }

    function refreshCount() {
        var total = allCheckboxes().length;
        var skipCount = Object.keys(skipped).length;
        $('#dcrSkipCount').text(skipCount + ' hidden · ' + (total - skipCount) + ' with balance');
    }

    function applyVisibleState() {
        allCheckboxes().each(function () {
            var on = !!skipped[String(this.value)];
            this.checked = on;
            $(this).closest('tr').toggleClass('dcr-skipped dcr-filter-hide', on);
        });
        refreshCount();
    }

    function redraw() {
        applyVisibleState();
        if (dt) {
            dt.draw(false);
        }
    }

    $table.on('change', '.dcr-skip-item', function () {
        setSkipped($(this), this.checked);
        redraw();
    });

    $('[data-skip-action]').on('click', function () {
        var action = $(this).data('skip-action');
        allCheckboxes().each(function () {
            var $box = $(this);
            var qty = parseFloat($box.data('balance')) || 0;

            if (action === 'skip-zero' && qty <= 0) {
                setSkipped($box, true);
            } else if (action === 'uncheck-zero' && qty <= 0) {
                setSkipped($box, false);
            } else if (action === 'skip-all') {
                setSkipped($box, true);
            } else if (action === 'clear') {
                setSkipped($box, false);
            }
        });
        redraw();
    });

    if ($.fn.DataTable && $table.find('tbody tr').length) {
        $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
            if (!settings.nTable || settings.nTable.id !== 'reportTable') {
                return true;
            }
            var row = settings.aoData[dataIndex] && settings.aoData[dataIndex].nTr;
            return !(row && $(row).hasClass('dcr-filter-hide'));
        });

        dt = $table.DataTable({
            pageLength: 25,
            order: [],
            columnDefs: [{ orderable: false, targets: [0, 1] }]
        });
        dt.on('draw', applyVisibleState);
    }

    refreshCount();

    $('#dcrExportForm').on('submit', function (e) {
        var $form = $(this);
        var ids = Object.keys(skipped);
        var total = allCheckboxes().length;
        if (ids.length && ids.length >= total) {
            e.preventDefault();
            alert('Select at least one item to print or export.');
            return;
        }

        $form.find('input[name="exclude[]"]').remove();
        ids.forEach(function (id) {
            $('<input>', { type: 'hidden', name: 'exclude[]', value: id }).appendTo($form);
        });
    });
})();
</script>
@endpush
