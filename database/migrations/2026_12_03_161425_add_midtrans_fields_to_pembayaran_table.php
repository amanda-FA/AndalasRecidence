
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {

            $table->string('midtrans_order_id', 100)
                ->nullable()
                ->unique();

            $table->string('midtrans_transaction_id', 100)
                ->nullable();

            $table->string('midtrans_status', 30)
                ->nullable();

            $table->string('bank', 30)
                ->nullable();

            $table->string('va_number', 100)
                ->nullable();

            $table->timestamp('expired_at')
                ->nullable();

            $table->timestamp('paid_at')
                ->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {

            $table->dropUnique(['midtrans_order_id']);

            $table->dropColumn([
                'midtrans_order_id',
                'midtrans_transaction_id',
                'midtrans_status',
                'bank',
                'va_number',
                'expired_at',
                'paid_at',
            ]);
        });
    }
};
