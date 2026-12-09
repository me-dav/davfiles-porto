<?php

namespace App\Livewire\Finance;

use App\Actions\Finance\AddTransaction;
use App\Models\{Account, Budget, BudgetItem, FinanceCategory};
use App\Support\{BudgetService, MoneyParser};
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Rencana pengeluaran di dalam budget custom. Centang item = transaksi pengeluaran dibuat otomatis. */
class BudgetPlan extends Component
{
    public const MAX_ITEMS = 30;

    #[Locked]
    public int $budgetId;

    // form item: null = tertutup, 0 = item baru, >0 = ubah item
    public ?int $itemId = null;
    public string $itemName = '';
    public string $itemAmount = '';
    public string $itemCategoryId = '';

    // form bayar (centang): null = tertutup
    public ?int $payId = null;
    public string $payAmount = '';
    public string $payAccountId = '';
    public string $payCategoryId = '';
    public string $payDate = '';

    private function guard(): void
    {
        $u = auth()->user();
        abort_unless($u && $u->isActive() && $u->hasModule('finance'), 403);
    }

    public function mount(): void
    {
        $this->guard();
        $this->budget();
    }

    /** findOrFail ikut global scope: budget milik user lain ditolak. */
    private function budget(): Budget
    {
        $b = Budget::with(['categories', 'accounts'])->findOrFail($this->budgetId);
        abort_if($b->isRecurring(), 422);

        return $b;
    }

    private function item(Budget $b, int $id): BudgetItem
    {
        return $b->items()->with('transaction')->findOrFail($id);
    }

    private function closeForms(): void
    {
        $this->reset('itemId', 'itemName', 'itemAmount', 'itemCategoryId', 'payId', 'payAmount', 'payAccountId', 'payCategoryId', 'payDate');
        $this->resetValidation();
    }

    private function money(string $field, string $value): ?int
    {
        try {
            return MoneyParser::toInt($value);
        } catch (\InvalidArgumentException) {
            $this->addError($field, 'Nominal tidak valid. Contoh: 200rb, 1,5jt, 250.000');
            return null;
        }
    }

    public function cancel(): void
    {
        $this->closeForms();
    }

    /* ───────────── Item ───────────── */

    public function newItem(): void
    {
        $this->guard();
        $this->closeForms();
        $this->itemId = 0;
    }

    public function editItem(int $id): void
    {
        $this->guard();
        $item = $this->item($this->budget(), $id);

        $this->closeForms();
        $this->itemId = $item->id;
        $this->itemName = $item->name;
        $this->itemAmount = (string) $item->planned_amount;
        $this->itemCategoryId = (string) ($item->category_id ?? '');
    }

    public function saveItem(): void
    {
        $this->guard();
        $this->itemName = trim($this->itemName);

        $this->validate([
            'itemName' => ['required', 'string', 'max:60'],
            'itemAmount' => ['required', 'string', 'max:20'],
        ], [], ['itemName' => 'nama', 'itemAmount' => 'nominal']);

        if (($amount = $this->money('itemAmount', $this->itemAmount)) === null) {
            return;
        }

        $catId = null;
        if ($this->itemCategoryId !== '') {
            $catId = FinanceCategory::where('kind', 'expense')->whereKey((int) $this->itemCategoryId)->value('id');
            if (!$catId) {
                $this->addError('itemCategoryId', 'Kategori tidak ditemukan.');
                return;
            }
        }

        $b = $this->budget();
        $attrs = ['name' => $this->itemName, 'planned_amount' => $amount, 'category_id' => $catId];

        if ($this->itemId) {
            $this->item($b, $this->itemId)->update($attrs);
        } else {
            if ($b->items()->count() >= self::MAX_ITEMS) {
                $this->addError('itemName', 'Maksimal ' . self::MAX_ITEMS . ' item per budget.');
                return;
            }
            $b->items()->create($attrs + ['sort_order' => (int) $b->items()->max('sort_order') + 1]);
        }

        $this->closeForms();
        $this->dispatch('budget-saved');
    }

    public function deleteItem(int $id): void
    {
        $this->guard();
        $item = $this->item($this->budget(), $id);
        $paid = $item->isPaid();

        DB::transaction(function () use ($item) {
            $item->transaction?->delete();   // soft delete, seperti hapus transaksi biasa
            $item->delete();
        });

        $this->closeForms();
        $this->dispatch($paid ? 'transaction-added' : 'budget-saved');
    }

