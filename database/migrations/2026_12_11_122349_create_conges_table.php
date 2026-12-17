<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conges', function (Blueprint $table) {
            $table->id();

            $table->foreignId('demande_id')
                  ->unique()
                  ->constrained('demandes')
                  ->cascadeOnDelete();

            $table->string('type_conge');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->decimal('nbr_de_jours', 5, 2);

            $table->string('adresse_residence')->nullable();
            $table->string('telephone')->nullable();
            $table->text('motif')->nullable();

            $table->foreignId('remplacant_id')
                  ->nullable()
                  ->constrained('agents')
                  ->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conges');
    }
};