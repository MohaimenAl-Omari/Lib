<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable();
        });

        $demo = DB::table('users')->where(fn ($query) => $query
            ->whereRaw('LOWER(email) LIKE ?', ['%@demo.example.test'])
            ->orWhereRaw('LOWER(email) LIKE ?', ['%@pilot.example.test']));
        DB::table('sessions')->whereIn('user_id', (clone $demo)->select('id'))->delete();
        $demo->update(['disabled_at' => now(), 'password' => null, 'remember_token' => null]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('disabled_at');
        });
    }
};
