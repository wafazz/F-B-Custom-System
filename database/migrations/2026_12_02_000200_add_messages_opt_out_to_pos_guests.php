<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_guests', function (Blueprint $table) {
            // Set by a cashier when the guest asks to stop WhatsApp messages. Checked before every send.
            $table->timestamp('messages_opted_out_at')->nullable()->after('consented_at');
        });
    }

    public function down(): void
    {
        Schema::table('pos_guests', function (Blueprint $table) {
            $table->dropColumn('messages_opted_out_at');
        });
    }
};
