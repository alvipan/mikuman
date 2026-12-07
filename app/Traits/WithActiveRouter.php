<?php

namespace App\Traits;

use App\Models\Router;

trait WithActiveRouter
{
    public function getActiveRouterProperty()
    {
        $routerId = session('active_router_id');

        if (!$routerId) {
            return null;
        }

        return Router::find($routerId);
    }
}
