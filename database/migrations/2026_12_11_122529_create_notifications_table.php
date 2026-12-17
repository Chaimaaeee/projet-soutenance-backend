<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();

            $table->foreignId('destinataire_id')
                  ->constrained('users')
                  ->cascadeOnDelete();

            $table->foreignId('demande_id')
                  ->nullable()
                  ->constrained('demandes')
                  ->nullOnDelete();

            $table->text('message');

            $table->timestamp('date_envoi')->useCurrent();

            $table->boolean('est_lue')->default(false);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};