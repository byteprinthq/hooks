<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An address that gets messages. Without a server it belongs to the administrators and hears of the whole panel.
        Schema::create('hookx_senders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->nullable();
            // Who owned the server when it was made. Nobody else's server writes there.
            $table->unsignedInteger('owner_id')->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user_name');
            $table->string('name', 60);
            $table->string('form', 10);
            $table->string('language', 10);
            // Encrypted: the address and up to two keys.
            $table->text('secret');
            $table->string('host', 200);
            $table->json('kinds');
            $table->json('servers')->nullable();
            $table->boolean('ips');
            $table->boolean('on');
            // Why it was switched off by itself: dead or gone.
            $table->string('stopped', 10)->nullable();
            $table->dateTime('old_until')->nullable();
            $table->unsignedInteger('failures')->default(0);
            $table->dateTime('failing_since')->nullable();
            $table->dateTime('rest_until')->nullable();
            $table->dateTime('good_at')->nullable();
            $table->unsignedBigInteger('number')->default(0);
            $table->unsignedInteger('missed')->default(0);
            // What was before this is not news to it.
            $table->unsignedBigInteger('from_log')->default(0);
            $table->dateTime('from_at', 3);
            $table->timestamps();
            $table->index(['server_id', 'on']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        // What happened, once, however many addresses hear of it.
        Schema::create('hookx_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('kind', 120);
            $table->dateTime('at', 3);
            $table->unsignedBigInteger('log_id')->nullable()->unique();
            $table->unsignedInteger('server_id')->nullable();
            $table->unsignedInteger('actor_id')->nullable();
            $table->json('body');
            $table->json('ips')->nullable();
            // Whether the messages were made from it yet.
            $table->boolean('sorted')->default(false)->index();
        });
        // One message to one address: waiting, on its way, sent, failed. They are the history too.
        Schema::create('hookx_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sender_id');
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('number');
            $table->unsignedInteger('missed')->default(0);
            $table->boolean('test')->default(false);
            $table->boolean('again')->default(false);
            $table->string('state', 10);
            $table->string('note', 20)->nullable();
            $table->unsignedSmallInteger('code')->nullable();
            $table->unsignedInteger('ms')->nullable();
            $table->text('answer')->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->dateTime('made_at');
            $table->dateTime('due_at')->nullable();
            $table->dateTime('busy_at')->nullable();
            $table->dateTime('done_at')->nullable();
            $table->index(['state', 'due_at']);
            $table->index(['sender_id', 'state', 'due_at']);
            $table->index(['sender_id', 'id']);
            $table->foreign('sender_id')->references('id')->on('hookx_senders')->cascadeOnDelete();
            $table->foreign('event_id')->references('id')->on('hookx_events')->cascadeOnDelete();
        });
        Schema::create('hookx_marks', function (Blueprint $table): void {
            $table->string('name', 40)->primary();
            $table->text('value');
        });
    }

    public function down(): void
    {
        foreach (['posts', 'events', 'senders', 'marks'] as $table) {
            Schema::dropIfExists("hookx_$table");
        }
    }
};
