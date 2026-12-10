<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trainer_id')->constrained()->restrictOnDelete();
            $table->foreignId('training_id')->constrained()->restrictOnDelete();
            $table->string('trainer_name_snapshot', 150);
            $table->string('training_name_snapshot', 150);
            $table->text('comment')->nullable();
            $table->timestampTz('submitted_at');
            $table->boolean('is_hidden')->default(false);
            $table->char('submission_key', 64)->unique();
            $table->char('turnstile_digest', 64)->nullable()->unique();
            $table->index('submitted_at');
            $table->index(['trainer_id', 'submitted_at']);
            $table->index(['training_id', 'submitted_at']);
        });

        Schema::create('review_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained()->restrictOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->foreignId('question_version_id');
            $table->string('question_text_snapshot', 500);
            $table->integer('sort_order_snapshot');
            $table->smallInteger('rating');
            $table->unique(['review_id', 'question_id']);
            $table->index('question_version_id');
            $table->foreign(['question_id', 'question_version_id'])
                ->references(['question_id', 'id'])->on('question_versions')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE review_answers ADD CONSTRAINT review_answers_rating_check CHECK (rating BETWEEN 1 AND 5)');
    }

    public function down(): void
    {
        Schema::dropIfExists('review_answers');
        Schema::dropIfExists('reviews');
    }
};
