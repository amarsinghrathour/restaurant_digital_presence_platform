<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class SchedulerTriggerController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(): JsonResponse
    {
        $exitCode = Artisan::call('schedule:run');

        if ($exitCode !== 0) {
            Log::error('External scheduler trigger returned a non-zero exit code.', [
                'exit_code' => $exitCode,
            ]);

            return response()->json(['status' => 'failed'], 500);
        }

        return response()->json(['status' => 'ok']);
    }
}
