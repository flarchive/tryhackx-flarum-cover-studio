<?php

use Flarum\Database\Migration;

return Migration::addColumns('cover_studio_user_data', [
    'cover_own' => ['boolean', 'default' => false],
    'avatar_own' => ['boolean', 'default' => false],
]);
