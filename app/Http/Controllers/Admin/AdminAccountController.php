<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** The signed-in administrator's own name and password. */
class AdminAccountController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.account.edit', ['user' => $request->user()->load('roles')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['name' => ['required', 'string', 'max:150']]));

        return back()->with('success', 'Your name was saved.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'The current password is not right.',
            'password.different' => 'Choose a password that is different from the current one.',
        ]);

        $user = $request->user();
        $user->password = $data['password'];
        $user->setRememberToken(\Illuminate\Support\Str::random(60));
        $user->save();
        $request->session()->regenerate();

        // Sign this account out everywhere else.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '<>', $request->session()->getId())->delete();
        }

        return back()->with('success', 'Your password was changed. Other devices were signed out.');
    }
}
