
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jalankan migrasi: rename username to email in users table. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('Username', 'Email');
        });
    }

    /** Batalkan migrasi: kembalikan perubahan "rename username to email in users table". */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('Email', 'Username');
        });
    }
};
