<?php

namespace App\Http\Controllers\Host;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:host,guest'],
        ]);

        $users = User::withCount(['bookings' => fn ($query) => $query->withTrashed()])
            ->when($filters['q'] ?? null, function ($query, string $keyword) {
                $like = '%'.$keyword.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('full_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->where('role', $role))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('host.users.index', compact('users'));
    }

    public function show(User $user)
    {
        $bookings = Booking::where('user_id', $user->id)
            ->with('room')
            ->latest()
            ->get();

        return view('host.users.show', compact('user', 'bookings'));
    }

    public function edit(User $user)
    {
        return view('host.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'full_name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'birthday' => 'nullable|date',
            'role' => 'sometimes|in:host,guest',
        ]);

        if ($user->role === 'host' && $request->filled('role') && $request->role !== 'host') {
            return back()
                ->withInput()
                ->withErrors(['role' => 'Không thể hạ quyền tài khoản host.']);
        }

        $user->update([
            'full_name' => $request->full_name,
            'phone' => $request->phone,
            'birthday' => $request->birthday,
            'role' => $request->input('role', $user->role),
        ]);

        return redirect()->route('host.users.index')
            ->with('success', 'Đã cập nhật thông tin người dùng.');
    }

    public function destroy(User $user)
    {
        if (Auth::id() === $user->id) {
            return back()->withErrors('Bạn không thể xoá tài khoản của chính mình.');
        }

        if ($user->role === 'host') {
            return back()->withErrors('Không thể xoá tài khoản host.');
        }

        if (Booking::withTrashed()->where('user_id', $user->id)->exists()) {
            return back()->withErrors('Không thể xoá người dùng đã có lịch sử đặt phòng vì sẽ mất dữ liệu booking và thanh toán.');
        }

        $user->delete();

        return back()->with('success', 'Đã xoá người dùng.');
    }
}
