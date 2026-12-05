<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\PhoneNumber;
use App\Support\SettingsScope;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $scope = $this->scope($request);

        return Inertia::render('Settings/Profile', [
            'user' => array_merge($user->toArray(), [
                'avatar_url' => $user->avatar_url,
                'phone_country' => $user->phone_country ?: PhoneNumber::split($user->phone_number)['country'],
                'phone_local' => PhoneNumber::split($user->phone_number)['local'],
            ]),
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'settingsScope' => $scope,
            'settingsBaseUrl' => SettingsScope::baseUrl($scope),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        // Handle avatar removal
        if ($request->boolean('remove_avatar')) {
            if ($user->avatar && ! filter_var($user->avatar, FILTER_VALIDATE_URL)) {
                // Only delete local files, not Google avatars
                Storage::disk('public')->delete($user->avatar);
            }
            $data['avatar'] = null;
        }

        // Handle avatar upload
        $avatarPath = null;
        if ($request->hasFile('avatar')) {
            $avatarFile = $request->file('avatar');
            $avatarPath = $avatarFile->store('avatars', 'public');

            // Delete old avatar if exists and not from Google
            if ($user->avatar && ! $user->isGoogleUser() && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }
        }

        // Remove avatar from data before mass assignment
        unset($data['avatar']);

        // Update user
        $user->fill($data);

        // Set avatar separately if uploaded
        if ($avatarPath) {
            $user->avatar = $avatarPath;
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return redirect()
            ->route(SettingsScope::profileRoute($this->scope($request)))
            ->with('success', 'Profile updated successfully!');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function scope(Request $request): string
    {
        return SettingsScope::normalize($request->route('settingsScope'));
    }
}
