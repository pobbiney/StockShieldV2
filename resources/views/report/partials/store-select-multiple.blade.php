@php
    $selectedStores = collect(old('department', request('department', [])))
        ->flatten()
        ->map(fn ($id) => (string) $id)
        ->filter(fn ($id) => $id !== '' && $id !== '__all__')
        ->all();
    $allSelected = $liststores->count() > 0 && count($selectedStores) === $liststores->count();
@endphp
<div class="rp-store-multi">
    <label class="form-label">Stores</label>
    <div class="rp-store-picker" id="issuedDepartmentStorePicker">
        <button type="button" class="rp-store-picker-toggle" id="issuedDepartmentStoreToggle" aria-expanded="false">
            <i class="bi bi-shop"></i>
            <span class="rp-store-picker-label" id="issuedDepartmentStoreLabel">Choose stores</span>
            <i class="bi bi-chevron-down rp-store-picker-caret"></i>
        </button>
        <div class="rp-store-picker-menu" id="issuedDepartmentStoreMenu" hidden>
            <label class="rp-store-picker-option rp-store-picker-all">
                <input type="checkbox" id="issuedDepartmentSelectAll" {{ $allSelected ? 'checked' : '' }}>
                <span>Select all stores</span>
            </label>
            <div class="rp-store-picker-search-wrap">
                <input type="text" class="rp-store-picker-search" id="issuedDepartmentStoreSearch" placeholder="Search stores" autocomplete="off">
            </div>
            <div class="rp-store-picker-list" id="issuedDepartmentStoreList">
                @foreach($liststores as $store)
                    <label class="rp-store-picker-option" data-store-name="{{ strtolower($store->name) }}">
                        <input type="checkbox"
                               class="rp-store-checkbox"
                               name="department[]"
                               value="{{ $store->id }}"
                               {{ in_array((string) $store->id, $selectedStores, true) ? 'checked' : '' }}>
                        <span>{{ $store->name }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    </div>
    @error('department') <small class="text-danger">{{ $message }}</small> @enderror
    @error('department.*') <small class="text-danger">{{ $message }}</small> @enderror
</div>
