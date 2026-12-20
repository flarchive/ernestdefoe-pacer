<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Flarum\Group\Group;

// Moderators are never limited by default; administrators never are.
return Migration::addPermissions([
    'ernestdefoe-pacer.bypass' => Group::MODERATOR_ID,
]);
