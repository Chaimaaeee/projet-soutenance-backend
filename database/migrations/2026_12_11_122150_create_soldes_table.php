<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('soldes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('agent_id')
                  ->unique()
                  ->constrained('agents')
                  ->cascadeOnDelete();

            $table->decimal('solde_annuel', 5, 2)->default(22);
            $table->decimal('solde_disponible', 5, 2)->default(22);

            $table->year('annee_renouvellement')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('soldes');
    }
};