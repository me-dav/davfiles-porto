<?php

// app/Support/DailyBalance.php
namespace App\Support;

use App\Models\{Account, Transaction, Transfer};
use Carbon\Carbon;

class DailyBalance
{
    /** Saldo awal & akhir akun tiap hari, urut dari tanggal terlama. */
    public static function for(Account $a, Carbon $from, Carbon $to): array
    {
        $opening = AccountBalance::for($a, $from->toDateString());

        return self::build($opening, self::netPerDay($a, $from, $to), $from, $to);
    }

    /** [tanggal => perubahan saldo] dari transaksi, transfer masuk, dan transfer keluar */
    private static function netPerDay(Account $a, Carbon $from, Carbon $to): array
    {
        $sources = [
            [Transaction::where('account_id', $a->id), "CASE WHEN type='income' THEN amount ELSE -amount END"],
            [Transfer::where('to_account_id', $a->id), 'amount'],
            [Transfer::where('from_account_id', $a->id), '-amount'],
        ];

        $net = [];
        foreach ($sources as [$query, $amount]) {
            // toBase(): tetap kena global scope & soft delete, tapi tanggal tidak di-cast
            $rows = $query->whereBetween('transacted_at', [$from->toDateString(), $to->toDateString()])
                ->selectRaw("transacted_at, SUM({$amount}) as total")
                ->groupBy('transacted_at')->toBase()->get();

            foreach ($rows as $r) {
                $date = substr($r->transacted_at, 0, 10);
                $net[$date] = ($net[$date] ?? 0) + (int) $r->total;
            }
        }

        return $net;
    }

    /** Murni hitungan, tanpa database. Saldo akhir suatu hari menjadi saldo awal hari berikutnya. */
    public static function build(int $opening, array $net, Carbon $from, Carbon $to): array
    {
        $days = [];
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $date = $d->toDateString();
            $close = $opening + ($net[$date] ?? 0);
            $days[] = ['date' => $date, 'open' => $opening, 'close' => $close];
            $opening = $close;
        }

        return $days;
    }
}
