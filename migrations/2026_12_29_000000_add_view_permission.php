<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

return Migration::addPermissions(['grexxl-upcoming-meetings.view' => Group::MEMBER_ID]);
