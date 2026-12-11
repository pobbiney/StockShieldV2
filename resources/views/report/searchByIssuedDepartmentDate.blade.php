@extends('report.layouts.page')

@php
$reportTitle = 'Issued Items Report';
$reportSubtitle = 'Filter department issues by date range and store.';
$reportBadge = 'Reports';
$breadcrumbLabel = 'Department Issues — By Date';
$backUrl = route('IssuedItemsReport');
@endphp

@section('filter')
<form method="POST" action="{{ route('report.searchByIssuedDepartmentDate-report') }}">
    @csrf
    <div class="rp-filter-grid">
        @include('report.partials.date-range')
        @include('report.partials.store-select')
        <div><button type="submit" class="btn-rp-search w-100"><i class="bi bi-search"></i> Search</button></div>
    </div>
</form>
@endsection

@if(isset($liststock) && $liststock->count() > 0)
@section('results-actions')
<div class="d-flex flex-wrap gap-2">
    <a href="{{ route('report.issued-item-date-department-print', ['department' => request()->department, 'start_date' => request()->start_date, 'end_date' => request()->end_date]) }}" target="_blank" class="btn-rp-print mb-0"><i class="bi bi-printer"></i> Print</a>
    <a href="{{ route('report.issued-item-date-department-excel', ['department' => request()->department, 'start_date' => request()->start_date, 'end_date' => request()->end_date]) }}" class="btn-rp-excel"><i class="bi bi-file-earmark-excel"></i> Export Excel</a>
</div>
@endsection

@section('results')
<div class="table-responsive">
    <table class="table rp-table mb-0" id="reportTable">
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
            @php $grandTotal = 0; $totalqty = 0; @endphp
            @foreach($liststock as $lists)
            @php
                $lineTotal = $lists->amount * $lists->qty;
                $grandTotal += $lineTotal;
                $totalqty += $lists->qty;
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
                <th class="text-end">TOTAL</th>
                <th>{{ rp_qty($totalqty) }}</th>
                <th></th>
                <th>{{ rp_amt($grandTotal) }}</th>
            </tr>
        </tfoot>
    </table>
</div>
@endsection
@endif

@push('report-scripts')
<script>
if ($.fn.DataTable && $('#reportTable tbody tr').length) {
    $('#reportTable').DataTable({ pageLength: 25, order: [] });
}
</script>
@endpush
