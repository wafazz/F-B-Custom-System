<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('batch_no', 50);
            $table->date('production_date');
            $table->date('expiry_date');
            $table->unsignedInteger('quantity')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id', 'batch_no']);
            $table->index(['branch_id', 'product_id', 'expiry_date']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('stock_batch_id')->nullable()->after('branch_stock_id')
                ->constrained('stock_batches')->nullOnDelete();
            $table->date('moved_on')->nullable()->after('reason');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('track_batches')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('track_batches');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_batch_id');
            $table->dropColumn('moved_on');
        });

        Schema::dropIfExists('stock_batches');
    }
};
