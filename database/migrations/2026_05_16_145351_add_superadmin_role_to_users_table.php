<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Alter ENUM to include 'superadmin'
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['superadmin', 'admin', 'judge'])->default('judge')->change();
        });

        // Update existing admin to superadmin
        DB::table('users')->where('role', 'admin')->update(['role' => 'superadmin']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('users')->where('role', 'superadmin')->update(['role' => 'admin']);
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'judge'])->default('judge')->change();
        });
    }
};
