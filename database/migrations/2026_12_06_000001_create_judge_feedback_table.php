<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('judge_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('judge_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('suggestion')->nullable();
            $table->timestamps();

            $table->unique(['judge_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judge_feedback');
    }
};
