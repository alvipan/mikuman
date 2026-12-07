<?php

namespace App\Http\Middleware;

use App\Models\Router;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveServer
{
    public function handle(Request $request, Closure $next): Response
    {
        $serverId = session('active_server_id');

        if (! $serverId) {
            return redirect()->route('routers.index');
        }

        $server = Router::query()
            ->server()
            ->where('is_active', true)
            ->find($serverId);

        if (! $server) {
            session()->forget('active_server_id');

            return redirect()->route('routers.index');
        }

        app()->instance('activeServer', $server);

        return $next($request);
    }
}
