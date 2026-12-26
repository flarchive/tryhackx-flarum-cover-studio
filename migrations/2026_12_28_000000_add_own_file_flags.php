<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Flarum\Database\Migration;

return Migration::addColumns('cover_studio_user_data', [
    'cover_own' => ['boolean', 'default' => false],
    'avatar_own' => ['boolean', 'default' => false],
]);
