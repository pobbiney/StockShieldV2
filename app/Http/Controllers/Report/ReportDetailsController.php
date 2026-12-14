<?php

namespace App\Http\Controllers\Report;

use App\Exports\DetailedCommodityReportExport;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use stdClass;

class ReportDetailsController extends Controller
{
    /** Stock that has left the store (pending issues have not yet reduced on-hand qty). */
    private const ISSUE_STATUSES = ['issued', 'received'];

    public function getCommodityReportView()
    {
        return view('report.CommodityReport');
    }

    public function searchCommodityReport(Request $request)
    {
        $start_date = $request->input('start_date');
        $end_date = $request->input('end_date');

        $stores = DB::table('stores')
            ->where('status', 'Active')
            ->select('id', 'name')
            ->orderBy('id')
            ->get();

        $reportData = [];
        $totalBF = 0;
        $totalREc = 0;
        $totalStockval = 0;
        $totalIssVal = 0;
        $totalClVal = 0;

        foreach ($stores as $store) {
            $row = $this->buildStoreCommodityRow((int) $store->id, $store->name, $start_date, $end_date);

            $totalBF += $row['balance_bf_value_raw'];
            $totalREc += $row['receipts_value_raw'];
            $totalStockval += $row['total_stock_value_raw'];
            $totalIssVal += $row['issued_value_raw'];
            $totalClVal += $row['closing_balance_value_raw'];

            $reportData[] = [
                'id' => $store->id,
                'store_name' => $store->name,
                'balance_bf_value' => number_format($row['balance_bf_value_raw'], 2),
                'receipts_value' => number_format($row['receipts_value_raw'], 2),
                'total_stock_value' => number_format($row['total_stock_value_raw'], 2),
                'issued_value' => number_format($row['issued_value_raw'], 2),
                'closing_balance_value' => number_format($row['closing_balance_value_raw'], 2),
            ];
        }

        return view('report.CommodityReport', compact(
            'reportData',
            'start_date',
            'end_date',
            'totalBF',
            'totalREc',
            'totalStockval',
            'totalIssVal',
            'totalClVal'
        ));
    }

    public function printCommoditySummaryReport(Request $request)
    {
        $start_date = $request->input('start_date');
        $end_date = $request->input('end_date');

        $stores = DB::table('stores')
            ->where('status', 'Active')
            ->select('id', 'name')
            ->orderBy('id')
            ->get();

        $reportData = [];
        $totalBF = 0;
        $totalREc = 0;
        $totalStockval = 0;
        $totalIssVal = 0;
        $totalClVal = 0;

        foreach ($stores as $store) {
            $row = $this->buildStoreCommodityRow((int) $store->id, $store->name, $start_date, $end_date);

            $totalBF += $row['balance_bf_value_raw'];
            $totalREc += $row['receipts_value_raw'];
            $totalStockval += $row['total_stock_value_raw'];
            $totalIssVal += $row['issued_value_raw'];
            $totalClVal += $row['closing_balance_value_raw'];

            $reportData[] = [
                'id' => $store->id,
                'store_name' => $store->name,
                'balance_bf_value' => number_format($row['balance_bf_value_raw'], 2),
                'receipts_value' => number_format($row['receipts_value_raw'], 2),
                'total_stock_value' => number_format($row['total_stock_value_raw'], 2),
                'issued_value' => number_format($row['issued_value_raw'], 2),
                'closing_balance_value' => number_format($row['closing_balance_value_raw'], 2),
            ];
        }

        return view('report.printCommoditySummaryReport', compact(
            'reportData',
            'start_date',
            'end_date',
            'totalBF',
            'totalREc',
            'totalStockval',
            'totalIssVal',
            'totalClVal'
        ));
    }

    public function getDetailedCommodityReportView()
    {
        $listdept = array_map('intval', explode('~', Auth::user()->department_id));
        $liststores = Store::whereIn('id', $listdept)->get();
        $getItemid = Item::whereIn('store_id', $listdept)->get();

        return view('report.DetailedCommodityReport', [
            'liststores' => $liststores,
            'getItemid' => $getItemid,
        ]);
    }

