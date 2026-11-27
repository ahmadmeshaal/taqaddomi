<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::get('/health', function () {

        $sent = headers_sent($file, $line);

        return response()->json([
            'success' => true,
            'message' => 'Taqaddomi API is running.',
            'version' => '1.0',

            'debug' => [
                'headers_sent' => $sent,
                'file' => $file,
                'line' => $line,
            ],
        ]);
    });

});
