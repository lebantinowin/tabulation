<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eccentri_choice_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('contestant_id')->constrained('contestants')->cascadeOnDelete();
            $table->string('voter_key', 64);
            $table->timestamps();

            $table->unique(['event_id', 'voter_key']);
            $table->index(['event_id', 'contestant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eccentri_choice_votes');
    }
};
