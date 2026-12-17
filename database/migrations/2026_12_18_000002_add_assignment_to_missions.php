<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('missions', function (Blueprint $table) {
            $table->date('affectation_debut')->nullable();
            $table->date('affectation_fin')->nullable();
            $table->boolean('groupe')->default(false);
            $table->text('motif_affectation')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('missions', function (Blueprint $table) {
            $table->dropColumn(['affectation_debut', 'affectation_fin', 'groupe', 'motif_affectation']);
        });
    }
};
