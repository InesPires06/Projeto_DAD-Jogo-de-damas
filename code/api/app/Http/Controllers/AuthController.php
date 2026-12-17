<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use App\Models\Setting;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (!Auth::attempt($request->only('email', 'password'))) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $user = Auth::user();

        if ($user->blocked) {
            Auth::logout();
            return response()->json([
                'message' => 'A tua conta foi banida. Contacta a administração.',
            ], 403);
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ]);
    }

    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'nickname' => 'required|string|max:20|unique:users,nickname',
            'password' => [
                'required',
                'confirmed',
                Password::min(8)
                    ->letters()
                    ->mixedCase()
                    ->numbers()
                    ->symbols(),
            ],
        ], [
            'password.min' => 'A palavra-passe tem de ter pelo menos 8 caracteres.',
            'password.confirmed' => 'As palavras-passe não coincidem.',
            'password.letters' => 'A palavra-passe tem de conter letras.',
            'password.mixed' => 'A palavra-passe tem de ter pelo menos uma maiúscula e uma minúscula.',
            'password.numbers' => 'A palavra-passe tem de conter pelo menos um número.',
            'password.symbols' => 'A palavra-passe tem de conter pelo menos um símbolo (ex: !@#$%).',
        ]);

        // Lê o bónus das configurações do admin (default: 50)
        $welcomeBonus = (int) (Setting::where('key', 'welcome_bonus')->value('value') ?? 50);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'nickname' => $request->nickname,
            'password' => Hash::make($request->password),
            'type' => 'P',
            'coins_balance' => $welcomeBonus,
            'rank_points' => 1000,
            'blocked' => false,
        ]);

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully',
        ]);
    }

    public function guest(Request $request)
    {
        $suffix = Str::random(12);

        $user = User::create([
            'name' => 'Convidado_' . substr($suffix, 0, 4),
            'email' => "guest_{$suffix}@guest.local",
            'nickname' => "guest_{$suffix}",
            'password' => Hash::make(Str::random(32)),
            'type' => 'P',
            'coins_balance' => 0,
            'rank_points' => 1000,
            'blocked' => false,
            'is_guest' => true,
        ]);

        $token = $user->createToken('guest-token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ], 201);
    }
}
