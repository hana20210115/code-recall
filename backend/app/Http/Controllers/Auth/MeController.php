<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;

/**
 * GET /api/v1/auth/me
 *
 * ログイン中のユーザー情報を返す（未ログインはルートの auth:sanctum で 401 になる）。
 */
class MeController extends Controller
{
    public function __invoke(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
