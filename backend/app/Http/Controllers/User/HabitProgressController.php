<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\Tracking\HabitProgress;
use Illuminate\Http\Request;

class HabitProgressController extends Controller
{
    public function __invoke(Request $request, int $id, HabitProgress $progress)
    {
        abort_if($request->query('audience') === 'public', 404);
        $habit = $request->user('web')->trackers()->where('type', 'habit')->findOrFail($id);

        return response()->json(['data' => $progress->summary($habit)]);
    }
}
