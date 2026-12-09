<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudgetItem extends Model
{
    // tanpa user_id: selalu diakses lewat Budget yang sudah terfilter ke pemiliknya
    protected $guarded = [];

    protected $casts = [
        'planned_amount' => 'integer',
        'sort_order' => 'integer',
    ];

    public function budget()
    {
        return $this->belongsTo(Budget::class);
    }

    public function category()
    {
        return $this->belongsTo(FinanceCategory::class, 'category_id');
    }

    /** Transaksi yang dihapus (soft delete) dianggap tidak ada, jadi item kembali belum dibayar. */
    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function isPaid(): bool
    {
        return $this->transaction !== null;
    }
}
