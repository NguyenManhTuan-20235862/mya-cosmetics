<?php
namespace App\Services;

use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public const REASONS = ['import' => 'Nhập kho', 'export' => 'Xuất kho', 'return' => 'Hoàn hàng', 'damaged' => 'Hư hỏng', 'adjust' => 'Điều chỉnh'];

    public function receive(array $data, int $quantity, ?int $actorId): InventoryBatch
    {
        return DB::transaction(function () use ($data, $quantity, $actorId) {
            if ($quantity < 0) { $this->invalid('Số lượng nhập phải từ 0 trở lên.'); }
            $batch = InventoryBatch::create($data);
            if ($quantity > 0) { $this->move($batch, $quantity, 'import', 'Nhập lô ban đầu', $actorId); }
            return $batch->refresh();
        });
    }

    public function move(InventoryBatch $batch, int $change, string $reason, ?string $note, ?int $actorId): InventoryMovement
    {
        return DB::transaction(function () use ($batch, $change, $reason, $note, $actorId) {
            $locked = InventoryBatch::query()->lockForUpdate()->findOrFail($batch->getKey());
            if (!array_key_exists($reason, self::REASONS) || $change === 0 ||
                (in_array($reason, ['import', 'return'], true) && $change < 0) ||
                (in_array($reason, ['export', 'damaged'], true) && $change > 0)) {
                $this->invalid('Nhập/hoàn dùng số dương; xuất/hỏng dùng số âm; điều chỉnh không được bằng 0.');
            }
            $quantity = $locked->quantity + $change;
            if ($quantity < 0 || $quantity > 2147483647) { $this->invalid('Số lượng tồn kho không hợp lệ hoặc không đủ để xuất.'); }
            $locked->forceFill(['quantity' => $quantity])->save();
            $movement = new InventoryMovement();
            $movement->forceFill(['batch_id' => $locked->id, 'change_qty' => $change, 'reason' => $reason, 'note' => $note, 'created_by' => $actorId])->save();
            return $movement;
        });
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['change_qty' => $message]);
    }
}

