<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    /**
     * Menampilkan daftar customer dengan paginasi, pencarian No HP, dan kalkulasi total belanja.
     */
    public function index(Request $request)
    {
        $query = User::role('customer');

        $hasPhone = Schema::hasColumn('users', 'phone');
        $hasNoHp = Schema::hasColumn('users', 'no_hp');
        $hasWa = Schema::hasColumn('users', 'whatsapp');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search, $hasPhone, $hasNoHp, $hasWa) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");

                if ($hasPhone) {
                    $q->orWhere('phone', 'like', "%{$search}%");
                }
                if ($hasNoHp) {
                    $q->orWhere('no_hp', 'like', "%{$search}%");
                }
                if ($hasWa) {
                    $q->orWhere('whatsapp', 'like', "%{$search}%");
                }
            });
        }

        $customers = $query->orderBy('created_at', 'desc')->paginate(10);

        $hasOrderWa = Schema::hasTable('orders') && Schema::hasColumn('orders', 'whatsapp_phone');

        foreach ($customers as $customer) {
            $customer->total_orders = DB::table('orders')
                ->where('user_id', $customer->id)
                ->where('status', '!=', 'dibatalkan')
                ->count();

            $customer->total_spent = DB::table('orders')
                ->where('user_id', $customer->id)
                ->where('status', '!=', 'dibatalkan')
                ->sum('total_price') ?? 0;

            $currentPhone = $customer->phone ?? ($customer->no_hp ?? ($customer->whatsapp ?? null));
            if (empty($currentPhone) && $hasOrderWa) {
                $latestWa = DB::table('orders')
                    ->where('user_id', $customer->id)
                    ->whereNotNull('whatsapp_phone')
                    ->where('whatsapp_phone', '!=', '')
                    ->orderByDesc('id')
                    ->value('whatsapp_phone');

                if (! empty($latestWa)) {
                    $customer->no_hp = $latestWa;
                }
            }
        }

        return view('admin.customers.index', compact('customers'));
    }

    /**
     * Memperbarui data dan password customer (opsional).
     */
    public function update(Request $request, $id)
    {
        $customer = User::findOrFail($id);

        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($customer->id)],
            'phone'    => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $updateData = [
            'name'       => $validated['name'],
            'email'      => $validated['email'],
            'updated_at' => now(),
        ];

        $phoneVal = $validated['phone'] ?? null;
        if (Schema::hasColumn('users', 'phone')) {
            $updateData['phone'] = $phoneVal;
        }
        if (Schema::hasColumn('users', 'no_hp')) {
            $updateData['no_hp'] = $phoneVal;
        }
        if (Schema::hasColumn('users', 'whatsapp')) {
            $updateData['whatsapp'] = $phoneVal;
        }

        if ($request->filled('password')) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        DB::table('users')
            ->where('id', $customer->id)
            ->update($updateData);

        return redirect()->back()->with('success', 'Data customer berhasil diperbarui!');
    }

    /**
     * Menghapus akun customer
     */
    public function destroy($id)
    {
        $customer = User::findOrFail($id);
        $customer->delete();

        return redirect()->back()->with('success', 'Data customer berhasil dihapus!');
    }
}