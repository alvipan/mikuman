<?php

use App\Models\Voucher;
use App\Models\Router;
use Illuminate\Support\Facades\Route;

Route::get('/hotspot/vouchers/print', function () {
    $serverId = session('active_server_id');

    abort_if(! $serverId, 404, 'RADIUS Server belum dipilih.');

    $server = Router::query()
        ->server()
        ->active()
        ->findOrFail($serverId);

    $batchId = request()->query('batch');
    $color   = request()->query('color', 'blue');
    $showQr  = (bool) request()->query('qr', false);

    abort_if(! $batchId, 400, 'Batch wajib dipilih.');

    $vouchers = Voucher::query()
        ->with(['server', 'package'])
        ->where('server_id', $server->id)
        ->where('batch_id', $batchId)
        ->orderBy('username')
        ->get();

    return view('print', [
        'vouchers' => $vouchers,
        'color'    => in_array($color, ['blue', 'green', 'red', 'yellow'], true) ? $color : 'blue',
        'showQr'   => $showQr,
    ]);
})->name('hotspot.vouchers.print');
