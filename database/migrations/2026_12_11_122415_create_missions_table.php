<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('missions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('demande_id')
                  ->unique()
                  ->constrained('demandes')
                  ->cascadeOnDelete();

            $table->string('objet_mission');

            $table->string('ville_depart');
            $table->string('ville_destination');

            $table->date('date_aller');
            $table->date('date_retour')->nullable();

            $table->text('observations')->nullable();

            $table->string('type_transport')->nullable();

            $table->string('statut_affectation')->default('en_attente');

            $table->foreignId('vehicule_id')
                  ->nullable()
                  ->constrained('vehicules')
                  ->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('missions');
    }
};
