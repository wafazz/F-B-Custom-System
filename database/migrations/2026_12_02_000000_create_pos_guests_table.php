<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_guests', function (Blueprint $table) {
            $table->id();
            // Normalised E.164 (e.g. +60123456789). One row per phone, across all branches.
            $table->string('phone', 20)->unique();
            $table->string('nickname', 60);
            $table->foreignId('first_seen_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            // Filled when the guest later registers in the app with the same phone.
            $table->foreignId('linked_user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('visit_count')->default(0);
            $table->timestamp('last_visit_at')->nullable();
            // PDPA: consent to be contacted is recorded explicitly, never assumed.
            $table->boolean('marketing_consent')->default(false);
            $table->timestamp('consented_at')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('pos_guest_id')->nullable()->after('user_id')
                ->constrained('pos_guests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pos_guest_id');
        });

        Schema::dropIfExists('pos_guests');
    }
};
