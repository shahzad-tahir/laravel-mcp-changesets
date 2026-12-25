<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_reviewer')->default(false);
        });

        Schema::create('changesets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('proposed_by')->constrained('users');
            $table->string('status')->index();
            $table->string('reason', 500);
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('changeset_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('changeset_id')->constrained()->cascadeOnDelete();
            $table->string('record_type');
            $table->string('record_key');
            $table->json('before');
            $table->json('after');
            $table->unique(['changeset_id', 'record_type', 'record_key']);
        });

        Schema::create('changeset_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('changeset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('event');
            $table->text('note')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('changeset_events');
        Schema::dropIfExists('changeset_items');
        Schema::dropIfExists('changesets');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_reviewer');
        });
    }
};
