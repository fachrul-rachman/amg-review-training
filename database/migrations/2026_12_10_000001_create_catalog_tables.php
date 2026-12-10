<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['trainers', 'trainings'] as $catalog) {
            Schema::create($catalog, function (Blueprint $table): void {
                $table->id();
                $table->string('name', 150);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            DB::statement("CREATE UNIQUE INDEX {$catalog}_name_lower_unique ON {$catalog} (lower(name))");
        }

        Schema::create('questions', function (Blueprint $table): void {
            $table->id();
            $table->integer('sort_order');
            $table->boolean('is_active')->default(true);
            $table->foreignId('current_version_id')->nullable();
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });
        DB::statement('ALTER TABLE questions ADD CONSTRAINT questions_sort_order_unique UNIQUE (sort_order) DEFERRABLE INITIALLY IMMEDIATE');
        DB::statement('ALTER TABLE questions ADD CONSTRAINT questions_sort_order_positive CHECK (sort_order > 0)');

        Schema::create('question_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->integer('version_no');
            $table->string('text', 500);
            $table->timestampTz('created_at');
            $table->unique(['question_id', 'version_no']);
            $table->unique(['question_id', 'id']);
        });
        DB::statement('ALTER TABLE question_versions ADD CONSTRAINT question_versions_number_positive CHECK (version_no > 0)');

        Schema::table('questions', function (Blueprint $table): void {
            $table->foreign(['id', 'current_version_id'], 'questions_current_version_owner')
                ->references(['question_id', 'id'])->on('question_versions')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION keep_question_versions_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Question versions are immutable' USING ERRCODE = '23514';
            END;
            $$;
            CREATE TRIGGER question_versions_are_immutable
                BEFORE UPDATE OR DELETE ON question_versions
                FOR EACH ROW EXECUTE FUNCTION keep_question_versions_immutable();
            SQL);
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->dropForeign('questions_current_version_owner');
        });
        Schema::dropIfExists('question_versions');
        DB::statement('DROP FUNCTION keep_question_versions_immutable()');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('trainings');
        Schema::dropIfExists('trainers');
    }
};
