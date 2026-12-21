<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with(['agent.solde', 'agent.division', 'agent.service'])
            ->where('email', $credentials['email'])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email ou mot de passe incorrect.',
            ], 401);
        }

        $token = $user->createToken('flutter')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Connexion réussie.',
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function contact(Request $request)
    {
        abort_unless($request->user()->type_compte === 'personnel', 403);
        $agent = $request->user()->agent;
        $agent->update($request->validate([
            'telephone' => ['present', 'nullable', 'string', 'max:30'],
            'adresse' => ['present', 'nullable', 'string', 'max:255'],
        ]));

        return $this->me($request);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Déconnexion réussie.',
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user()->load([
            'agent.solde', 'agent.division',
            'agent.service',
        ]);

        return response()->json([
            'success' => true,
            'user' => $user,
        ]);
    }
}
