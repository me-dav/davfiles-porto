<?php

// app/Livewire/Finance/AccountManager.php
namespace App\Livewire\Finance;

use App\Models\Account;
use App\Models\Transaction;
use App\Support\MoneyParser;
use Illuminate\Validation\Rule;
use Livewire\Component;
use App\Actions\Finance\SyncAccountBalance;
use App\Support\AccountBalance;
use App\Support\DailyBalance;
use Carbon\Carbon;

class AccountManager extends Component
{
    public ?int $editingId = null;
    public string $name = '';
    public string $type = 'cash';
    public string $opening = '0';
    public ?int $syncId = null;
    public string $syncAmount = '';
    public ?int $historyId = null;
    public string $historyMonth = '';   // Y-m

    public function edit(int $id): void
    {
        $a = Account::findOrFail($id);
        $this->editingId = $a->id;
        $this->name = $a->name;
        $this->type = $a->type;
        $this->opening = (string) $a->opening_balance;
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'name', 'type', 'opening');
        $this->type = 'cash';
        $this->opening = '0';
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::in(['bank', 'cash', 'ewallet', 'investment'])],
            'opening' => ['required', 'string', 'max:20'],
        ], [], ['name' => 'nama', 'opening' => 'saldo awal']);

        $opening = $this->parseOpening();
        if ($opening === null) {
            $this->addError('opening', 'Saldo awal tidak valid. Contoh: 0, 500rb, 1,5jt');
            return;
        }

        if ($this->editingId) {
            Account::findOrFail($this->editingId)->update([
                'name' => $this->name,
                'type' => $this->type,
                'opening_balance' => $opening,
            ]);
        } else {
            $isFirst = !Account::where('is_active', true)->exists();
            Account::create([
                'name' => $this->name,
                'type' => $this->type,
                'opening_balance' => $opening,
                'is_default' => $isFirst,
            ]);
        }

        $this->cancel();
    }

    public function openSync(int $id): void
    {
        Account::where('is_active', true)->findOrFail($id);
        $this->syncId = $id;
        $this->syncAmount = '';
        $this->resetValidation();
    }

    public function closeSync(): void
    {
        $this->reset('syncId', 'syncAmount');
        $this->resetValidation();
    }

    public function openHistory(int $id): void
    {
        $this->historyId = Account::findOrFail($id)->id;
        $this->historyMonth = today()->format('Y-m');
    }

    public function closeHistory(): void
    {
        $this->reset('historyId', 'historyMonth');
    }

    public function shiftHistory(int $by): void
    {
        $this->historyMonth = $this->historyStart()->addMonths($by <=> 0)->format('Y-m');
    }

    /** Awal bulan terpilih. Nilai tidak valid atau bulan depan jatuh ke bulan ini. */
    private function historyStart(): Carbon
    {
        $current = today()->startOfMonth();
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->historyMonth)) {
            return $current;
        }

        return Carbon::parse($this->historyMonth . '-01')->startOfDay()->min($current);
    }

    private function history(Account $a): array
    {
        $start = $this->historyStart();
        $end = $start->copy()->endOfMonth()->startOfDay()->min(today());

        return [
            'account' => $a,
            'month' => $start->translatedFormat('F Y'),
            'isCurrent' => $start->isSameMonth(today()),
            'days' => array_reverse(DailyBalance::for($a, $start, $end)),
        ];
    }

    private function parseMoney(string $v): ?int
    {
        $v = trim($v);
        if ($v === '')
            return null;
        if (preg_match('/^(rp\.?\s*)?0+$/i', $v))
            return 0;   // saldo 0 sah, MoneyParser menolaknya
        try {
            return MoneyParser::toInt($v);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function confirmSync(SyncAccountBalance $action): void
    {
        if (!$this->syncId)
            return;

        $actual = $this->parseMoney($this->syncAmount);
        if ($actual === null) {
            $this->addError('syncAmount', 'Nominal tidak valid. Contoh: 90rb, 1,5jt, 0');
            return;
        }

        $r = $action->handle($this->syncId, $actual);

        session()->flash('synced', $r['diff'] === 0
            ? 'Saldo sudah sesuai, tidak ada yang dicatat.'
            : 'Sync selesai. Selisih ' . ($r['diff'] > 0 ? '+' : '−') . 'Rp ' . number_format(abs($r['diff']), 0, ',', '.') . ' dicatat.');

        $this->closeSync();
        $this->dispatch('transaction-added');
    }

    private function parseOpening(): ?int
    {
        $v = trim($this->opening);
        if ($v === '' || $v === '0')
            return 0;
        try {
            return MoneyParser::toInt($v);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function makeDefault(int $id): void
    {
        $a = Account::where('is_active', true)->findOrFail($id);
        Account::where('is_default', true)->update(['is_default' => false]);
        $a->update(['is_default' => true]);
    }

    public function archive(int $id): void
    {
        $a = Account::findOrFail($id);

        if ($a->is_default) {
            $this->addError('general', 'Akun default tidak bisa diarsipkan. Pilih akun default lain dulu.');
            return;
        }
        $a->update(['is_active' => false]);
    }

    public function restore(int $id): void
    {
        Account::findOrFail($id)->update(['is_active' => true]);
    }

    public function render()
    {
        $accounts = Account::orderByDesc('is_active')->orderByDesc('is_default')->orderBy('name')->get();
        $balances = AccountBalance::all();

        $syncAccount = $this->syncId ? $accounts->firstWhere('id', $this->syncId) : null;
        $actual = $syncAccount ? $this->parseMoney($this->syncAmount) : null;
        $preview = ($syncAccount && $actual !== null)
            ? ['actual' => $actual, 'diff' => $actual - $balances[$syncAccount->id]]
            : null;

        $historyAccount = $this->historyId ? $accounts->firstWhere('id', $this->historyId) : null;
        $history = $historyAccount ? $this->history($historyAccount) : null;

        return view('livewire.finance.account-manager', compact('accounts', 'balances', 'syncAccount', 'preview', 'history'));
    }

    public function delete(int $id): void
    {
        $a = Account::findOrFail($id);

        if ($a->is_default) {
            $this->addError('general', 'Akun default tidak bisa dihapus. Jadikan akun lain sebagai default dulu.');
            return;
        }

        // withTrashed: transaksi yang di-soft-delete masih memegang foreign key
        $dipakai = Transaction::withTrashed()->where('account_id', $a->id)->exists()
            || \App\Models\Transfer::withTrashed()
                ->where(fn($q) => $q->where('from_account_id', $a->id)->orWhere('to_account_id', $a->id))
                ->exists();

        if ($dipakai) {
            $this->addError('general', "Akun \"{$a->name}\" punya riwayat transaksi atau transfer, jadi tidak bisa dihapus. Arsipkan saja.");
            return;
        }

        $a->delete();

        if ($this->editingId === $id) {
            $this->cancel();
        }
        $this->dispatch('transaction-added');   // segarkan dashboard
    }
}