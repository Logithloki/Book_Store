<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Auth\Events\Registered;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Register a new user and return a token using Jetstream
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'phonenumber' => ['required', 'string', 'max:20'],
            'location' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        // Create the user following Jetstream's pattern
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phonenumber' => $request->phonenumber,
            'location' => $request->location,
        ]);

        // Trigger Jetstream's registered event
        event(new Registered($user));

        // Create token for API access using Jetstream's Sanctum integration
        $token = $this->issueToken($user, $request->device_name);

        return response()->json([
            'message' => 'User registered successfully',
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    /**
     * Login user and create token using Jetstream
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'required|string|max:100',
            'logout_other_devices' => 'sometimes|boolean',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Revoke all of the user's tokens for the same device if requested
        if ($request->boolean('logout_other_devices')) {
            $user->tokens()->where('name', $request->device_name)->delete();
        }

        // Create token with Jetstream's sanctum approach
        $token = $this->issueToken($user, $request->device_name);

        return response()->json([
            'message' => 'Login successful',
            'user' => $user,
            'token' => $token,
        ]);
    }

    /**
     * Logout user (Revoke the token)
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 401, 'Sign in from the app first.');
        $token->delete();

        return response()->json(['message' => 'Logged out successfully']);
    }

    /**
     * Get the authenticated User
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function user(Request $request)
    {
        $user = $request->user();
        
        return response()->json($user);
    }

    /**
     * Refresh user tokens
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function refreshToken(Request $request)
    {
        $request->validate([
            'device_name' => 'required|string|max:100',
        ]);

        $user = $request->user();
        $current = $user->currentAccessToken();
        abort_unless($current instanceof PersonalAccessToken, 401, 'Sign in from the app first.');

        $token = $current->getConnection()->transaction(function () use ($current, $user, $request) {
            $revoked = $current->newQuery()->whereKey($current->getKey())->delete();
            abort_unless($revoked === 1, 401, 'Sign in again to renew the session.');

            return $this->issueToken($user, $request->device_name, $current->abilities ?? []);
        });

        return response()->json([
            'token' => $token,
        ]);
    }

    private function issueToken(User $user, string $deviceName, array $abilities = ['*']): string
    {
        return $user->createToken($deviceName, $abilities, now()->addDays(7))->plainTextToken;
    }
}
