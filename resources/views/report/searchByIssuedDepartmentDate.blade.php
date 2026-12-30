@extends('report.layouts.page')

@php
$reportTitle = 'Issued Items Report';
$reportSubtitle = 'Filter department issues by date range and one or more stores.';
$reportBadge = 'Reports';
$breadcrumbLabel = 'Department Issues — By Date';
$backUrl = route('IssuedItemsReport');
$selectedDepartments = collect(request('department', []))->flatten()->filter()->values()->all();
$exportQuery = [
    'department' => $selectedDepartments,
    'start_date' => request()->start_date,
    'end_date' => request()->end_date,
];
@endphp

@section('filter')
<form method="POST" action="{{ route('report.searchByIssuedDepartmentDate-report') }}">
    @csrf
    <div class="rp-filter-grid">
        @include('report.partials.date-range')
        @include('report.partials.store-select-multiple')
        <div><button type="submit" class="btn-rp-search w-100"><i class="bi bi-search"></i> Search</button></div>
    </div>
</form>
@endsection

@if(isset($liststock) && $liststock->count() > 0)
@php
    $groupedStock = $liststock->groupBy('issue_to')->filter(fn ($rows) => $rows->count() > 0);
@endphp
@section('results-actions')
<div class="d-flex flex-wrap gap-2">
    <a href="{{ route('report.issued-item-date-department-print', $exportQuery) }}" target="_blank" class="btn-rp-print mb-0"><i class="bi bi-printer"></i> Print</a>
    <a href="{{ route('report.issued-item-date-department-excel', $exportQuery) }}" class="btn-rp-excel"><i class="bi bi-file-earmark-excel"></i> Export Excel</a>
</div>
@endsection

@section('results')
@php $grandTotal = 0; $totalqty = 0; @endphp
@foreach($groupedStock as $storeRows)
@php
    $storeName = optional($storeRows->first()->storename)->name ?? 'Unknown store';
    $storeQty = 0;
    $storeTotal = 0;
@endphp
<div class="rp-store-group">
    <div class="rp-store-group-head">
        {{ $storeName }}
        <span>{{ $storeRows->count() }} record{{ $storeRows->count() === 1 ? '' : 's' }}</span>
    </div>
    <div class="table-responsive">
        <table class="table rp-table mb-0 js-issued-dept-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Item Code</th>
                    <th>Item Name</th>
                    <th>UoM</th>
                    <th>Issuing Store</th>
                    <th>Receiving Store</th>
                    <th>Invoice No</th>
                    <th>Requested By</th>
                    <th>Issued By</th>
                    <th>Date of Issue</th>
                    <th>Qty</th>
                    <th>Unit Cost</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($storeRows as $lists)
                @php
                    $lineTotal = $lists->amount * $lists->qty;
                    $grandTotal += $lineTotal;
                    $totalqty += $lists->qty;
                    $storeTotal += $lineTotal;
                    $storeQty += $lists->qty;
                @endphp
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $lists->itemname->item_code }}</td>
                    <td>{{ $lists->itemname->name }}</td>
                    <td>{{ $lists->itemname->unitname->name }}</td>
                    <td>{{ $lists->issuefrom->name }}</td>
                    <td>{{ $lists->storename->name }}</td>
                    <td>{{ $lists->invoice_number }}</td>
                    <td>{{ $lists->requestedByName() ?? '—' }}</td>
                    <td>{{ optional($lists->staffname)->name ?? '—' }}</td>
                    <td>{{ Carbon\Carbon::parse($lists->created_at)->format('F jS, Y \a\t h:i A') }}</td>
                    <td><b>{{ rp_qty($lists->qty) }}</b></td>
                    <td><b>{{ rp_amt($lists->amount) }}</b></td>
                    <td><b>{{ rp_amt($lineTotal) }}</b></td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th class="text-end">STORE TOTAL</th>
                    <th>{{ rp_qty($storeQty) }}</th>
                    <th></th>
                    <th>{{ rp_amt($storeTotal) }}</th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endforeach

<div class="d-flex justify-content-end gap-4 mt-3 px-1">
    <strong>TOTAL QTY: {{ rp_qty($totalqty) }}</strong>
    <strong>TOTAL AMOUNT: {{ rp_amt($grandTotal) }}</strong>
</div>
@endsection
@endif

@push('report-scripts')
<script>
(function () {
    var picker = document.getElementById('issuedDepartmentStorePicker');
    if (!picker) {
        return;
    }

    var toggle = document.getElementById('issuedDepartmentStoreToggle');
    var menu = document.getElementById('issuedDepartmentStoreMenu');
    var label = document.getElementById('issuedDepartmentStoreLabel');
    var selectAll = document.getElementById('issuedDepartmentSelectAll');
    var search = document.getElementById('issuedDepartmentStoreSearch');
    var boxes = Array.prototype.slice.call(picker.querySelectorAll('.rp-store-checkbox'));

    function selectedBoxes() {
        return boxes.filter(function (box) { return box.checked; });
    }

    function refreshPicker() {
        var selected = selectedBoxes();
        var allChecked = boxes.length > 0 && selected.length === boxes.length;
        selectAll.checked = allChecked;
        selectAll.indeterminate = selected.length > 0 && !allChecked;

        if (!selected.length) {
            label.textContent = 'Choose stores';
        } else if (allChecked) {
            label.textContent = 'All stores selected';
        } else if (selected.length === 1) {
            label.textContent = selected[0].closest('label').querySelector('span').textContent;
        } else {
            label.textContent = selected.length + ' stores selected';
        }
    }

    function setMenuOpen(open) {
        menu.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        picker.classList.toggle('is-open', open);
        if (open) {
            search.focus();
        }
    }

    toggle.addEventListener('click', function () {
        setMenuOpen(menu.hidden);
    });

    selectAll.addEventListener('change', function () {
        boxes.forEach(function (box) {
            box.checked = selectAll.checked;
        });
        refreshPicker();
    });

    boxes.forEach(function (box) {
        box.addEventListener('change', refreshPicker);
    });

    search.addEventListener('input', function () {
        var query = search.value.trim().toLowerCase();
        picker.querySelectorAll('.rp-store-picker-list .rp-store-picker-option').forEach(function (option) {
            var name = option.getAttribute('data-store-name') || '';
            option.hidden = query !== '' && name.indexOf(query) === -1;
        });
    });

    document.addEventListener('click', function (event) {
        if (!picker.contains(event.target)) {
            setMenuOpen(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            setMenuOpen(false);
        }
    });

    $('form[action="{{ route('report.searchByIssuedDepartmentDate-report') }}"]').on('submit', function (e) {
        if (!selectedBoxes().length) {
            e.preventDefault();
            alert('Select at least one store.');
            setMenuOpen(true);
        }
    });

    refreshPicker();
})();

if ($.fn.DataTable) {
    $('.js-issued-dept-table').each(function () {
        if ($(this).find('tbody tr').length) {
            $(this).DataTable({ pageLength: 25, order: [] });
        }
    });
}
</script>
@endpush
