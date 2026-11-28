<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_delay_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('threshold_minutes');
            $table->string('recipient', 32);
            $table->string('message_id')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('attempted_at');
            $table->timestamps();

            // One attempt per order, threshold and recipient, even if the scheduler overlaps or retries.
            $table->unique(['order_id', 'threshold_minutes', 'recipient']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_delay_alerts');
    }
};
