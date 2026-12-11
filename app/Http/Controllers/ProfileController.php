<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Profile/Show', [
            'user' => [
                'name' => auth()->user()->name,
                'email' => auth()->user()->email,
                'initials' => auth()->user()->initials(),
                'roles' => auth()->user()->getRoleNames()->values(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email,'.auth()->id()],
        ]);

        $user = $request->user();
        $user->update($request->only(['name', 'email']));

        AuditLog::record('profile_updated', 'Profile updated', $user->branch_id);

        return redirect()->back()->with('success', 'Profile updated.');
    }

    public function password(): Response
    {
        return Inertia::render('Profile/Password');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ]);

        $request->user()->update(['password' => Hash::make($request->string('password'))]);

        AuditLog::record('password_changed', 'Password changed', $request->user()->branch_id);

        return redirect()->back()->with('success', 'Password changed.');
    }
}
