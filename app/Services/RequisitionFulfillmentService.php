<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RequisitionFulfillmentService
{
    public function __construct(
        protected SatelliteIssueService $satelliteIssue
    ) {}

    public function hubStore(): ?Store
    {
        return Store::requisitionHub();
    }

    public function shouldRouteToHub(Store $requesting): bool
    {
        if ($requesting->store_group !== 'satellite') {
            return false;
        }

        if ($requesting->isRequisitionHub()) {
            return false;
        }

        if (!$requesting->routesRequisitionsToHub()) {
            return false;
        }

        return $this->hubStore() !== null;
    }

    /**
     * hub | both | central
     */
    public function routingMode(Store $requesting): string
    {
        $usesHub = $this->shouldRouteToHub($requesting);
        $usesCentral = $requesting->routesRequisitionsToCentral();

        if ($usesHub && $usesCentral) {
            return 'both';
        }

        if ($usesHub) {
            return 'hub';
        }

        return 'central';
    }

    public function shouldRouteToHubOnly(Store $requesting): bool
    {
        return $this->routingMode($requesting) === 'hub';
    }

    public function usesSatelliteInventory(?Store $fulfillmentStore): bool
    {
        return $fulfillmentStore && $fulfillmentStore->store_group === 'satellite';
    }

    public function usesSatelliteInventoryByStoreId(int $storeId): bool
    {
        $store = Store::find($storeId);

        return $this->usesSatelliteInventory($store);
    }

    /**
     * @return array{item_store_id: int, stock_id: int, batch_number: ?string, amount: ?float}
     */
    public function resolveLineMetadata(Store $requesting, Item $item): array
    {
        $mode = $this->routingMode($requesting);
        $hub = $this->hubStore();
        $hubId = $hub ? (int) $hub->id : 0;
        $ownerStoreId = (int) ($item->store_id ?? 0);
        $centralStoreIds = Store::where('store_group', 'central')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ownerIsCentral = $ownerStoreId && in_array($ownerStoreId, $centralStoreIds, true);
        $ownerIsSatellite = $ownerStoreId && !$ownerIsCentral && $this->storeIsSatellite($ownerStoreId);
        $hubReceipt = ($hub && in_array($mode, ['hub', 'both'], true))
            ? $this->satelliteIssue->findEarliestReceipt((int) $item->id, $hubId)
            : null;

        // Dual-source satellites: send to the hub when it holds the item, even if
        // the catalogue owner is a central store (hub items.store_id is often unset).
        $sendToHub = $mode === 'hub'
            || ($mode === 'both' && $hub && (
                $ownerStoreId === $hubId
                || $ownerIsSatellite
                || $hubReceipt !== null
            ));

        if ($sendToHub) {
            if (!$hub) {
                throw new RuntimeException(
                    'This store is configured to route requisitions to the hub, but no requisition hub store is set in Settings.'
                );
            }

            return [
                'item_store_id' => (int) $hub->id,
                'stock_id'      => $hubReceipt ? (int) ($hubReceipt->stock_id ?? 0) : 0,
                'batch_number'  => $hubReceipt?->batch_number,
                'amount'        => $hubReceipt ? (float) ($hubReceipt->amount ?? 0) : null,
            ];
        }

        $stockQuery = DB::table('approve_stocks')
            ->where('item_id', $item->id)
            ->where('qty', '>', 0)
            ->where('status', 'approved')
            ->whereDate('expiry_date', '>=', now());

        if ($ownerIsCentral) {
            $stockAtOwner = (clone $stockQuery)->where('store_id', $ownerStoreId)
                ->orderBy('expiry_date', 'ASC')
                ->first();

            $stock = $stockAtOwner;

            if (!$stock && !empty($centralStoreIds)) {
                $stock = $stockQuery->whereIn('store_id', $centralStoreIds)
                    ->orderBy('expiry_date', 'ASC')
                    ->first();
            }

            return [
                'item_store_id' => $ownerStoreId,
                'stock_id'      => (int) ($stock->stock_id ?? 0),
                'batch_number'  => $stock->batch_number ?? null,
                'amount'        => isset($stock->amount) ? (float) $stock->amount : null,
            ];
        }

        if (!empty($centralStoreIds)) {
            $stockQuery->whereIn('store_id', $centralStoreIds);
        }

        $stock = $stockQuery
            ->orderBy('expiry_date', 'ASC')
            ->first();

        $itemStoreId = $ownerStoreId ?: (int) ($stock->store_id ?? ($centralStoreIds[0] ?? 0));

        if (!$itemStoreId) {
            throw new RuntimeException('No central store is configured for this requisition.');
        }

        return [
            'item_store_id' => $itemStoreId,
            'stock_id'      => (int) ($stock->stock_id ?? 0),
            'batch_number'  => $stock->batch_number ?? null,
            'amount'        => isset($stock->amount) ? (float) $stock->amount : null,
        ];
    }

    /**
     * @return array{item_store_id: int, stock_id: int, batch_number: ?string, amount: ?float}
     */
    public function resolveLineMetadataForFulfillmentStore(Store $fulfillment, Item $item): array
    {
        if ($this->usesSatelliteInventory($fulfillment)) {
            $receipt = $this->satelliteIssue->findEarliestReceipt((int) $item->id, (int) $fulfillment->id);

            return [
                'item_store_id' => (int) $fulfillment->id,
                'stock_id'      => $receipt ? (int) ($receipt->stock_id ?? 0) : 0,
                'batch_number'  => $receipt?->batch_number,
                'amount'        => $receipt ? (float) ($receipt->amount ?? 0) : null,
            ];
        }

        $stock = DB::table('approve_stocks')
            ->where('item_id', $item->id)
            ->where('store_id', $fulfillment->id)
            ->where('qty', '>', 0)
            ->where('status', 'approved')
            ->whereDate('expiry_date', '>=', now())
            ->orderBy('expiry_date', 'ASC')
            ->first();

        return [
            'item_store_id' => (int) $fulfillment->id,
            'stock_id'      => (int) ($stock->stock_id ?? 0),
            'batch_number'  => $stock->batch_number ?? null,
            'amount'        => isset($stock->amount) ? (float) $stock->amount : null,
        ];
    }

    /**
     * Catalogue row to fulfill from the chosen store (same item name in that store, if any).
     */
    public function itemForFulfillmentStore(Item $item, Store $fulfillment): Item
    {
        $storeId = (int) $fulfillment->id;

        if ((int) ($item->store_id ?? 0) === $storeId) {
            return $item;
        }

        $name = mb_strtolower(trim((string) $item->name));

        if ($name === '') {
            return $item;
        }

        $match = Item::where('status', 'Active')
            ->where('store_id', $storeId)
            ->whereRaw('LOWER(TRIM(name)) = ?', [$name])
            ->first();

        return $match ?: $item;
    }

    /**
     * @return array{show_dropdown: bool, stores: array<int, array{id: int, name: string}>, auto_store_id: int|null}
     */
    public function fulfillmentChoices(Store $requesting, Item $item): array
    {
        $mode = $this->routingMode($requesting);
        $hub = $this->hubStore();

        if ($mode === 'hub') {
            if (! $hub) {
                throw new RuntimeException(
                    'This store is configured to route requisitions to the hub, but no requisition hub store is set in Settings.'
                );
            }

            return [
                'show_dropdown' => false,
                'stores'        => [['id' => (int) $hub->id, 'name' => $hub->name]],
                'auto_store_id' => (int) $hub->id,
            ];
        }

        $allowedIds = $this->allowedFulfillmentStoreIds($requesting);
        $candidateIds = $this->storeIdsWhereItemExists($item, $allowedIds, $hub);

        $stores = Store::whereIn('id', $candidateIds)
            ->orderBy('name')
            ->get()
            ->map(fn (Store $store) => ['id' => (int) $store->id, 'name' => $store->name])
            ->values()
            ->all();

        $showDropdown = count($stores) >= 2;
        $autoStoreId = null;

        if (! $showDropdown) {
            if (count($stores) === 1) {
                $autoStoreId = $stores[0]['id'];
            } else {
                $ownerStoreId = (int) ($item->store_id ?? 0);
                $autoStoreId = ($ownerStoreId && in_array($ownerStoreId, $allowedIds, true))
                    ? $ownerStoreId
                    : (int) $this->resolveLineMetadata($requesting, $item)['item_store_id'];
            }
        }

        $stores = $this->ensureStoreInChoices($stores, $autoStoreId);

        return [
            'show_dropdown' => $showDropdown,
            'stores'        => $stores,
            'auto_store_id' => $autoStoreId,
        ];
    }

    /**
     * @param  array<int, array{id: int, name: string}>  $stores
     * @return array<int, array{id: int, name: string}>
     */
    protected function ensureStoreInChoices(array $stores, ?int $storeId): array
    {
        if (! $storeId) {
            return $stores;
        }

        foreach ($stores as $store) {
            if ((int) $store['id'] === $storeId) {
                return $stores;
            }
        }

        $store = Store::find($storeId);

        if (! $store) {
            return $stores;
        }

        $stores[] = ['id' => (int) $store->id, 'name' => $store->name];
        usort($stores, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return array_values($stores);
    }

    /**
     * @return array<int, int>
     */
    protected function allowedFulfillmentStoreIds(Store $requesting): array
    {
        $mode = $this->routingMode($requesting);
        $hub = $this->hubStore();

        if ($mode === 'hub') {
            return $hub ? [(int) $hub->id] : [];
        }

        $ids = Store::where('store_group', 'central')
            ->where('status', 'Active')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($mode === 'both' && $hub) {
            $ids[] = (int) $hub->id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<int, int>  $allowedIds
     * @return array<int, int>
     */
    protected function storeIdsWhereItemExists(Item $item, array $allowedIds, ?Store $hub): array
    {
        if (empty($allowedIds)) {
            return [];
        }

        $name = mb_strtolower(trim((string) $item->name));
        $catalogItemIds = [(int) $item->id];
        $storeIds = [];

        $ownerStoreId = (int) ($item->store_id ?? 0);
        if ($ownerStoreId && in_array($ownerStoreId, $allowedIds, true)) {
            $storeIds[] = $ownerStoreId;
        }

        if ($name !== '') {
            $siblings = Item::where('status', 'Active')
                ->whereIn('store_id', $allowedIds)
                ->whereRaw('LOWER(TRIM(name)) = ?', [$name])
                ->get(['id', 'store_id']);

            foreach ($siblings as $sibling) {
                $catalogItemIds[] = (int) $sibling->id;
                $storeIds[] = (int) $sibling->store_id;
            }
        }

        $catalogItemIds = array_values(array_unique($catalogItemIds));

        $stockedIds = DB::table('approve_stocks')
            ->whereIn('item_id', $catalogItemIds)
            ->whereIn('store_id', $allowedIds)
            ->where('status', 'approved')
            ->pluck('store_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $storeIds = array_merge($storeIds, $stockedIds);

        if ($hub && in_array((int) $hub->id, $allowedIds, true)) {
            foreach ($catalogItemIds as $itemId) {
                if ($this->satelliteIssue->hasReceipt((int) $itemId, (int) $hub->id)) {
                    $storeIds[] = (int) $hub->id;
                    break;
                }
            }
        }

        return array_values(array_unique(array_intersect($storeIds, $allowedIds)));
    }

    public function fulfillmentLabelForRequestingStore(Store $requesting): string
    {
        $mode = $this->routingMode($requesting);
        $hubName = $this->hubStore()?->name ?? 'Requisition hub';
        $centralNames = Store::where('store_group', 'central')
            ->where('status', 'Active')
            ->orderBy('name')
            ->pluck('name');
        $centralLabel = $centralNames->isNotEmpty()
            ? $centralNames->join(', ')
            : 'Central Stores';

        if ($mode === 'hub') {
            return $hubName;
        }

        if ($mode === 'both') {
            return $hubName . ' and ' . $centralLabel;
        }

        return $centralLabel;
    }

    protected function storeIsSatellite(int $storeId): bool
    {
        return Store::where('id', $storeId)->where('store_group', 'satellite')->exists();
    }

    protected function storeIsCentral(int $storeId): bool
    {
        return $storeId > 0 && Store::where('id', $storeId)->where('store_group', 'central')->exists();
    }
}
