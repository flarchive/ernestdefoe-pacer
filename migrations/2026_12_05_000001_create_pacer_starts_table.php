<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// The ledger: one row each time a member starts (or moves) a discussion into a rule's tags.
// It outlives the discussion (discussion_id goes null), so deleting a thread and posting
// again does not give the slot back.
return Migration::createTable('pacer_starts', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('user_id');
    $table->unsignedInteger('rule_id');
    $table->unsignedInteger('discussion_id')->nullable();
    // Paid for with a Kiosk credit or covered by a posting pass: not counted against the limit.
    $table->boolean('paid')->default(false);
    $table->dateTime('created_at');

    $table->index(['user_id', 'created_at']);
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
    $table->foreign('rule_id')->references('id')->on('pacer_rules')->cascadeOnDelete();
    $table->foreign('discussion_id')->references('id')->on('discussions')->nullOnDelete();
});
