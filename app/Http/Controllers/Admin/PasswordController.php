<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Admin mengganti password akunnya sendiri */
class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('admin.password');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Password saat ini salah.',
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ], ['current_password' => 'password saat ini', 'password' => 'password baru']);

        $user = $request->user();
        $user->update(['password' => $data['password']]);

        // Perangkat lain yang masih login dikeluarkan; sesi ini tetap berjalan
        $request->session()->regenerate();
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();

        return redirect()->route('admin.password.edit')->with('success', 'Password berhasil diganti. Perangkat lain yang masih login sudah dikeluarkan.');
    }
}
