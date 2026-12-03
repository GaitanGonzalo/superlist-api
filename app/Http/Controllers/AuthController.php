<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\RequestLogin;
use App\Models\User;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;

class AuthController extends Controller
{
    public function login(RequestLogin $request){
        $credentials = $request->only('email', 'password');
        if(!Auth::attempt($credentials)){
            return response()->json([
                'message'=>'Invalid credentials',
            ], 400);
        }
        $user = User::where(['email'=>$credentials['email'], 'deleted'=>0])
            ->with('role.permissions')
            ->first();
        if(!$user || !Hash::check($credentials['password'], $user->password)){
            return response()->json([
                'success'=>false,
                'message'=>'Invalid credentials'
            ], 400);
        }
        $token = $this->createNewToken($user);
        $response = [
            'message'=>'access granted',
            'auth_token'=>$token,
            'user'=>$user
        ];
        return response()->json($response)
        ->cookie('AUTH_TOKEN', $token, 120, '/', null, true, true, false, 'None');
    }
    public function refresh(Request $request){
        try {
            $token = $request->bearerToken();
            if (!$token && $request->hasCookie('AUTH_TOKEN')) {
                $token = $request->cookie('AUTH_TOKEN');
            }
            if (!$token) {
                $token = JWTAuth::getToken();
            }

            if (!$token) {
                return response()->json(['error' => 'Unauthorized', 'message' => 'Authorization Token not found'], 401);
            }

            // Establecer el token en Tymon
            if (is_string($token)) {
                JWTAuth::setToken($token);
            }

            // Renovar el token (Tymon permite renovar tokens expirados dentro del refresh_ttl)
            $newToken = JWTAuth::refresh();
            
            // Obtener el usuario asociado al nuevo token
            $user = JWTAuth::setToken($newToken)->toUser();
            if ($user) {
                $user->load('role.permissions');
            }
    
            $response = [
                'message' => 'Refresh ok - access granted',
                'auth_token' => $newToken,
                'user' => $user
            ];
    
            return response()->json($response)
                ->cookie('AUTH_TOKEN', $newToken, 120, '/', null, true, true, false, 'None');
    
        } catch (\Tymon\JWTAuth\Exceptions\TokenBlacklistedException $e) {
            return response()->json(['error' => 'Token is Blacklisted', 'message' => 'Token has been blacklisted'], 401);
        } catch (\Tymon\JWTAuth\Exceptions\TokenExpiredException $e) {
            return response()->json(['error' => 'Refresh TTL Expired', 'message' => 'Token cannot be refreshed anymore'], 401);
        } catch (JWTException $e) {
            Log::warning('JWT refresh failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Could not refresh token',
                'message' => 'No se pudo renovar el token de autenticación',
            ], 401);
        } catch (\Throwable $th) {
            Log::error('Unexpected error during token refresh: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Could not refresh token',
                'message' => 'Error interno al renovar la sesión',
            ], 500);
        }
    }

    protected function createNewToken($user){
        return JWTAuth::fromUser($user);
    }

    public function logout()
{
    $cookie = Cookie::forget('AUTH_TOKEN', '/', null);
    JWTAuth::unsetToken();
    return response()->json(['message' => 'logout ok'])
        ->withCookie($cookie);
}

}
