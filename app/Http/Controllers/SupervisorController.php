<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\ProtectionEvent;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SupervisorController extends Controller
{
    public function index(): View
    {
        return view('supervisor.index', [
            'devices' => Device::orderBy('priority')->orderBy('id')->get(),
            'settings' => Setting::pluck('value', 'key'),
            'events' => ProtectionEvent::latest()->limit(10)->get(),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contract_power_w' => 'required|numeric|min:100|max:100000',
            'overvoltage_v' => 'required|numeric|min:200|max:300',
            'undervoltage_v' => 'required|numeric|min:100|max:230',
            'tarif_per_kwh' => 'required|numeric|min:0',
            'warn_pct' => 'required|numeric|min:50|max:100',
            'shed_p3_pct' => 'required|numeric|min:50|max:100',
            'shed_p2_pct' => 'required|numeric|min:50|max:120',
            'restore_pct' => 'required|numeric|min:30|max:100',
        ], [
            'required' => ':attribute wajib diisi.',
            'numeric' => ':attribute harus berupa angka.',
            'min' => ':attribute minimal :min.',
            'max' => ':attribute maksimal :max.',
        ], [
            'contract_power_w' => 'Batas daya kontrak (W)',
            'tarif_per_kwh' => 'Tarif (Rp/kWh)',
            'overvoltage_v' => 'Batas tegangan atas (V)',
            'undervoltage_v' => 'Batas tegangan bawah (V)',
            'warn_pct' => 'Ambang waspada (%)',
            'shed_p3_pct' => 'Ambang pemutusan P3 (%)',
            'shed_p2_pct' => 'Ambang pemutusan P2 (%)',
            'restore_pct' => 'Ambang pemulihan (%)',
        ]);

        // Urutan ambang harus logis: pulih < waspada < mitigasi P3 < mitigasi P2
        if (! ($data['restore_pct'] < $data['warn_pct']
            && $data['warn_pct'] < $data['shed_p3_pct']
            && $data['shed_p3_pct'] < $data['shed_p2_pct'])) {
            return back()->withErrors([
                'warn_pct' => 'Urutan ambang harus: pulih < waspada < mitigasi P3 < mitigasi P2.',
            ])->withInput();
        }

        if ($data['undervoltage_v'] >= $data['overvoltage_v']) {
            return back()->withErrors([
                'undervoltage_v' => 'Batas bawah tegangan harus lebih kecil dari batas atas.',
            ])->withInput();
        }

        DB::transaction(function () use ($data): void {
            foreach ($data as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
            }
        });

        return back()->with(
            'status',
            'Pengaturan tersimpan. Mitigasi menerapkan nilai pada siklus berikutnya (sekitar 1 detik); batas tegangan diperbarui saat cache subscriber 30 detik kedaluwarsa dan telemetri berikutnya diproses.',
        );
    }

    public function setPriority(Request $request, Device $device): RedirectResponse
    {
        $data = $request->validate(['priority' => 'required|in:1,2,3']);
        $device->update(['priority' => (int) $data['priority']]);

        return back()->with('status', $device->name.' sekarang prioritas P'.$data['priority'].'.');
    }
}