    public function searchCommodityDetailReport(Request $request)
    {
        $start_date = $request->start_date;
        $end_date = $request->end_date;
        $store_id = $request->department;

        $liststores = Store::where('status', 'Active')->get();
        $reportData = $this->buildDetailedCommodityReportData($start_date, $end_date, $store_id);

        return view('report.DetailedCommodityReport', compact(
            'reportData',
            'liststores',
            'start_date',
            'end_date',
            'store_id'
        ));
    }

    public function printCommodityDetailReport(Request $request)
    {
        $start_date = $request->start_date;
        $end_date = $request->end_date;
        $store_id = $request->department;

        $liststores = Store::where('status', 'Active')->get();
        $reportData = $this->excludeDetailedCommodityItems(
            $this->buildDetailedCommodityReportData($start_date, $end_date, $store_id),
            $request->input('exclude', [])
        );

        return view('report.printCommodityDetailedReport', compact(
            'reportData',
            'liststores',
            'start_date',
            'end_date',
            'store_id'
        ));
    }

    public function exportCommodityDetailReport(Request $request)
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $storeId = $request->input('department');

        $reportData = $this->excludeDetailedCommodityItems(
            $this->buildDetailedCommodityReportData($startDate, $endDate, $storeId),
            $request->input('exclude', [])
        );
        $store = Store::find($storeId);

        $filename = 'detailed-commodity-report';
        if ($startDate && $endDate) {
            $filename .= "-{$startDate}-to-{$endDate}";
        }

