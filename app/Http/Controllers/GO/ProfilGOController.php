<?php

namespace App\Http\Controllers\GO;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ProfilGOController extends Controller
{
    public function index()
    {
        return redirect()->route('profile.edit');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = auth()->user();

        if (! Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini tidak sesuai.']);
        }

        $user->update(['password' => $request->password]);

        return redirect()->route('go.profil.index')->with('success', 'Kata sandi berhasil diperbarui.');
    }
}
