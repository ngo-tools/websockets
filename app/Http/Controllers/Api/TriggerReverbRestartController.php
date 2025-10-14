<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\InteractsWithTime;

class TriggerReverbRestartController extends Controller
{
    use InteractsWithTime;

    public function __invoke(Request $request)
    {
        if ($request->bearerToken() != config('ngo.api-token')) {
            abort(401);
        }

        Artisan::call('reverb:terminate');
    }
}
