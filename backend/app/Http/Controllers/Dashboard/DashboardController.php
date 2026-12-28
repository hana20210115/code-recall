<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\GetDashboardAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\DashboardResource;
use Illuminate\Http\Request;

/**
 * GET /api/v1/dashboard
 *
 * ログイン中のユーザーの復習待ち件数・ステージ別件数・最近の履歴・残りAI回数をまとめて返す。
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, GetDashboardAction $getDashboardAction): DashboardResource
    {
        return new DashboardResource($getDashboardAction->execute($request->user()));
    }
}
