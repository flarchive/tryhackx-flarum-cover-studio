<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

return Migration::addPermissions([
    'tryhackx-cover-studio.setCover' => Group::MEMBER_ID,
]);
