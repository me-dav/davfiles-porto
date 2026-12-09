<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // rencana pengeluaran di dalam budget custom (hotel, makan, transport, ...)
        Schema::create('budget_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('budget_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->bigInteger('planned_amount');
            $t->foreignId('category_id')->nullable()->constrained('finance_categories')->nullOnDelete();
            $t->foreignId('transaction_id')->nullable()->unique()->constrained()->nullOnDelete(); // terisi saat dicentang
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();

            $t->index(['budget_id', 'sort_order']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE budget_items ADD CONSTRAINT budget_items_planned_positive CHECK (planned_amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_items');
    }
};