        return Excel::download(
            new DetailedCommodityReportExport($reportData, $startDate, $endDate, $store?->name),
            $filename . '.xlsx'
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $reportData
     * @param  mixed  $excludedIds
     * @return array<int, array<string, mixed>>
     */
    private function excludeDetailedCommodityItems(array $reportData, $excludedIds): array
    {
        $excludedIds = array_values(array_filter(array_map('intval', (array) $excludedIds)));

        if (!$excludedIds) {
            return $reportData;
        }

        return array_values(array_filter(
            $reportData,
            fn (array $item) => !in_array((int) $item['id'], $excludedIds, true)
        ));
    }

    /**
     * Item-level commodity rows for the selected store / period.
     *
     * Opening / closing are ledger balances:
     *   Opening = approved receipts before start − completed issues before start
     *   Closing = Opening + period receipts − period issues
     *
     * approve_stocks.qty cannot be used here — it is the live remaining batch qty
     * after later issues, not a historical period balance.
     */
    private function buildDetailedCommodityReportData(?string $startDate, ?string $endDate, $storeId): array
    {
        $items = DB::table('items as i')
            ->leftJoin('unit_of_measures as u', 'i.unit_id', '=', 'u.id')
            ->where('i.status', 'Active')
            ->when($storeId, fn ($q) => $q->where('i.store_id', $storeId))
            ->select('i.id', 'i.name', 'i.store_id', 'u.name as uom')
            ->orderBy('i.id')
            ->get();

        $reportData = [];

        foreach ($items as $item) {
            $itemId = (int) $item->id;
            $itemStoreId = (int) $item->store_id;

            $receiptsBefore = $this->sumStockMovement('stocks', $itemId, $itemStoreId, null, $startDate, ['approved'], true);
            $issuesBefore = $this->sumStockMovement('item_issues', $itemId, $itemStoreId, null, $startDate, self::ISSUE_STATUSES, true);

            $receipts = $this->sumStockMovement('stocks', $itemId, $itemStoreId, $startDate, $endDate, ['approved']);
            $issues = $this->sumStockMovement('item_issues', $itemId, $itemStoreId, $startDate, $endDate, self::ISSUE_STATUSES);

            $openingQty = (float) $receiptsBefore->qty - (float) $issuesBefore->qty;
            $openingValue = (float) $receiptsBefore->value - (float) $issuesBefore->value;

            $closingQty = $openingQty + (float) $receipts->qty - (float) $issues->qty;
            $closingValue = $openingValue + (float) $receipts->value - (float) $issues->value;

            $avgPrice = DB::table('stocks')
                ->where('item_id', $itemId)
                ->where('store_id', $itemStoreId)
                ->where('status', 'approved')
                ->selectRaw('COALESCE(SUM(qty * amount) / NULLIF(SUM(qty),0), 0) as price')
                ->first();

            $reportData[] = [
                'id' => $item->id,
                'item_description' => $item->name,
                'uom' => $item->uom ?? 'N/A',

                'price' => number_format((float) ($avgPrice->price ?? 0), 2),

                'balance_bf_qty' => $openingQty,
                'balance_bf_value' => $openingValue,

                'receipts_qty' => (float) $receipts->qty,
                'receipts_value' => (float) $receipts->value,

                'total_stock_qty' => $openingQty + (float) $receipts->qty,
                'total_stock_value' => $openingValue + (float) $receipts->value,

                'issued_qty' => (float) $issues->qty,
                'issued_value' => (float) $issues->value,

                'closing_balance_qty' => $closingQty,
                'closing_balance_value' => $closingValue,
            ];
        }

        return $reportData;
    }

    private function buildStoreCommodityRow(int $storeId, string $storeName, ?string $startDate, ?string $endDate): array
    {
        $receiptsBefore = $this->sumStoreMovement('stocks', $storeId, null, $startDate, ['approved'], true);
        $issuesBefore = $this->sumStoreMovement('item_issues', $storeId, null, $startDate, self::ISSUE_STATUSES, true);

        $receipts = $this->sumStoreMovement('stocks', $storeId, $startDate, $endDate, ['approved']);
        $issues = $this->sumStoreMovement('item_issues', $storeId, $startDate, $endDate, self::ISSUE_STATUSES);

        $balanceBfValue = (float) $receiptsBefore->value - (float) $issuesBefore->value;
        $receiptsValue = (float) $receipts->value;
        $issuedValue = (float) $issues->value;
        $totalStockValue = $balanceBfValue + $receiptsValue;
        $closingValue = $balanceBfValue + $receiptsValue - $issuedValue;

        return [
            'store_name' => $storeName,
            'balance_bf_value_raw' => $balanceBfValue,
            'receipts_value_raw' => $receiptsValue,
            'total_stock_value_raw' => $totalStockValue,
            'issued_value_raw' => $issuedValue,
            'closing_balance_value_raw' => $closingValue,
        ];
    }

    /**
     * @param  array<int, string>|null  $statuses
     */
    private function sumStockMovement(
        string $table,
        int $itemId,
        int $storeId,
        ?string $start,
        ?string $end,
        ?array $statuses = null,
        bool $endExclusive = false
    ): stdClass {
        return DB::table($table)
            ->where('item_id', $itemId)
            ->where('store_id', $storeId)
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->when($end && $endExclusive, fn ($q) => $q->where('created_at', '<', $end))
            ->when($end && ! $endExclusive, fn ($q) => $q->where('created_at', '<=', $end . ' 23:59:59'))
            ->selectRaw('COALESCE(SUM(qty),0) as qty, COALESCE(SUM(qty * amount),0) as value')
            ->first();
    }

    /**
     * @param  array<int, string>|null  $statuses
     */
    private function sumStoreMovement(
        string $table,
        int $storeId,
        ?string $start,
        ?string $end,
        ?array $statuses = null,
        bool $endExclusive = false
    ): stdClass {
        return DB::table($table)
            ->where('store_id', $storeId)
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->when($end && $endExclusive, fn ($q) => $q->where('created_at', '<', $end))
            ->when($end && ! $endExclusive, fn ($q) => $q->where('created_at', '<=', $end . ' 23:59:59'))
            ->selectRaw('COALESCE(SUM(qty),0) as qty, COALESCE(SUM(qty * amount),0) as value')
            ->first();
    }
}
