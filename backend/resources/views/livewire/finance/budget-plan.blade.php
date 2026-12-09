@php
    $in = 'block w-full rounded-lg border-slate-300 text-sm focus:border-violet-500 focus:ring-violet-500';
    $rp = fn($n) => 'Rp ' . number_format((int) abs($n), 0, ',', '.');
    $err = fn($f) => $errors->first($f);
    $outside = $b && $payDate !== ''
        && ($payDate < $b->starts_on->toDateString() || $payDate > $b->ends_on->toDateString());
@endphp
<div class="mt-4">
    @if($b)
        <div class="flex items-center justify-between gap-3">
            <h4 class="text-sm font-semibold text-slate-900">Rencana pengeluaran</h4>
            @if($itemId === null && $b->items->count() < $max)
                <button type="button" wire:click="newItem"
                    class="text-xs font-medium text-violet-700 hover:underline">+ Tambah item</button>
            @endif
        </div>

        @if($plan)
            @php $allocPct = $amount > 0 ? min(100, $plan['planned'] / $amount * 100) : 0; @endphp
            <div class="mt-2 rounded-xl border border-slate-100 p-3 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-600">Dialokasikan <b class="tabular-nums text-slate-900">{{ $rp($plan['planned']) }}</b>
                        dari {{ $rp($amount) }}</span>
                    <span class="tabular-nums text-slate-500">{{ $plan['paid_count'] }}/{{ $plan['count'] }} terbayar</span>
                </div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full {{ $plan['unallocated'] < 0 ? 'bg-rose-500' : 'bg-violet-500' }}"
                        style="width: {{ $allocPct }}%"></div>
                </div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                    @if($plan['unallocated'] < 0)
                        <span class="font-medium text-rose-600">Alokasi lewat {{ $rp($plan['unallocated']) }} dari total budget</span>
                    @elseif($plan['unallocated'] > 0)
                        <span class="text-slate-500">Belum dialokasikan {{ $rp($plan['unallocated']) }}</span>
                    @else
                        <span class="text-slate-500">Semua budget sudah dialokasikan</span>
                    @endif

                    @if($plan['paid_count'] > 0)
                        @if($plan['diff'] > 0)
                            <span class="font-medium text-emerald-600">Hemat {{ $rp($plan['diff']) }} dari rencana</span>
                        @elseif($plan['diff'] < 0)
                            <span class="font-medium text-rose-600">Lebih {{ $rp($plan['diff']) }} dari rencana</span>
                        @else
                            <span class="text-slate-500">Sesuai rencana</span>
                        @endif
                    @endif
                </div>
            </div>
        @endif

        <ul class="mt-2 divide-y divide-slate-100">
            @foreach($b->items as $item)
                @php
                    $tx = $item->transaction;
                    $diff = $tx ? $item->planned_amount - $tx->amount : 0;
                @endphp
                <li wire:key="bi-{{ $item->id }}" class="py-2.5 text-sm">
                    @if($itemId === $item->id)
                        @include('livewire.finance.partials.budget-item-form')
                    @else
                        <div class="flex items-start gap-3">
                            @if($tx)
                                <button type="button" wire:click="unpay({{ $item->id }})"
                                    wire:confirm="Batalkan centang {{ $item->name }}? Transaksi {{ $rp($tx->amount) }} ikut dihapus."
                                    aria-label="Batalkan centang {{ $item->name }}"
                                    class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-violet-600 text-[11px] font-bold text-white hover:bg-violet-700">✓</button>
                            @else
                                <button type="button" wire:click="startPay({{ $item->id }})"
                                    aria-label="Centang {{ $item->name }} sebagai sudah dibayar"
                                    class="mt-0.5 h-5 w-5 shrink-0 rounded-md border-2 border-slate-300 hover:border-violet-500"></button>
                            @endif

                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline justify-between gap-3">
                                    <p class="truncate font-medium {{ $tx ? 'text-slate-500' : 'text-slate-800' }}">{{ $item->name }}</p>
                                    <p class="shrink-0 tabular-nums text-slate-900">{{ $rp($item->planned_amount) }}</p>
                                </div>

                                <div class="mt-0.5 flex flex-wrap items-center justify-between gap-x-3 gap-y-0.5 text-xs">
                                    <p class="truncate text-slate-400">
                                        @if($tx)
                                            Dibayar {{ $tx->transacted_at->translatedFormat('j M Y') }} · {{ $tx->account->name ?? '-' }}
                                        @else
                                            {{ $item->category->name ?? 'Belum dibayar' }}
                                        @endif
                                    </p>
                                    @if($tx)
                                        <button type="button" wire:click="startPay({{ $item->id }})"
                                            class="shrink-0 tabular-nums hover:underline {{ $diff > 0 ? 'text-emerald-600' : ($diff < 0 ? 'text-rose-600' : 'text-slate-500') }}">
                                            aktual {{ $rp($tx->amount) }}
                                            @if($diff > 0) · hemat {{ $rp($diff) }} @elseif($diff < 0) · lebih {{ $rp($diff) }} @else · pas @endif
                                        </button>
                                    @endif
                                </div>

                                @if($payId === $item->id)
                                    <form wire:submit="pay" class="mt-2 space-y-2 rounded-xl bg-slate-50 p-3 text-xs">
                                        <div class="grid grid-cols-2 gap-2">
                                            <label class="block">
                                                <span class="text-slate-500">Nominal dibayar</span>
                                                <input wire:model="payAmount" inputmode="text" placeholder="mis. 180rb" class="mt-1 {{ $in }}">
                                                @if($e = $err('payAmount'))<span class="mt-1 block text-rose-600">{{ $e }}</span>@endif
                                            </label>
                                            <label class="block">
                                                <span class="text-slate-500">Tanggal bayar</span>
                                                <input type="date" wire:model.live="payDate" max="{{ today()->toDateString() }}" class="mt-1 {{ $in }}">
                                                @if($e = $err('payDate'))<span class="mt-1 block text-rose-600">{{ $e }}</span>@endif
                                            </label>
                                            <label class="block">
                                                <span class="text-slate-500">Akun</span>
                                                <select wire:model="payAccountId" class="mt-1 {{ $in }}">
                                                    <option value="">Pilih akun</option>
                                                    @foreach($accounts as $a)
                                                        <option value="{{ $a->id }}">{{ $a->name }}</option>
                                                    @endforeach
                                                </select>
                                                @if($e = $err('payAccountId'))<span class="mt-1 block text-rose-600">{{ $e }}</span>@endif
                                            </label>
                                            <label class="block">
                                                <span class="text-slate-500">Kategori</span>
                                                <select wire:model="payCategoryId" class="mt-1 {{ $in }}">
                                                    <option value="">Pilih kategori</option>
                                                    @foreach($categories as $c)
                                                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                                                    @endforeach
                                                </select>
                                                @if($e = $err('payCategoryId'))<span class="mt-1 block text-rose-600">{{ $e }}</span>@endif
                                            </label>
                                        </div>
                                        <p class="text-slate-400">
                                            {{ $tx ? 'Transaksinya ikut diperbarui.' : 'Transaksi pengeluaran dibuat otomatis.' }}
                                            @if($outside) Tanggalnya di luar rentang budget, tapi tetap dihitung ke budget ini. @endif
                                        </p>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" wire:click="cancel"
                                                class="rounded-lg px-3 py-1.5 text-slate-500 hover:bg-slate-200">Batal</button>
                                            <button type="submit"
                                                class="rounded-lg bg-slate-900 px-3 py-1.5 font-medium text-white hover:bg-violet-700">
                                                {{ $tx ? 'Simpan' : 'Tandai dibayar' }}</button>
                                        </div>
                                    </form>
                                @elseif($itemId === null && $payId === null)
                                    <div class="mt-1 flex gap-3 text-xs">
                                        <button type="button" wire:click="editItem({{ $item->id }})"
                                            class="text-slate-400 hover:text-slate-900">Ubah</button>
                                        <button type="button" wire:click="deleteItem({{ $item->id }})"
                                            wire:confirm="Hapus item {{ $item->name }}?{{ $tx ? ' Transaksi ' . $rp($tx->amount) . ' ikut dihapus.' : '' }}"
                                            class="text-slate-400 hover:text-rose-600">Hapus</button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach

            @if($itemId === 0)
                <li wire:key="bi-new" class="py-2.5 text-sm">
                    @include('livewire.finance.partials.budget-item-form')
                </li>
            @endif
        </ul>

        @if($b->items->isEmpty() && $itemId === null)
            <p class="rounded-xl border border-dashed border-slate-200 px-3 py-4 text-center text-xs text-slate-400">
                Opsional: pecah budget jadi item seperti hotel, makan, atau transport, lalu centang saat sudah dibayar.
            </p>
        @endif
    @endif
</div>
