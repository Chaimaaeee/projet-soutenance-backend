<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('validations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('demande_id')
                ->constrained('demandes')
                ->cascadeOnDelete();

            $table->foreignId('responsable_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->enum('decision', [
                'validee',
                'refusee'
            ]);

            $table->text('commentaire')->nullable();

            $table->timestamp('date_decision')->useCurrent();

            $table->timestamps();

            $table->unique(
                ['demande_id', 'responsable_id'],
                'unique_validation_demande_responsable'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('validations');
    }
};