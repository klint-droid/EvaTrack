<?php

namespace App\Domains\Authentication\Controllers;

use App\Domains\Authentication\Resources\UserResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    #[OA\Get(
        path: '/user',
        summary: 'Get current logged in user',
        security: [['bearerAuth' => []]],
        tags: ['Authentication']
    )]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function currentUser(Request $request)
    {
        return response()->json(
            new UserResource($request->user()->load(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center']))
        );
    }

    #[OA\Post(
        path: '/login',
        summary: 'Log in user',
        tags: ['Authentication']
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['user_id', 'password'],
            properties: [
                new OA\Property(property: 'user_id', type: 'string', example: 'admin'),
                new OA\Property(property: 'password', type: 'string', format: 'password', example: 'password')
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Login successful')]
    #[OA\Response(response: 401, description: 'Invalid user ID or password')]
    public function apiLogin(Request $request)
    {
        $request->validate([
            'user_id' => 'required|string',
            'password' => 'required|string',
        ]);

        if (!Auth::attempt([
            'user_id' => $request->user_id,
            'password' => $request->password
        ])) {
            return response()->json([
                'message' => 'Invalid user ID or password'
            ], 401);
        }

        $user = Auth::user();

        if ($user->is_active === false || $user->deleted_at !== null) {
            Auth::logout();
            return response()->json([
                'message' => 'This account has been archived and can no longer access the system.'
            ], 403);
        }

        $user->tokens()->delete();

        $token = $user->createToken('api-token')->plainTextToken;

        $minutes = (int) (config('sanctum.expiration') ?: 10080);
        $isSecure = config('app.env') === 'production' || $request->isSecure();

        $cookie = cookie(
            name: 'access_token',
            value: $token,
            minutes: $minutes,
            path: '/',
            domain: null,
            secure: $isSecure,
            httpOnly: true,
            raw: false,
            sameSite: 'Lax'
        );

        return response()->json([
            'token' => $token,
            'user'  => new UserResource($user->load(['role', 'currentAssignment.center', 'currentPersonnelAssignment.center'])),
        ])->withCookie($cookie);
    }

    #[OA\Post(
        path: '/logout',
        summary: 'Log out user',
        security: [['bearerAuth' => []]],
        tags: ['Authentication']
    )]
    #[OA\Response(response: 200, description: 'Logged out successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function apiLogout(Request $request)
    {
        $user = $request->user();
        if ($user) {
            $currentToken = $user->currentAccessToken();
            if ($currentToken && method_exists($currentToken, 'delete')) {
                $currentToken->delete();
            } else {
                $user->tokens()->delete();
            }
        }

        $cookie = cookie()->forget('access_token');

        return response()->json([
            'message' => 'Logged out successfully'
        ])->withCookie($cookie);
    }
}