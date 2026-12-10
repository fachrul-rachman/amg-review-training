<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_moderation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained()->restrictOnDelete();
            $table->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 7);
            $table->string('reason', 500)->nullable();
            $table->timestampTz('occurred_at');
            $table->index(['review_id', 'occurred_at', 'id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE review_moderation_events
                ADD CONSTRAINT review_moderation_action_check CHECK (
                    action = 'restore' OR
                    (action = 'hide' AND reason IS NOT NULL AND reason ~ '[^[:space:]]')
                );
            CREATE OR REPLACE FUNCTION prevent_review_moderation_event_changes() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Review moderation events are append-only';
            END;
            $$;
            CREATE TRIGGER review_moderation_events_immutable
                BEFORE UPDATE OR DELETE ON review_moderation_events
                FOR EACH ROW EXECUTE FUNCTION prevent_review_moderation_event_changes();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('review_moderation_events');
        DB::statement('DROP FUNCTION prevent_review_moderation_event_changes()');
    }
};
