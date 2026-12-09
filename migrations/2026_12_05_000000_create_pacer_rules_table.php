<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// One rule per tag: how many new discussions a member may start there in a rolling window.
// Laravel names every index and foreign key (with the table prefix): never name one by hand.
return Migration::createTable('pacer_rules', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('tag_id')->unique();
    $table->boolean('include_children')->default(true);
    $table->unsignedSmallInteger('max_discussions')->default(1);
    $table->unsignedInteger('period_hours')->default(72);
    // [{groupId, max (null = no limit), periodHours}]: read whole, never queried inside.
    $table->text('group_limits')->nullable();
    $table->dateTime('created_at')->nullable();
    $table->dateTime('updated_at')->nullable();

    $table->foreign('tag_id')->references('id')->on('tags')->cascadeOnDelete();
});
