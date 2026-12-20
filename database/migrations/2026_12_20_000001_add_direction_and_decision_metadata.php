<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('direction')->nullable();
        });
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('type')->nullable();
        });
        Schema::table('missions', function (Blueprint $table) {
            $table->uuid('groupe_id')->nullable()->index();
        });
        // Corriger les refus SMC déjà enregistrés par l'ancienne version.
        DB::table('missions')->where('statut_affectation', 'refusee')->orderBy('id')
            ->chunkById(100, function ($missions) {
                foreach ($missions as $mission) {
                    DB::table('demandes')->where('id', $mission->demande_id)
                        ->update(['statut_demande' => 'refusee', 'motif_refus' => $mission->motif_affectation]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('missions', function (Blueprint $table) {
            $table->dropIndex(['groupe_id']);
            $table->dropColumn('groupe_id');
        });
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropColumn('type');
        });
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn('direction');
        });
    }
};
