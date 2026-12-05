<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('profile.edit', ['user' => $request->user()->load(['role', 'client.jenisClient'])]);
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            $user->fill(Arr::only($data, ['nama_lengkap', 'username', 'email', 'no_hp']));
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();

            if ($user->hasRole('Client') && $user->client) {
                $user->client->update(Arr::only($data, ['nomor_identitas', 'jenis_kelamin', 'pekerjaan', 'alamat_asal']));
            }
        });

        return redirect()->route('profile.edit')->with('success', 'Profil berhasil diperbarui.');
    }
}
