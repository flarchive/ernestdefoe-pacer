<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// Limiter::status() reads a member's free starts for some rules since a time: this index serves it
// alone (user, paid, created_at range and order, rule id from the index). It replaces (user_id,
// created_at). Laravel names it (with the table prefix), so installs sharing a database never collide.
return [
    'up' => function (Builder $schema) {
        $schema->table('pacer_starts', function (Blueprint $table) {
            $table->index(['user_id', 'paid', 'created_at', 'rule_id']);
            $table->dropIndex(['user_id', 'created_at']);
        });
    },
    'down' => function (Builder $schema) {
        $schema->table('pacer_starts', function (Blueprint $table) {
            $table->index(['user_id', 'created_at']);
            $table->dropIndex(['user_id', 'paid', 'created_at', 'rule_id']);
        });
    },
];