    /* ───────────── Bayar / centang ───────────── */

    public function startPay(int $id): void
    {
        $this->guard();
        $b = $this->budget();
        $item = $this->item($b, $id);
        $tx = $item->transaction;

        $this->closeForms();
        $this->payId = $item->id;

        if ($tx) {
            $this->payAmount = (string) $tx->amount;
            $this->payAccountId = (string) $tx->account_id;
            $this->payCategoryId = (string) $tx->category_id;
            $this->payDate = $tx->transacted_at->toDateString();
            return;
        }

        // akun dan kategori default: yang dipilih di budget, supaya otomatis cocok dengan filternya
        $accounts = Account::where('is_active', true)->orderByDesc('is_default')->orderBy('name');
        if (!$b->all_accounts) {
            $accounts->whereIn('id', $b->accounts->modelKeys());
        }

        $this->payAmount = (string) $item->planned_amount;
        $this->payAccountId = (string) ($accounts->value('id') ?? '');
        $this->payCategoryId = (string) ($item->category_id ?? ($b->all_categories ? '' : ($b->categories->sortBy('name')->first()?->id ?? '')));
        $this->payDate = today()->toDateString();
    }

    public function pay(AddTransaction $action): void
    {
        $this->guard();

        $this->validate([
            'payAmount' => ['required', 'string', 'max:20'],
            'payAccountId' => ['required', 'integer'],
            'payCategoryId' => ['required', 'integer'],
            'payDate' => ['required', 'date', 'before_or_equal:today'],
        ], [
            'payDate.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
        ], [
            'payAmount' => 'nominal',
            'payAccountId' => 'akun',
            'payCategoryId' => 'kategori',
            'payDate' => 'tanggal bayar',
        ]);

        if (($amount = $this->money('payAmount', $this->payAmount)) === null) {
            return;
        }

        // id dari browser tidak dipercaya: hanya milik user ini (global scope)
        if (!Account::where('is_active', true)->whereKey((int) $this->payAccountId)->exists()) {
            $this->addError('payAccountId', 'Akun tidak ditemukan atau tidak aktif.');
            return;
        }
        if (!FinanceCategory::where('kind', 'expense')->whereKey((int) $this->payCategoryId)->exists()) {
            $this->addError('payCategoryId', 'Kategori tidak ditemukan.');
            return;
        }

        $b = $this->budget();
        $item = $this->item($b, (int) $this->payId);

        DB::transaction(function () use ($action, $b, $item, $amount) {
            $data = [
                'account_id' => (int) $this->payAccountId,
                'category_id' => (int) $this->payCategoryId,
                'amount' => $amount,
                'transacted_at' => $this->payDate,
            ];

            if ($item->transaction) {
                $item->transaction->update($data);
                return;
            }

            $tx = $action->handle($data + [
                'type' => 'expense',
                'note' => mb_substr($b->name . ' · ' . $item->name, 0, 255),
                'source' => 'budget',
            ]);
            $item->update(['transaction_id' => $tx->id]);
        });

        $this->closeForms();
        $this->dispatch('transaction-added');
    }

    public function unpay(int $id): void
    {
        $this->guard();
        $item = $this->item($this->budget(), $id);

        DB::transaction(function () use ($item) {
            $item->transaction?->delete();
            $item->update(['transaction_id' => null]);
        });

        $this->closeForms();
        $this->dispatch('transaction-added');
    }

    public function render()
    {
        $b = Budget::with([
            'amounts',
            'items.category:id,name',
            'items.transaction.account:id,name',
        ])->find($this->budgetId);

        $amount = $b ? BudgetService::amountFor($b, $b->starts_on) : 0;

        return view('livewire.finance.budget-plan', [
            'b' => $b,
            'amount' => $amount,
            'plan' => $b ? BudgetService::plan($b, $amount) : null,
            'categories' => FinanceCategory::where('kind', 'expense')->orderBy('name')->get(['id', 'name']),
            'accounts' => Account::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']),
            'max' => self::MAX_ITEMS,
        ]);
    }
}
