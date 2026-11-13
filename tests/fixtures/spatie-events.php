<?php

declare(strict_types=1);

namespace Spatie\Permission\Events;

use Illuminate\Database\Eloquent\Model;

class RoleAttachedEvent
{
    public function __construct(public Model $model, public mixed $rolesOrIds) {}
}

class RoleDetachedEvent
{
    public function __construct(public Model $model, public mixed $rolesOrIds) {}
}

class PermissionAttachedEvent
{
    public function __construct(public Model $model, public mixed $permissionsOrIds) {}
}

class PermissionDetachedEvent
{
    public function __construct(public Model $model, public mixed $permissionsOrIds) {}
}
