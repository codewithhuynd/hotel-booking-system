<?php

namespace App\Services;

use App\Exceptions\StayInfoRejectedException;
use App\Models\Booking;
use App\Models\StayGuest;
use App\Models\StayInfoLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * UC16 bước 10: lưu thông tin lưu trú (người đứng tên + người đi cùng) và ghi lịch sử (QĐ05).
 * QĐ04: chỉ đụng tới bảng stay_guests; mã đặt phòng và thanh toán không bị thay đổi ở đây.
 */
class StayInfoService
{
    /** Tên mục hiển thị trong lịch sử (QĐ06: chỉ ghi tên mục, không ghi giá trị). */
    private const FIELD_LABELS = [
        'full_name' => 'họ tên',
        'date_of_birth' => 'ngày sinh',
        'document_type' => 'loại giấy tờ',
        'document_number' => 'số giấy tờ',
        'nationality' => 'quốc tịch',
        'phone' => 'số điện thoại',
        'email' => 'email',
    ];

    /**
     * @return StayInfoLog|null null = không có gì thay đổi
     *
     * @throws StayInfoRejectedException
     */
    public function update(Booking $booking, array $data, User $staff): ?StayInfoLog
    {
        // Lỗi ở bất kỳ bước nào thì không có gì được lưu, dữ liệu cũ giữ nguyên (E7).
        return DB::transaction(function () use ($booking, $data, $staff) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            // E3 / QĐ02: kiểm tra lại trong transaction (khách có thể vừa check-out).
            if ($reason = $booking->stayInfoUpdateBlockReason()) {
                throw new StayInfoRejectedException($reason);
            }

            $changes = [];

            // Người đứng tên
            $primary = $booking->primaryStayGuest()->first()
                ?? new StayGuest(['booking_id' => $booking->id, 'is_primary' => true, 'recorded_by_user_id' => $staff->id]);

            $this->fillPerson($primary, $data['primary']);
            $dirty = array_keys(array_intersect_key($primary->getDirty(), self::FIELD_LABELS));
            $primary->save();

            if ($dirty) {
                $changes[] = 'Người đứng tên: '.implode(', ', array_map(fn ($field) => self::FIELD_LABELS[$field], $dirty));
            }

            // Người đi cùng: sửa dòng có id, thêm dòng mới, xoá dòng không còn trong form.
            $existing = $booking->stayGuests()->where('is_primary', false)->get()->keyBy('id');
            $kept = [];
            $added = $edited = 0;

            foreach ($data['companions'] ?? [] as $person) {
                $id = $person['id'] ?? null;
                $guest = $id ? $existing->get((int) $id) : null;

                if ($id && ! $guest) {
                    throw new StayInfoRejectedException('Thông tin người đi cùng không thuộc phiếu lưu trú này. Vui lòng tải lại trang và thử lại.');
                }

                $guest ??= new StayGuest(['booking_id' => $booking->id, 'is_primary' => false, 'recorded_by_user_id' => $staff->id]);
                $this->fillPerson($guest, $person);

                if (! $guest->exists) {
                    $added++;
                } elseif (array_intersect_key($guest->getDirty(), self::FIELD_LABELS)) {
                    $edited++;
                }

                $guest->save();
                $kept[] = $guest->id;
            }

            $removed = $existing->except($kept);
            $removed->each->delete();

            foreach (['thêm' => $added, 'sửa' => $edited, 'xoá' => $removed->count()] as $verb => $count) {
                if ($count > 0) {
                    $changes[] = ucfirst($verb).' '.$count.' người đi cùng';
                }
            }

            if (! $changes) {
                return null;
            }

            return StayInfoLog::create([
                'booking_id' => $booking->id,
                'summary' => implode('; ', $changes).'.',
                'changed_by_user_id' => $staff->id,
                'changed_at' => now(),
            ]);
        });
    }

    /** Gán dữ liệu form vào hồ sơ; ô số giấy tờ để trống = giữ số cũ. */
    private function fillPerson(StayGuest $guest, array $person): void
    {
        $guest->fill([
            'full_name' => $person['full_name'],
            'date_of_birth' => $person['date_of_birth'],
            'document_type' => $person['document_type'] ?? null,
            'nationality' => $person['nationality'],
        ]);

        if (array_key_exists('phone', $person) || array_key_exists('email', $person)) {
            $guest->fill(['phone' => $person['phone'] ?? null, 'email' => $person['email'] ?? null]);
        }

        if (blank($guest->document_type)) {
            // Không có giấy tờ (vd trẻ em đi cùng)
            $guest->fill(['document_number' => null, 'document_last4' => null]);
        } elseif (filled($person['document_number'] ?? null)) {
            $guest->fill(['document_number' => $person['document_number'], 'document_last4' => substr($person['document_number'], -4)]);
        }
    }
}
