<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Passwords now live in Supabase Auth (auth.users); a registration only keeps its uuid.
     */
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->uuid('auth_user_id')->nullable()->index()->after('id');
            $table->dropColumn('password');
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropColumn('auth_user_id');
            $table->string('password')->nullable();
        });
    }
};
