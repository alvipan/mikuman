<?php

namespace App\Traits;

use App\Models\Router;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait HasRouter
{
    /**
     * Boot the trait to add global scope and creating event.
     */
    public static function bootHasRouter()
    {
        // Otomatis filter query hanya untuk router yang sedang aktif di session
        static::addGlobalScope('router', function (Builder $builder) {
            if (session()->has('active_router_id')) {
                $builder->where('router_id', session('active_router_id'));
            }
        });

        // Otomatis mengisi router_id saat membuat data baru
        static::creating(function (Model $model) {
            if (empty($model->router_id) && session()->has('active_router_id')) {
                $model->router_id = session('active_router_id');
            }
        });
    }

    /**
     * Relasi ke model Router.
     */
    public function router()
    {
        return $this->belongsTo(Router::class);
    }
}
