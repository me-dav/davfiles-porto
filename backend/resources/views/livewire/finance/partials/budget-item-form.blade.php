{{-- form tambah/ubah item rencana; dipakai di budget-plan --}}
<form wire:submit="saveItem" class="space-y-2 rounded-xl bg-slate-50 p-3 text-xs">
    <div class="grid grid-cols-2 gap-2">
        <label class="col-span-2 block sm:col-span-1">
            <span class="text-slate-500">Nama item</span>
            <input wire:model="itemName" maxlength="60" placeholder="mis. Hotel" class="mt-1 {{ $in }}" autofocus>
            @if($e = $err('itemName'))<span class="mt-1 block text-rose-600">{{ $e }}</span>@endif
        </label>
        <label class="col-span-2 block sm:col-span-1">
            <span class="text-slate-500">Rencana</span>
            <input wire:model="itemAmount" placeholder="mis. 200rb" class="mt-1 {{ $in }}">
            @if($e = $err('itemAmount'))<span class="mt-1 block text-rose-600">{{ $e }}</span>@endif
        </label>
        <label class="col-span-2 block">
            <span class="text-slate-500">Kategori saat dibayar (opsional)</span>
            <select wire:model="itemCategoryId" class="mt-1 {{ $in }}">
                <option value="">Pilih nanti</option>
                @foreach($categories as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                @endforeach
            </select>
            @if($e = $err('itemCategoryId'))<span class="mt-1 block text-rose-600">{{ $e }}</span>@endif
        </label>
    </div>
    <div class="flex justify-end gap-2">
        <button type="button" wire:click="cancel" class="rounded-lg px-3 py-1.5 text-slate-500 hover:bg-slate-200">Batal</button>
        <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 font-medium text-white hover:bg-violet-700">
            {{ $itemId ? 'Simpan' : 'Tambah' }}</button>
    </div>
</form>
